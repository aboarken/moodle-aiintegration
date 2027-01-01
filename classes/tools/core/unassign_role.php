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
 * Tool: remove a role from a participant in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unassign_role extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_unassign_role';
    }

    #[\Override]
    public function title(): string {
        return 'Take a role away from a participant in a course';
    }

    #[\Override]
    public function description(): string {
        return 'Takes one role away from a participant in a course. The person stays enrolled; to remove them from the '
            . 'course use moodle_unenrol_user. Only roles that were given by hand and that Moodle lets the current user '
            . 'assign can be taken away, and not the current user\'s own roles. Roles given by an enrolment method other '
            . 'than manual are controlled by that method. Requires permission to assign roles in the course.';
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
        global $DB, $USER;

        [$course, $context, $user, $roleid] = \local_aiintegration\tools\roles::resolve($arguments);
        if ($user->id == $USER->id) {
            throw new tool_exception('account_protected', 'You cannot take away your own roles through this tool.', 'denied');
        }
        // Only assignments made by hand: those made by an enrolment plugin belong to that plugin.
        if (
            !$DB->record_exists('role_assignments', ['roleid' => $roleid, 'userid' => $user->id, 'contextid' => $context->id,
                'component' => ''])
        ) {
            throw new tool_exception('role_not_assigned', 'This participant does not have that role by hand in this course.');
        }
        $preview = [
            'action' => 'Take the role "' . $arguments['role'] . '" away from '
                . fullname($user, has_capability('moodle/site:viewfullnames', $context)) . ' in the course "'
                . helper::plain_string($course->fullname, $context) . '".',
            'effect' => 'They lose what only that role allowed. They stay enrolled.',
        ];
        return new plan($preview, function () use ($course, $context, $user, $roleid) {
            role_unassign($roleid, $user->id, $context->id);
            return (new tool_result(['user_id' => (int) $user->id,
                'roles' => \local_aiintegration\tools\roles::names((int) $user->id, $context)]))
                ->with_target($context, (int) $course->id, 'user', (int) $user->id);
        });
    }
}
