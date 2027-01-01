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

/**
 * Tool: delete a calendar event.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_calendar_event extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_calendar_event';
    }

    #[\Override]
    public function title(): string {
        return 'Delete calendar event';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes a course, group or personal calendar event. It disappears from the calendars of everyone who saw '
            . 'it and cannot be restored. Events that belong to an activity cannot be deleted here. Requires permission '
            . 'to delete that event.';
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
        return ['moodle/calendar:manageownentries'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['event_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the event.']],
            'required' => ['event_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['event_id' => ['type' => 'integer'], 'deleted' => ['type' => 'boolean']],
            'required' => ['event_id', 'deleted'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        $event = \local_aiintegration\tools\calendar::require_event((int) $arguments['event_id']);
        if (!calendar_delete_event_allowed($event)) {
            throw new tool_exception('permission_denied', 'You do not have permission to delete this calendar event.', 'denied');
        }
        $described = \local_aiintegration\tools\calendar::describe($event);
        $context = $event->context;
        $preview = [
            'action' => 'Delete the ' . $described['type'] . ' calendar event "' . $described['name'] . '" of '
                . userdate($event->timestart) . '.',
            'can_be_undone' => 'No.',
        ];
        $id = (int) $event->id;
        return new plan($preview, function () use ($id, $context, $described) {
            global $DB;
            \calendar_event::load($id)->delete(false);
            if ($DB->record_exists('event', ['id' => $id])) {
                throw new tool_exception('event_not_deleted', 'Moodle did not delete the event.');
            }
            return (new tool_result(['event_id' => $id, 'deleted' => true]))
                ->with_target($context, $described['course_id'], 'calendar_event', $id);
        });
    }
}
