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
 * Tool: delete a group.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_group extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_group';
    }

    #[\Override]
    public function title(): string {
        return 'Delete group';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes a group from its course. The members stay enrolled in the course but lose their membership, and '
            . 'anything restricted to the group (activities, forum discussions, group submissions) is affected. This '
            . 'cannot be undone. Requires permission to manage groups in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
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
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the group to delete.'],
            ],
            'required' => ['group_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['deleted_group_id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
            'required' => ['deleted_group_id', 'name'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');

        [$group, $course, $context] = engine::require_group((int) $arguments['group_id']);
        engine::require_capability('moodle/course:managegroups', $context, 'manage groups');
        $name = helper::plain_string($group->name, $context);
        $preview = [
            'action' => 'Delete the group "' . $name . '" from the course "' . helper::plain_string($course->fullname, $context)
                . '".',
            'group_id' => (int) $group->id,
            'members' => $DB->count_records('groups_members', ['groupid' => $group->id]),
            'can_be_undone' => 'No.',
        ];
        $groupid = (int) $group->id;
        $courseid = (int) $course->id;
        return new plan($preview, function () use ($groupid, $courseid, $name, $context) {
            global $DB;

            groups_delete_group($groupid);
            if ($DB->record_exists('groups', ['id' => $groupid])) {
                throw new tool_exception('delete_failed', 'Moodle did not delete the group.');
            }
            return (new tool_result(['deleted_group_id' => $groupid, 'name' => $name]))
                ->with_target($context, $courseid, 'group', $groupid);
        });
    }
}
