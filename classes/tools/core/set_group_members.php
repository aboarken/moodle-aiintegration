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
 * Tool: add users to a group and remove users from it.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_group_members extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_set_group_members';
    }

    #[\Override]
    public function title(): string {
        return 'Add or remove group members';
    }

    #[\Override]
    public function description(): string {
        return 'Adds users to a group and/or removes users from it, in one call. Users to add must be enrolled in the '
            . 'course the group belongs to. Each user is handled separately: the result lists who was added, who was '
            . 'removed, and who could not be changed and why, so a partial success is possible. At most 50 users per '
            . 'list. Requires permission to manage groups in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:managegroups'];
    }

    #[\Override]
    public function input_schema(): array {
        $list = fn(string $what) => ['type' => 'array', 'maxItems' => 50, 'default' => [],
            'items' => ['type' => 'integer', 'minimum' => 1], 'description' => $what];
        return [
            'type' => 'object',
            'properties' => [
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the group.'],
                'add_user_ids' => $list('Ids of users to add to the group.'),
                'remove_user_ids' => $list('Ids of users to remove from the group.'),
            ],
            'required' => ['group_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        $ids = ['type' => 'array', 'items' => ['type' => 'integer']];
        return [
            'type' => 'object',
            'properties' => [
                'group_id' => ['type' => 'integer'],
                'added' => $ids,
                'removed' => $ids,
                'unchanged' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['user_id' => ['type' => 'integer'], 'reason' => ['type' => 'string']],
                        'required' => ['user_id', 'reason'],
                    ],
                ],
                'member_count' => ['type' => 'integer', 'description' => 'Number of members after the change.'],
            ],
            'required' => ['group_id', 'added', 'removed', 'unchanged', 'member_count'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        [$group, $course, $context] = engine::require_group((int) $arguments['group_id']);
        engine::require_capability('moodle/course:managegroups', $context, 'manage groups');
        $add = array_values(array_unique(array_map('intval', $arguments['add_user_ids'])));
        $remove = array_values(array_unique(array_map('intval', $arguments['remove_user_ids'])));
        if (!$add && !$remove) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give add_user_ids, remove_user_ids or both.');
        }
        if (array_intersect($add, $remove)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: a user cannot be in both lists.');
        }
        $preview = [
            'action' => 'Change the members of the group "' . helper::plain_string($group->name, $context) . '" in the course "'
                . helper::plain_string($course->fullname, $context) . '": add ' . count($add) . ', remove ' . count($remove) . '.',
            'group_id' => (int) $group->id,
            'add_user_ids' => $add,
            'remove_user_ids' => $remove,
        ];
        $groupid = (int) $group->id;
        return new plan($preview, function () use ($groupid, $course, $context, $add, $remove) {
            global $DB;

            $added = [];
            $removed = [];
            $unchanged = [];
            foreach ($add as $userid) {
                // Each user is judged separately, so one problem does not block the others.
                if (groups_is_member($groupid, $userid)) {
                    $unchanged[] = ['user_id' => $userid, 'reason' => 'Already a member.'];
                } else if (!is_enrolled($context, $userid)) {
                    $unchanged[] = ['user_id' => $userid, 'reason' => 'Not enrolled in the course, or no such user.'];
                } else if (groups_add_member($groupid, $userid)) {
                    $added[] = $userid;
                } else {
                    $unchanged[] = ['user_id' => $userid, 'reason' => 'Moodle refused to add this user.'];
                }
            }
            foreach ($remove as $userid) {
                if (!groups_is_member($groupid, $userid)) {
                    $unchanged[] = ['user_id' => $userid, 'reason' => 'Not a member.'];
                } else if (!groups_remove_member_allowed($groupid, $userid)) {
                    $unchanged[] = ['user_id' => $userid,
                        'reason' => 'This membership is managed automatically and cannot be removed here.'];
                } else if (groups_remove_member($groupid, $userid)) {
                    $removed[] = $userid;
                } else {
                    $unchanged[] = ['user_id' => $userid, 'reason' => 'Moodle refused to remove this user.'];
                }
            }
            return (new tool_result([
                'group_id' => $groupid,
                'added' => $added,
                'removed' => $removed,
                'unchanged' => $unchanged,
                'member_count' => $DB->count_records('groups_members', ['groupid' => $groupid]),
            ]))->with_target($context, (int) $course->id, 'group', $groupid);
        });
    }
}
