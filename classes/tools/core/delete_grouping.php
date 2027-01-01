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
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\helper;

/**
 * Tool: delete a grouping.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_grouping extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_grouping';
    }

    #[\Override]
    public function title(): string {
        return 'Delete grouping';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes a grouping. The groups in it and their members are kept. Activities that were restricted to the '
            . 'grouping lose that restriction and become available to everyone who can otherwise reach them. This cannot '
            . 'be undone. Requires permission to manage groups in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:managegroups'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'grouping_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the grouping.'],
            ],
            'required' => ['grouping_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['grouping_id' => ['type' => 'integer'], 'deleted' => ['type' => 'boolean']],
            'required' => ['grouping_id', 'deleted'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');

        [$grouping, $course, $context] = \local_aiintegration\tools\groupings::require_grouping((int) $arguments['grouping_id']);
        $used = $DB->count_records('course_modules', ['course' => $course->id, 'groupingid' => $grouping->id]);
        $preview = [
            'action' => 'Delete the grouping "' . helper::plain_string($grouping->name, $context) . '" of the course "'
                . helper::plain_string($course->fullname, $context) . '".',
            'activities_using_it' => $used,
            'can_be_undone' => 'No. The groups themselves are kept.',
        ];
        return new plan($preview, function () use ($grouping, $course, $context) {
            global $DB;
            groups_delete_grouping($grouping->id);
            if ($DB->record_exists('groupings', ['id' => $grouping->id])) {
                throw new tool_exception('grouping_not_deleted', 'Moodle did not delete the grouping.');
            }
            return (new tool_result(['grouping_id' => (int) $grouping->id, 'deleted' => true]))
                ->with_target($context, (int) $course->id, 'grouping', (int) $grouping->id);
        });
    }
}
