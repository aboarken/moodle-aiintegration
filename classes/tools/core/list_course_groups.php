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
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the groups and groupings of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_groups extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_course_groups';
    }

    #[\Override]
    public function title(): string {
        return 'List course groups';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the groups of a course and the course group mode. Users who can manage groups also get the '
            . 'groupings (named sets of groups) with the ids of the groups in each. Use it to find a group id for '
            . 'other tools. In courses with separate groups, users without access to all groups only see their own '
            . 'groups. To see who is in a group, call moodle_list_course_participants with group_id.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'group_mode' => ['type' => 'string', 'enum' => ['none', 'separate', 'visible'],
                    'description' => 'Default group mode of the course.'],
                'groups' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => helper::untrusted('Group description.')],
                            'is_member' => ['type' => 'boolean', 'description' => 'Whether the current user is a member.'],
                        ],
                        'required' => ['id', 'name', 'description', 'is_member'],
                    ],
                ],
                'groupings' => [
                    'type' => ['array', 'null'],
                    'description' => 'Null unless the user can manage groups in the course.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'group_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        ],
                        'required' => ['id', 'name', 'group_ids'],
                    ],
                ],
            ],
            'required' => ['group_mode', 'groups', 'groupings'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB, $USER;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        $restricted = engine::visible_group_ids($course, $context);
        $own = array_keys(groups_get_all_groups($course->id, $USER->id, 0, 'g.id'));

        // The group API applies the visibility setting of each group for the current user.
        $groups = [];
        foreach (groups_get_all_groups($course->id) as $group) {
            if ($restricted !== null && !in_array((int) $group->id, $restricted, true)) {
                continue;
            }
            $groups[] = [
                'id' => (int) $group->id,
                'name' => helper::plain_string($group->name, $context),
                'description' => helper::plain_text($group->description, $group->descriptionformat, $context),
                'is_member' => in_array($group->id, $own),
            ];
        }
        $groupings = null;
        if (has_capability('moodle/course:managegroups', $context)) {
            $groupings = [];
            $members = [];
            foreach (
                $DB->get_records_list(
                    'groupings_groups',
                    'groupingid',
                    array_keys($all = groups_get_all_groupings($course->id)) ?: [0],
                    'groupid'
                ) as $link
            ) {
                $members[$link->groupingid][] = (int) $link->groupid;
            }
            foreach ($all as $grouping) {
                $groupings[] = [
                    'id' => (int) $grouping->id,
                    'name' => helper::plain_string($grouping->name, $context),
                    'group_ids' => $members[$grouping->id] ?? [],
                ];
            }
        }
        $data = [
            'group_mode' => helper::group_mode_name((int) groups_get_course_groupmode($course)),
            'groups' => $groups,
            'groupings' => $groupings,
        ];
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
