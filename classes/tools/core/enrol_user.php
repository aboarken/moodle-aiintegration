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
 * Tool: enrol a user in a course, or change their manual enrolment.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_user extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_enrol_user';
    }

    #[\Override]
    public function title(): string {
        return 'Enrol user';
    }

    #[\Override]
    public function description(): string {
        return 'Enrols a user in a course with a role, using the course\'s manual enrolment method, or changes the start, '
            . 'end or suspended state of a user who is already enrolled that way. Find the user id with '
            . 'moodle_search_users. The role is given by its short name (for example student, teacher, editingteacher) '
            . 'and must be one the current user is allowed to assign in that course. Requires permission to enrol users '
            . 'manually in the course. The user may receive a welcome message from Moodle.';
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
        return ['enrol/manual:enrol'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user to enrol.'],
                'role' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'default' => 'student',
                    'description' => 'Short name of the role to give the user in the course.'],
                'start_date' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Optional start of the enrolment, ISO 8601.'],
                'end_date' => ['type' => ['string', 'null'], 'maxLength' => 40,
                    'description' => 'Optional end of the enrolment, ISO 8601.'],
                'suspended' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to enrol the user in a suspended state, or to suspend an existing enrolment.'],
            ],
            'required' => ['course_id', 'user_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'full_name' => ['type' => 'string'],
                'course_id' => ['type' => 'integer'],
                'roles' => ['type' => 'array', 'items' => ['type' => 'string'],
                    'description' => 'Role short names the user now has in the course.'],
                'suspended' => ['type' => 'boolean'],
                'was_already_enrolled' => ['type' => 'boolean'],
            ],
            'required' => ['user_id', 'full_name', 'course_id', 'roles', 'suspended', 'was_already_enrolled'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('enrol/manual:enrol', $context, 'enrol users');
        [$plugin, $instance] = self::manual_instance($course);

        $user = $DB->get_record('user', ['id' => (int) $arguments['user_id'], 'deleted' => 0]);
        if (!$user || isguestuser($user)) {
            throw new tool_exception('user_not_found', 'User ' . (int) $arguments['user_id'] . ' does not exist.', 'denied');
        }
        // Only roles this user may assign here can be given, exactly as in Moodle's enrolment dialog.
        $assignable = get_assignable_roles($context, ROLENAME_SHORT);
        $roleid = array_search($arguments['role'], $assignable, true);
        if ($roleid === false) {
            throw new tool_exception('role_not_assignable', 'You cannot assign the role "' . s($arguments['role'])
                . '" in this course. Roles you can assign: ' . (implode(', ', $assignable) ?: 'none') . '.', 'denied');
        }
        $existing = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id]);
        if ($existing) {
            engine::require_capability('enrol/manual:manage', $context, 'change existing enrolments');
        }
        $start = content::date($arguments['start_date'] ?? null, 'start_date');
        $end = content::date($arguments['end_date'] ?? null, 'end_date');
        if ($end && $end <= ($start ?: time())) {
            throw new tool_exception(
                'invalid_arguments',
                'Invalid arguments: end_date must be in the future and after start_date.'
            );
        }
        $status = $arguments['suspended'] ? ENROL_USER_SUSPENDED : ENROL_USER_ACTIVE;

        $name = fullname($user, has_capability('moodle/site:viewfullnames', $context));
        $preview = [
            'action' => ($existing ? 'Change the enrolment of ' : 'Enrol ') . $name . ' in the course "'
                . helper::plain_string($course->fullname, $context) . '" with the role "' . $arguments['role'] . '"'
                . ($arguments['suspended'] ? ', suspended' : '') . '.',
            'user_id' => (int) $user->id,
            'course_id' => (int) $course->id,
            'start_date' => helper::iso_date($start),
            'end_date' => helper::iso_date($end),
        ];
        return new plan($preview, function () use (
            $plugin,
            $instance,
            $user,
            $roleid,
            $start,
            $end,
            $status,
            $context,
            $course,
            $name,
            $existing
) {
            global $DB;

            $plugin->enrol_user($instance, $user->id, $roleid, $start, $end, $status);
            $enrolment = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $user->id], '*', MUST_EXIST);
            $roles = array_values(array_map(fn($role) => $role->shortname, get_user_roles($context, $user->id, false)));
            return (new tool_result([
                'user_id' => (int) $user->id,
                'full_name' => $name,
                'course_id' => (int) $course->id,
                'roles' => array_values(array_unique($roles)),
                'suspended' => $enrolment->status == ENROL_USER_SUSPENDED,
                'was_already_enrolled' => (bool) $existing,
            ]))->with_target($context, (int) $course->id, 'user', (int) $user->id);
        });
    }

    /**
     * The enabled manual enrolment method of a course.
     *
     * @param \stdClass $course The course.
     * @return array [\enrol_plugin plugin, \stdClass instance]
     * @throws tool_exception When the course has no usable manual enrolment method.
     */
    public static function manual_instance(\stdClass $course): array {
        $plugin = enrol_get_plugin('manual');
        if ($plugin && enrol_is_enabled('manual')) {
            foreach (enrol_get_instances($course->id, true) as $instance) {
                if ($instance->enrol === 'manual') {
                    return [$plugin, $instance];
                }
            }
        }
        throw new tool_exception('manual_enrolment_unavailable', 'Manual enrolment is not enabled for this course, so users '
            . 'cannot be enrolled or unenrolled through this tool.');
    }
}
