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
use local_aiintegration\execution\tool_result;

/**
 * Tool: the sessions of an Attendance activity.
 *
 * @package    local_aiattendance
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_sessions extends \local_aiintegration\adapter\tool {
    /** @var int Most sessions returned. */
    private const LIMIT = 100;

    #[\Override]
    public function name(): string {
        return 'mod_attendance_list_sessions';
    }

    #[\Override]
    public function title(): string {
        return 'List attendance sessions';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the sessions (class meetings) of an Attendance activity between two dates, oldest first, with id, '
            . 'start time, duration, description, group and whether attendance has been recorded yet. Use it to find '
            . 'the session to take attendance for, or sessions whose register is still empty. Without dates it covers '
            . 'the four weeks before and after now. Requires permission to take attendance or view attendance reports; '
            . 'in separate groups only sessions of the user\'s own groups are listed. At most 100 sessions are returned.';
    }

    #[\Override]
    public function toolset(): string {
        return 'mod_attendance';
    }

    #[\Override]
    public function required_capabilities(): array {
        return attendance::VIEW;
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the Attendance activity.'],
                'from' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Only sessions starting at or after this, ISO 8601.'],
                'to' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Only sessions starting before this, ISO 8601.'],
                'only_not_taken' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to list only sessions without recorded attendance.'],
            ],
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'sessions' => ['type' => 'array', 'items' => attendance::session_schema()],
                'truncated' => ['type' => 'boolean'],
            ],
            'required' => ['sessions', 'truncated'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$structure, $cm, $course, $context] = attendance::resolve((int) $arguments['cmid']);
        $bounds = [];
        foreach (['from' => time() - 4 * WEEKSECS, 'to' => time() + 4 * WEEKSECS] as $name => $default) {
            $bounds[$name] = isset($arguments[$name]) ? strtotime($arguments[$name]) : $default;
            if ($bounds[$name] === false) {
                throw api::error('invalid_arguments', 'Invalid arguments: ' . $name . ' is not a date.');
            }
        }
        $select = 'attendanceid = :id AND sessdate >= :from AND sessdate < :to';
        if (!empty($arguments['only_not_taken'])) {
            $select .= ' AND (lasttaken IS NULL OR lasttaken = 0)';
        }
        $records = $DB->get_records_select('attendance_sessions', $select, ['id' => $structure->id] + $bounds, 'sessdate, id');
        $sessions = [];
        foreach ($records as $record) {
            if (!attendance::can_see_group($cm, $context, (int) $record->groupid)) {
                continue;
            }
            $sessions[] = attendance::describe($record, $context);
        }
        return api::result(
            ['sessions' => array_slice($sessions, 0, self::LIMIT), 'truncated' => count($sessions) > self::LIMIT],
            $context,
            (int) $course->id,
            'course_module',
            (int) $cm->id
        );
    }
}
