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

namespace local_aiattendance\aiintegration;

use local_aiintegration\adapter\api;
use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;

/**
 * Tool: record attendance for a session.
 *
 * @package    local_aiattendance
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class take_attendance extends \local_aiintegration\adapter\write_tool {
    #[\Override]
    public function name(): string {
        return 'mod_attendance_take_attendance';
    }

    #[\Override]
    public function title(): string {
        return 'Take attendance';
    }

    #[\Override]
    public function description(): string {
        return 'Records attendance for one session: for each listed participant a status code (from '
            . 'mod_attendance_get_register, for example P or A) and optionally a remark. Participants not listed keep '
            . 'what was recorded before. It is recorded as taken by the current user, and the attendance grade is '
            . 'updated when the activity is graded. Requires permission to take attendance, and permission to change '
            . 'attendance when the session already has a register.';
    }

    #[\Override]
    public function toolset(): string {
        return 'mod_attendance';
    }

    #[\Override]
    public function operation_class(): string {
        // Attendance can count towards grades.
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/attendance:takeattendances'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'session_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the session.'],
                'records' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 200,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => 'integer', 'minimum' => 1],
                            'status' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10,
                                'description' => 'Status code, exactly as listed for the session.'],
                            'remark' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional plain text remark.'],
                        ],
                        'required' => ['user_id', 'status'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['session_id', 'records'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'session_id' => ['type' => 'integer'],
                'recorded' => ['type' => 'integer',
                    'description' => 'Number of participants whose attendance is now recorded as asked.'],
            ],
            'required' => ['session_id', 'recorded'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$session, $structure, $cm, $course, $context] = attendance::require_session((int) $arguments['session_id']);
        api::require_capability('mod/attendance:takeattendances', $context, 'take attendance');
        if (!empty($session->lasttaken)) {
            api::require_capability('mod/attendance:changeattendances', $context, 'change attendance that was already taken');
        }

        $codes = [];
        foreach ($structure->get_statuses() as $status) {
            $codes[(string) $status->acronym] = (int) $status->id;
        }
        $users = $structure->get_users((int) $session->groupid, 0);
        $formdata = [];
        $counts = [];
        foreach ($arguments['records'] as $record) {
            $userid = (int) $record['user_id'];
            // One answer for unknown users and users who are not on this register.
            if (!isset($users[$userid])) {
                throw api::denied('user_not_on_register', 'User ' . $userid . ' is not on the register of this session.');
            }
            if (!isset($codes[$record['status']])) {
                throw api::error('invalid_arguments', 'Invalid arguments: "' . clean_param($record['status'], PARAM_ALPHANUMEXT)
                    . '" is not a status of this session. Use one of: ' . implode(', ', array_keys($codes)) . '.');
            }
            if (isset($formdata['user' . $userid])) {
                throw api::error('invalid_arguments', 'Invalid arguments: user ' . $userid . ' is listed twice.');
            }
            // The field names the Attendance plugin's own form uses.
            $formdata['user' . $userid] = $codes[$record['status']];
            $formdata['remarks' . $userid] = trim(clean_param($record['remark'] ?? '', PARAM_TEXT));
            $counts[$record['status']] = ($counts[$record['status']] ?? 0) + 1;
        }

        $name = format_string($cm->name, true, ['context' => $context]);
        $when = userdate($session->sessdate);
        return api::plan(
            'Record attendance for ' . count($arguments['records']) . ' participants in the session of ' . $when . ' of "'
                . $name . '".',
            [
                'per_status' => $counts,
                'replaces_existing_register' => !empty($session->lasttaken),
                'note' => 'Attendance can count towards the course grade.',
            ],
            function () use ($structure, $session, $course, $context, $formdata) {
                // The method the plugin's own "take attendance" page calls with its form data.
                $structure->take_from_form_data((object) $formdata);

                $log = $structure->get_session_log($session->id);
                $recorded = 0;
                foreach ($formdata as $key => $value) {
                    if (strpos($key, 'user') === 0) {
                        $userid = (int) substr($key, 4);
                        $recorded += (int) (isset($log[$userid]) && (int) $log[$userid]->statusid === $value);
                    }
                }
                if ($recorded * 2 !== count($formdata)) {
                    throw api::error('attendance_not_recorded', 'The Attendance plugin did not record every entry.');
                }
                return api::result(
                    ['session_id' => (int) $session->id, 'recorded' => $recorded],
                    $context,
                    (int) $course->id,
                    'attendance_session',
                    (int) $session->id
                );
            }
        );
    }
}
