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
 * Tool: enable or disable an enrolment method of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_enrolment_method_status extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_set_enrolment_method_status';
    }

    #[\Override]
    public function title(): string {
        return 'Switch an enrolment method on or off';
    }

    #[\Override]
    public function description(): string {
        return 'Switches one enrolment method of a course on or off. Switching a method off does not unenrol anyone, but '
            . 'everyone enrolled through it loses access to the course until it is switched on again; switching self '
            . 'enrolment on lets people enrol themselves. Find the method id with moodle_list_enrolment_methods. '
            . 'Requires permission to configure enrolment in the course and that kind of enrolment.';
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
    public function required_capabilities(): array {
        return ['moodle/course:enrolconfig'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'method_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the enrolment method.'],
                'enabled' => ['type' => 'boolean', 'description' => 'True to switch it on, false to switch it off.'],
            ],
            'required' => ['method_id', 'enabled'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['method_id' => ['type' => 'integer'], 'enabled' => ['type' => 'boolean']],
            'required' => ['method_id', 'enabled'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB, $USER;

        $id = (int) $arguments['method_id'];
        $denied = new tool_exception('method_not_accessible', 'Enrolment method ' . $id . ' does not exist or you do not have '
            . 'access to it.', 'denied');
        $instance = $DB->get_record('enrol', ['id' => $id]);
        if (!$instance) {
            throw $denied;
        }
        try {
            [$course, $context] = engine::require_course_access((int) $instance->courseid);
        } catch (tool_exception $e) {
            throw $denied;
        }
        engine::require_capability('moodle/course:enrolconfig', $context, 'configure enrolment in this course');
        $plugin = enrol_get_plugin($instance->enrol);
        // The enrolment plugin's own rule for who may switch its instances on and off.
        if (!$plugin || !$plugin->can_hide_show_instance($instance)) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to switch this enrolment method on or off.',
                'denied'
            );
        }
        $enable = (bool) $arguments['enabled'];
        if (($instance->status == ENROL_INSTANCE_ENABLED) === $enable) {
            throw new tool_exception('nothing_to_change', 'This enrolment method is already switched ' . ($enable ? 'on.'
                : 'off.'));
        }
        $users = $DB->count_records('user_enrolments', ['enrolid' => $instance->id]);
        if (
            !$enable && $DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $USER->id])
                && !is_viewing($context)
        ) {
            throw new tool_exception('would_lock_yourself_out', 'You are enrolled through this method yourself, so switching it '
                . 'off would remove your own access to the course. Do it in Moodle if that is what you want.');
        }
        $name = trim(strip_tags($plugin->get_instance_name($instance)));
        $preview = [
            'action' => 'Switch ' . ($enable ? 'on' : 'off') . ' the enrolment method "' . $name . '" of the course "'
                . helper::plain_string($course->fullname, $context) . '".',
            'users_enrolled_through_it' => $users,
            'effect' => $enable ? 'The method becomes usable; people enrolled through it regain access.'
                : 'Nobody is unenrolled, but those ' . $users . ' users lose access to the course until it is switched on again.',
        ];
        return new plan($preview, function () use ($plugin, $instance, $enable, $course, $context) {
            global $DB;
            $plugin->update_status($instance, $enable ? ENROL_INSTANCE_ENABLED : ENROL_INSTANCE_DISABLED);
            $now = $DB->get_field('enrol', 'status', ['id' => $instance->id]) == ENROL_INSTANCE_ENABLED;
            if ($now !== $enable) {
                throw new tool_exception('status_not_changed', 'Moodle did not change the enrolment method.');
            }
            return (new tool_result(['method_id' => (int) $instance->id, 'enabled' => $now]))
                ->with_target($context, (int) $course->id, 'enrol', (int) $instance->id);
        });
    }
}
