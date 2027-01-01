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
 * Tool: add a self-enrolment method to a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_self_enrolment extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_self_enrolment';
    }

    #[\Override]
    public function title(): string {
        return 'Add self enrolment to a course';
    }

    #[\Override]
    public function description(): string {
        return 'Adds a self-enrolment method to a course, so that people can enrol themselves, optionally only with an '
            . 'enrolment key and up to a maximum number. New members get the site\'s default role for self enrolment '
            . '(normally Student). Anyone who can see the course and, if set, knows the key can then join it, so set a '
            . 'key unless the course is meant to be open. Requires permission to configure enrolment and self enrolment '
            . 'in the course, and self enrolment to be enabled on the site.';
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
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:enrolconfig', 'enrol/self:config'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'name' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional name for this method.'],
                'enrolment_key' => ['type' => 'string', 'minLength' => 4, 'maxLength' => 50,
                    'description' => 'Key people must enter to enrol. Omit for no key.'],
                'max_enrolled' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000, 'default' => 0,
                    'description' => 'Most users that may enrol this way. 0 for no limit.'],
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
                'method_id' => ['type' => 'integer'],
                'has_key' => ['type' => 'boolean'],
                'role' => ['type' => ['string', 'null']],
            ],
            'required' => ['method_id', 'has_key', 'role'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:enrolconfig', $context, 'configure enrolment in this course');
        $plugin = enrol_is_enabled('self') ? enrol_get_plugin('self') : null;
        if (!$plugin) {
            throw new tool_exception('self_enrolment_unavailable', 'Self enrolment is not enabled on this site.');
        }
        // The plugin's own rule for who may add an instance.
        if (!$plugin->can_add_instance($course->id)) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to add self enrolment to this course.',
                'denied'
            );
        }
        $key = (string) ($arguments['enrolment_key'] ?? '');
        if ($key === '' && $plugin->get_config('requirepassword')) {
            throw new tool_exception('key_required', 'This site requires an enrolment key for self enrolment. Give enrolment_key.');
        }
        if ($key !== '' && $plugin->get_config('usepasswordpolicy') && !check_password_policy($key, $problem)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: the enrolment key does not meet the site\'s '
                . 'password policy.');
        }
        $fields = ['status' => ENROL_INSTANCE_ENABLED, 'password' => $key, 'customint3' => (int) $arguments['max_enrolled'],
            'customint6' => 1, 'name' => trim(clean_param(
                $arguments['name'] ?? '',
                PARAM_TEXT
            ))] + $plugin->get_instance_defaults();
        $role = $DB->get_field('role', 'shortname', ['id' => $fields['roleid']]) ?: null;
        $preview = [
            'action' => 'Add self enrolment to the course "' . helper::plain_string($course->fullname, $context) . '".',
            'who_can_join' => $key === '' ? 'Anyone who can see the course.' : 'Anyone who can see the course and knows the key.',
            'role_given' => $role,
            'limit' => $fields['customint3'] ?: 'none',
        ];
        return new plan($preview, function () use ($plugin, $course, $context, $fields, $role) {
            $id = $plugin->add_instance($course, $fields);
            if (!$id) {
                throw new tool_exception('method_not_added', 'Moodle did not add the enrolment method.');
            }
            return (new tool_result(['method_id' => (int) $id, 'has_key' => $fields['password'] !== '', 'role' => $role]))
                ->with_target($context, (int) $course->id, 'enrol', (int) $id);
        });
    }
}
