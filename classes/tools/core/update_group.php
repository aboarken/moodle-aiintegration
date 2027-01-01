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
 * Tool: rename a group or change its description.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_group extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_group';
    }

    #[\Override]
    public function title(): string {
        return 'Update group';
    }

    #[\Override]
    public function description(): string {
        return 'Changes the name or the description of an existing group, identified by its group id (from '
            . 'moodle_list_course_groups). Only the values given are changed; membership is not affected. Requires '
            . 'permission to manage groups in the course the group belongs to.';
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
        return [
            'type' => 'object',
            'properties' => [
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the group.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254, 'description' => 'New name.'],
            ] + content::text_arguments('description', 'New description.'),
            'required' => ['group_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'group' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'course_id' => ['type' => 'integer'],
                    ],
                    'required' => ['id', 'name', 'course_id'],
                ],
            ],
            'required' => ['group'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        [$group, $course, $context] = engine::require_group((int) $arguments['group_id']);
        engine::require_capability('moodle/course:managegroups', $context, 'manage groups');
        $changes = [];
        if (isset($arguments['name'])) {
            $name = content::name($arguments['name']);
            $other = groups_get_group_by_name($course->id, $name);
            if ($other && $other != $group->id) {
                throw new tool_exception('group_name_taken', 'This course already has a group named "' . $name . '".');
            }
            $group->name = $changes['name'] = $name;
        }
        if (isset($arguments['description'])) {
            $group->description = content::to_html($arguments['description'], $arguments['description_format']);
            $group->descriptionformat = FORMAT_HTML;
            $changes['description'] = '[' . \core_text::strlen($arguments['description']) . ' characters]';
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: nothing to change. Give name or description.');
        }
        $preview = [
            'action' => 'Change the group with id ' . $group->id . ' in the course "' . helper::plain_string(
                $course->fullname,
                $context
            ) . '".',
            'group_id' => (int) $group->id,
            'changes' => $changes,
        ];
        return new plan($preview, function () use ($group, $context) {
            groups_update_group($group);
            $saved = groups_get_group($group->id, '*', MUST_EXIST);
            return (new tool_result(['group' => [
                'id' => (int) $saved->id,
                'name' => helper::plain_string($saved->name, $context),
                'course_id' => (int) $saved->courseid,
            ]]))->with_target($context, (int) $saved->courseid, 'group', (int) $saved->id);
        });
    }
}
