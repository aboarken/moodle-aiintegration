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
use local_aiintegration\execution\schema_validator;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;
use local_aiintegration\tools\modules\handler;
use local_aiintegration\tools\modules\handlers;

/**
 * Tool: delete an activity or resource.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_activity extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_activity';
    }

    #[\Override]
    public function title(): string {
        return 'Delete activity';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes one activity or resource from a course, identified by its course module id (cmid), together with '
            . 'everything in it: submissions, attempts, posts, files and grades. If the site has the recycle bin enabled '
            . 'the item can be restored from there for a limited time; otherwise it is gone for good. To only hide an '
            . 'item from students, use moodle_update_activity with visible false instead. Requires permission to edit '
            . 'activities in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'content';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:manageactivities'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the activity to delete.'],
            ],
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'deleted_cmid' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'recoverable' => ['type' => 'boolean', 'description' => 'True when it went to the course recycle bin.'],
            ],
            'required' => ['deleted_cmid', 'name', 'recoverable'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['cmid']);
        engine::require_capability('moodle/course:manageactivities', $context, 'delete activities');

        $name = helper::plain_string($cm->name, $context);
        $recoverable = class_exists('\tool_recyclebin\course_bin') && \tool_recyclebin\course_bin::is_enabled();
        $preview = [
            'action' => 'Delete the ' . $cm->modname . ' "' . $name . '" from the course "'
                . helper::plain_string($course->fullname, \context_course::instance($course->id)) . '", including all '
                . 'student work and grades in it.',
            'cmid' => (int) $cm->id,
            'can_be_undone' => $recoverable
                ? 'For a limited time, by restoring it from the course recycle bin in Moodle.'
                : 'No. The recycle bin is not enabled on this site.',
        ];
        $cmid = (int) $cm->id;
        $courseid = (int) $course->id;
        return new plan($preview, function () use ($cmid, $courseid, $name, $recoverable) {
            global $DB;

            \local_aiintegration\compat::delete_module(get_course($courseid), $cmid);
            // With the recycle bin the removal is finished by a background task; the item is flagged at once.
            $left = $DB->get_record('course_modules', ['id' => $cmid], 'id, deletioninprogress');
            if ($left && !$left->deletioninprogress) {
                throw new tool_exception('delete_failed', 'Moodle did not delete the activity.');
            }
            return (new tool_result(['deleted_cmid' => $cmid, 'name' => $name, 'recoverable' => $recoverable]))
                ->with_target(\context_course::instance($courseid), $courseid, 'course_module', $cmid);
        });
    }
}
