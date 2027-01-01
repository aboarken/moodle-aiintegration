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
 * Tool: delete a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_course extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_course';
    }

    #[\Override]
    public function title(): string {
        return 'Delete course';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes a whole course with everything in it: all activities, student work, grades, enrolments and files. '
            . 'This usually cannot be undone. To merely take a course away from students, use moodle_update_course with '
            . 'visible false instead. Requires permission to delete the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:delete'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course to delete.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['deleted_course_id' => ['type' => 'integer'], 'full_name' => ['type' => 'string']],
            'required' => ['deleted_course_id', 'full_name'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!can_delete_course($course->id)) {
            throw new tool_exception('permission_denied', 'You do not have permission to delete this course.', 'denied');
        }
        $name = helper::plain_string($course->fullname, $context);
        $preview = [
            'action' => 'Permanently delete the course "' . $name . '" (' . $course->shortname . ') and everything in it.',
            'course_id' => (int) $course->id,
            'activities' => $DB->count_records('course_modules', ['course' => $course->id]),
            'enrolled_users' => count_enrolled_users($context),
            'can_be_undone' => 'Only if the site keeps deleted courses in the category recycle bin, and only for a limited time.',
        ];
        $courseid = (int) $course->id;
        return new plan($preview, function () use ($courseid, $name) {
            global $DB;

            if (!delete_course($courseid, false) || $DB->record_exists('course', ['id' => $courseid])) {
                throw new tool_exception('delete_failed', 'Moodle did not delete the course.');
            }
            return (new tool_result(['deleted_course_id' => $courseid, 'full_name' => $name]))
                ->with_target(\context_system::instance(), $courseid, 'course', $courseid);
        });
    }
}
