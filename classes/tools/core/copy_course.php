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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: copy a course into a new course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class copy_course extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_copy_course';
    }

    #[\Override]
    public function title(): string {
        return 'Copy course';
    }

    #[\Override]
    public function description(): string {
        return 'Makes a new course that is a copy of an existing one: its sections, activities, resources and settings, '
            . 'without any students, enrolments, grades or submissions. Use it to reuse last year\'s course for a new '
            . 'term. The copy is made in the background by Moodle\'s own course copy feature and can take minutes; the '
            . 'new course exists at once under a temporary name and gets the requested name and content when the copy '
            . 'finishes, which moodle_get_course shows. The new course is hidden from students unless asked otherwise. '
            . 'Requires permission to back up and restore the course and to create courses in the target category.';
    }

    #[\Override]
    public function toolset(): string {
        return 'backup';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/backup:backupcourse', 'moodle/restore:restorecourse', 'moodle/course:create'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course to copy.'],
                'full_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254,
                    'description' => 'Full name of the new course.'],
                'short_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100,
                    'description' => 'Short name of the new course. Must not be used by another course.'],
                'category_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Category for the new course. Defaults to the category of the course being copied.'],
                'start_date' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Start date of the new course, ISO 8601. Defaults to the start date of the original.'],
                'end_date' => ['type' => ['string', 'null'], 'maxLength' => 40,
                    'description' => 'End date of the new course, ISO 8601. Null or omitted for none.'],
                'visible' => ['type' => 'boolean', 'default' => false, 'description' => 'Whether students can see the new course.'],
            ],
            'required' => ['course_id', 'full_name', 'short_name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'new_course_id' => ['type' => 'integer'],
                'copy_status' => ['type' => 'string', 'enum' => ['queued']],
                'note' => ['type' => 'string'],
            ],
            'required' => ['new_course_id', 'copy_status', 'note'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        // The capabilities Moodle's own course copy page requires.
        foreach (\core_course\management\helper::get_course_copy_capabilities() as $capability) {
            engine::require_capability($capability, $context, 'copy this course');
        }
        $categoryid = (int) ($arguments['category_id'] ?? $course->category);
        $category = \core_course_category::get($categoryid, IGNORE_MISSING);
        if (!$category || !has_capability('moodle/course:create', $category->get_context())) {
            throw new tool_exception('category_not_accessible', 'Category ' . $categoryid . ' does not exist or you cannot '
                . 'create courses in it.', 'denied');
        }
        $fullname = content::name($arguments['full_name'], 'full_name');
        $shortname = content::name($arguments['short_name'], 'short_name');
        if ($DB->record_exists('course', ['shortname' => $shortname])) {
            throw new tool_exception('short_name_taken', 'Another course already uses the short name "' . $shortname . '".');
        }
        $start = isset($arguments['start_date']) ? content::date($arguments['start_date'], 'start_date') : (int) $course->startdate;
        $end = content::date($arguments['end_date'] ?? null, 'end_date');
        if ($end && $end <= $start) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: end_date must be later than start_date.');
        }

        $preview = [
            'action' => 'Copy the course "' . helper::plain_string($course->fullname, $context) . '" into a new course "'
                . $fullname . '" (' . $shortname . ') in the category "'
                . helper::plain_string($category->name, $category->get_context()) . '".',
            'includes' => 'Sections, activities, resources and settings. No students, enrolments, grades or submissions.',
            'visible_to_students' => (bool) $arguments['visible'],
        ];
        $data = (object) [
            'courseid' => (int) $course->id,
            'fullname' => $fullname,
            'shortname' => $shortname,
            'category' => $categoryid,
            'visible' => (int) $arguments['visible'],
            'startdate' => $start,
            'enddate' => $end,
            'idnumber' => '',
            'userdata' => 0,
        ];
        return new plan($preview, function () use ($data) {
            global $DB;

            try {
                // Moodle's own course copy: it queues the backup and the restore as one background task.
                $ids = \copy_helper::create_copy(\copy_helper::process_formdata($data));
                // The record of the queued restore names the course Moodle created for the copy.
                $newcourseid = (int) $DB->get_field('backup_controllers', 'itemid', ['backupid' => $ids['restoreid']], MUST_EXIST);
            } catch (\moodle_exception $e) {
                throw new tool_exception('copy_not_started', 'Moodle could not start the copy (' . $e->errorcode . ').');
            }
            return (new tool_result([
                'new_course_id' => $newcourseid,
                'copy_status' => 'queued',
                'note' => 'The copy has been queued, not made yet. The new course has a temporary name until it finishes; '
                    . 'check it with moodle_get_course.',
            ]))->with_target(\context_course::instance($newcourseid), $newcourseid, 'course', $newcourseid);
        });
    }
}
