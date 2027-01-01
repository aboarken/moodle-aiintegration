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
use local_aiintegration\tools\helper;

/**
 * Tool: add groups to and remove groups from a grouping.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_grouping_groups extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_set_grouping_groups';
    }

    #[\Override]
    public function title(): string {
        return 'Change the groups of a grouping';
    }

    #[\Override]
    public function description(): string {
        return 'Adds groups to a grouping and removes groups from it. Groupings and their ids are listed by '
            . 'moodle_list_course_groups. Activities restricted to the grouping become available to the members of added '
            . 'groups and unavailable to those of removed groups. Requires permission to manage groups in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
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
                'add_group_ids' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1],
                    'description' => 'Groups to add.'],
                'remove_group_ids' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1],
                    'description' => 'Groups to remove.'],
            ],
            'required' => ['grouping_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'grouping_id' => ['type' => 'integer'],
                'group_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Groups in it now.'],
            ],
            'required' => ['grouping_id', 'group_ids'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        [$grouping, $course, $context] = \local_aiintegration\tools\groupings::require_grouping((int) $arguments['grouping_id']);
        $add = array_values(array_unique(array_map('intval', $arguments['add_group_ids'] ?? [])));
        $remove = array_values(array_unique(array_map('intval', $arguments['remove_group_ids'] ?? [])));
        if (!$add && !$remove) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give add_group_ids or remove_group_ids.');
        }
        if (array_intersect($add, $remove)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: a group cannot be both added and removed.');
        }
        foreach (array_merge($add, $remove) as $groupid) {
            [$group] = engine::require_group($groupid);
            if ($group->courseid != $course->id) {
                throw new tool_exception('group_not_accessible', 'Group ' . $groupid . ' does not exist or you do not have '
                    . 'access to it.', 'denied');
            }
        }
        $preview = [
            'action' => 'Change the grouping "' . helper::plain_string($grouping->name, $context) . '": add ' . count($add)
                . ' groups, remove ' . count($remove) . '.',
        ];
        return new plan($preview, function () use ($grouping, $course, $context, $add, $remove) {
            foreach ($add as $groupid) {
                groups_assign_grouping($grouping->id, $groupid);
            }
            foreach ($remove as $groupid) {
                groups_unassign_grouping($grouping->id, $groupid);
            }
            return (new tool_result([
                'grouping_id' => (int) $grouping->id,
                'group_ids' => array_map('intval', array_keys(groups_get_all_groups($course->id, 0, $grouping->id, 'g.id'))),
            ]))->with_target($context, (int) $course->id, 'grouping', (int) $grouping->id);
        });
    }
}
