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
 * Tool: create a group in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_group extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_group';
    }

    #[\Override]
    public function title(): string {
        return 'Create group';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a new, empty group in a course. Group names must be unique within the course. Add members '
            . 'afterwards with moodle_set_group_members. Requires permission to manage groups in the course.';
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
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254, 'description' => 'Name of the group.'],
            ] + content::text_arguments('description', 'Optional description of the group.'),
            'required' => ['course_id', 'name'],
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

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:managegroups', $context, 'manage groups');
        $name = content::name($arguments['name']);
        if (groups_get_group_by_name($course->id, $name)) {
            throw new tool_exception('group_name_taken', 'This course already has a group named "' . $name . '".');
        }
        $data = (object) [
            'courseid' => $course->id,
            'name' => $name,
            'description' => content::to_html($arguments['description'] ?? '', $arguments['description_format']),
            'descriptionformat' => FORMAT_HTML,
        ];
        $preview = [
            'action' => 'Create a group named "' . $name . '" in the course "' . helper::plain_string(
                $course->fullname,
                $context
            ) . '".',
            'course_id' => (int) $course->id,
        ];
        return new plan($preview, function () use ($data, $context) {
            $id = groups_create_group($data);
            $group = groups_get_group($id, '*', MUST_EXIST);
            return (new tool_result(['group' => [
                'id' => (int) $group->id,
                'name' => helper::plain_string($group->name, $context),
                'course_id' => (int) $group->courseid,
            ]]))->with_target($context, (int) $group->courseid, 'group', (int) $group->id);
        });
    }
}
