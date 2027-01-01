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
 * Tool: assign a role to a participant in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_role extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_assign_role';
    }

    #[\Override]
    public function title(): string {
        return 'Give a participant a role in a course';
    }

    #[\Override]
    public function description(): string {
        return 'Gives a participant of a course an additional role in that course, for example makes a student a '
            . 'non-editing teacher. Only roles Moodle lets the current user assign in that course can be given; name '
            . 'the role by its short name, such as teacher, editingteacher or student. The person must already be '
            . 'enrolled: to enrol someone with a role use moodle_enrol_user. Requires permission to assign roles in the '
            . 'course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'useradmin';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/role:assign'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the participant.'],
                'role' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Short name of the role.'],
            ],
            'required' => ['course_id', 'user_id', 'role'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'roles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Their roles in the course now.'],
            ],
            'required' => ['user_id', 'roles'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$course, $context, $user, $roleid] = \local_aiintegration\tools\roles::resolve($arguments);
        if (user_has_role_assignment($user->id, $roleid, $context->id)) {
            throw new tool_exception('already_assigned', 'This participant already has that role in the course.');
        }
        $preview = [
            'action' => 'Give ' . fullname($user, has_capability('moodle/site:viewfullnames', $context)) . ' the role "'
                . $arguments['role'] . '" in the course "' . helper::plain_string($course->fullname, $context) . '".',
            'effect' => 'They can do whatever that role allows in this course, in addition to what they can do now.',
        ];
        return new plan($preview, function () use ($course, $context, $user, $roleid) {
            role_assign($roleid, $user->id, $context->id);
            if (!user_has_role_assignment($user->id, $roleid, $context->id)) {
                throw new tool_exception('role_not_assigned', 'Moodle did not assign the role.');
            }
            return (new tool_result(['user_id' => (int) $user->id,
                'roles' => \local_aiintegration\tools\roles::names((int) $user->id, $context)]))
                ->with_target($context, (int) $course->id, 'user', (int) $user->id);
        });
    }
}
