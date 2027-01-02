<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_aiintegration\job;

use local_aiintegration\execution\tool_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Background job: restore a course backup, made by an earlier backup job of the same user, into a new course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_course {
    /**
     * Check a request to restore, for the current user. Changes nothing.
     *
     * @param array $params backup_job_id or backup_file_id, and full_name, short_name, category_id.
     * @return array [\stored_file the backup, \core_course_category the target category]
     * @throws tool_exception When the request cannot be carried out by this user.
     */
    public static function check(array $params): array {
        global $DB, $USER;

        $file = false;
        if (!empty($params['backup_file_id'])) {
            $file = self::accessible_file((int) $params['backup_file_id']);
        } else if (!empty($params['backup_job_id'])) {
            $job = manager::get_for_user((int) $params['backup_job_id'], (int) $USER->id);
            $result = $job && $job->type === 'backup_course' && $job->status === 'done' ? json_decode($job->result, true) : null;
            $file = $result && !empty($result['file_id']) ? get_file_storage()->get_file_by_id((int) $result['file_id']) : false;
        }
        if (!$file) {
            throw new tool_exception('backup_not_found', 'There is no such backup that you can restore: no finished backup job '
                . 'with that id, and no backup file with that id in your private backup area or in the backup area of a '
                . 'course you may restore.', 'denied');
        }
        $category = \core_course_category::get((int) $params['category_id'], IGNORE_MISSING);
        $context = $category ? $category->get_context() : null;
        $allowed = $context && has_capability('moodle/course:create', $context)
            && has_capability('moodle/restore:restorecourse', $context);
        if (!$allowed) {
            throw new tool_exception('category_not_accessible', 'Category ' . (int) $params['category_id'] . ' does not exist or '
                . 'you may not restore courses into it.', 'denied');
        }
        if ($DB->record_exists('course', ['shortname' => $params['short_name']])) {
            throw new tool_exception('short_name_taken', 'Another course already uses the short name "' . $params['short_name']
                . '".');
        }
        return [$file, $category];
    }

    /**
     * A course backup file the current user may restore from, by file id.
     *
     * That is a file in the user's own private backup area, or in the backup area of a course they can enter and
     * may restore. Anything else, including a file that does not exist, gives false.
     *
     * @param int $fileid File id.
     * @return \stored_file|false
     */
    public static function accessible_file(int $fileid) {
        global $USER;

        $file = get_file_storage()->get_file_by_id($fileid);
        if (!$file || $file->is_directory() || strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) !== 'mbz') {
            return false;
        }
        $context = \context::instance_by_id($file->get_contextid(), IGNORE_MISSING);
        if (!$context) {
            return false;
        }
        if ($file->get_component() === 'user' && $file->get_filearea() === 'backup') {
            return $context->contextlevel == CONTEXT_USER && $context->instanceid == $USER->id ? $file : false;
        }
        if ($file->get_component() === 'backup' && $file->get_filearea() === 'course' && $context->contextlevel == CONTEXT_COURSE) {
            try {
                \local_aiintegration\permission\engine::require_course_access((int) $context->instanceid);
            } catch (tool_exception $e) {
                return false;
            }
            return has_capability('moodle/restore:restorecourse', $context) ? $file : false;
        }
        return false;
    }

    /**
     * Run the job as the current user.
     *
     * @param array $params backup_job_id, full_name, short_name, category_id.
     * @return array The result to show to the user.
     * @throws tool_exception When the restore cannot be carried out.
     */
    public function run(array $params): array {
        global $DB, $USER;

        // Checked again now: time has passed since the job was queued.
        [$file, $category] = self::check($params);

        $folder = \restore_controller::get_tempdir_name((int) $category->id, (int) $USER->id);
        $path = make_backup_temp_directory($folder);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $path);
        $courseid = \restore_dbops::create_new_course($params['full_name'], $params['short_name'], $category->id);
        $controller = null;
        try {
            // Moodle's own restore: what is restored follows the site's settings and the user's permissions.
            $controller = new \restore_controller(
                $folder,
                $courseid,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id,
                \backup::TARGET_NEW_COURSE
            );
            $plan = $controller->get_plan();
            // No people and none of their work, and the names that were asked for.
            $settings = ['users' => 0, 'course_fullname' => $params['full_name'], 'course_shortname' => $params['short_name']];
            foreach ($settings as $name => $value) {
                if ($plan->setting_exists($name)) {
                    $setting = $plan->get_setting($name);
                    if ($setting->get_status() == \backup_setting::NOT_LOCKED) {
                        $setting->set_value($value);
                    }
                }
            }
            if (!$controller->execute_precheck()) {
                $problems = $controller->get_precheck_results();
                if (!empty($problems['errors'])) {
                    throw new tool_exception('restore_failed', 'Moodle cannot restore this backup: '
                        . trim(strip_tags(implode(' ', (array) $problems['errors']))));
                }
            }
            $controller->execute_plan();
        } catch (\Throwable $e) {
            // Do not leave a half-made course behind.
            delete_course($courseid, false);
            throw $e;
        } finally {
            if ($controller) {
                $controller->destroy();
            }
            fulldelete($path);
        }
        // The new course stays hidden until someone has looked at it.
        $DB->set_field('course', 'visible', 0, ['id' => $courseid]);
        $DB->set_field('course', 'visibleold', 0, ['id' => $courseid]);
        rebuild_course_cache($courseid, true);
        $course = get_course($courseid);
        return [
            'new_course_id' => (int) $courseid,
            'full_name' => (string) $course->fullname,
            'short_name' => (string) $course->shortname,
            'visible' => false,
            'activities' => count(get_fast_modinfo($courseid)->get_cms()),
            'url' => (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
        ];
    }
}
