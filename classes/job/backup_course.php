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

/**
 * Job: back up a course into its backup area.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_course {
    /**
     * Whether the current user may back up a course.
     *
     * @param \context_course $context The course context.
     * @return bool
     */
    public static function is_allowed(\context_course $context): bool {
        return has_capability('moodle/backup:backupcourse', $context);
    }

    /**
     * Run the backup as the current user.
     *
     * @param array $params course_id.
     * @return array The result: file name, size and where to find it.
     * @throws tool_exception When the user may not back up the course any more.
     */
    public function run(array $params): array {
        global $USER;

        // Checked again now: time has passed since the job was queued.
        [$course, $context] = \local_aiintegration\permission\engine::require_course_access((int) $params['course_id']);
        if (!self::is_allowed($context)) {
            throw new tool_exception('permission_denied', 'You do not have permission to back up this course.', 'denied');
        }
        // Moodle decides what goes into the backup from the site's backup settings and the user's permissions,
        // for example whether user data may be included.
        $controller = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        try {
            $controller->execute_plan();
            $results = $controller->get_results();
        } finally {
            $controller->destroy();
        }
        $file = $results['backup_destination'] ?? null;
        if (!$file instanceof \stored_file) {
            throw new tool_exception('backup_failed', 'Moodle did not produce a backup file.');
        }
        // Moodle keeps a backup without user data in the private backup area of the person who made it,
        // and one with user data in the backup area of the course.
        $private = $file->get_component() === 'user';
        return [
            'course_id' => (int) $course->id,
            'file_id' => (int) $file->get_id(),
            'file_name' => $file->get_filename(),
            'file_size' => (int) $file->get_filesize(),
            'area' => $private ? 'private' : 'course',
            'location' => ($private ? 'Your private backup area' : 'The backup area of the course')
                . '. Both are listed in Moodle at '
                . (new \moodle_url('/backup/restorefile.php', ['contextid' => $context->id]))->out(false),
        ];
    }
}
