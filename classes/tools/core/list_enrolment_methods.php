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

/**
 * Tool: the enrolment methods of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_enrolment_methods extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_enrolment_methods';
    }

    #[\Override]
    public function title(): string {
        return 'List enrolment methods';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the ways people can be enrolled in a course (manual enrolment, self enrolment, guest access, cohort '
            . 'sync and so on): id, kind, name, whether it is switched on, how many users are enrolled through it, the '
            . 'role it gives, and whether it is protected by an enrolment key. The key itself is never returned. '
            . 'Requires permission to review enrolments in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:enrolreview'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.']],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'methods' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'kind' => ['type' => 'string', 'description' => 'The enrolment plugin, for example manual or self.'],
                            'name' => ['type' => 'string'],
                            'enabled' => ['type' => 'boolean'],
                            'enrolled_users' => ['type' => 'integer'],
                            'role' => ['type' => ['string', 'null'], 'description' => 'Short name of the role it gives.'],
                            'has_key' => ['type' => 'boolean'],
                        ],
                        'required' => ['id', 'kind', 'name', 'enabled', 'enrolled_users', 'role', 'has_key'],
                    ],
                ],
            ],
            'required' => ['methods'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!has_any_capability(['moodle/course:enrolreview', 'moodle/course:enrolconfig'], $context)) {
            throw new tool_exception('permission_denied', 'You do not have permission to review the enrolment methods of this '
                . 'course.', 'denied');
        }
        $roles = $DB->get_records_menu('role', null, '', 'id, shortname');
        $plugins = enrol_get_plugins(false);
        $methods = [];
        foreach (enrol_get_instances($course->id, false) as $instance) {
            $plugin = $plugins[$instance->enrol] ?? null;
            $methods[] = [
                'id' => (int) $instance->id,
                'kind' => (string) $instance->enrol,
                'name' => $plugin ? trim(strip_tags($plugin->get_instance_name($instance))) : (string) $instance->enrol,
                'enabled' => $instance->status == ENROL_INSTANCE_ENABLED && enrol_is_enabled($instance->enrol),
                'enrolled_users' => $DB->count_records('user_enrolments', ['enrolid' => $instance->id]),
                'role' => $roles[$instance->roleid] ?? null,
                'has_key' => $instance->enrol === 'self' && (string) $instance->password !== '',
            ];
        }
        return (new tool_result(['methods' => $methods]))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
