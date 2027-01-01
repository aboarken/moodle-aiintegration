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
use local_aiintegration\tools\content;

/**
 * Tool: change a calendar event.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_calendar_event extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_calendar_event';
    }

    #[\Override]
    public function title(): string {
        return 'Update calendar event';
    }

    #[\Override]
    public function description(): string {
        return 'Changes the name, description, start or duration of a course, group or personal calendar event; what is '
            . 'not given stays as it is. Event ids are listed by moodle_list_calendar_events. Events that belong to an '
            . 'activity (deadlines and the like) cannot be changed here: change the activity instead. Requires '
            . 'permission to edit that event.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/calendar:manageownentries'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'event_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the event.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'start' => ['type' => 'string', 'maxLength' => 40, 'description' => 'New start, ISO 8601.'],
                'duration_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 525600],
                'description' => ['type' => 'string', 'maxLength' => 20000, 'description' => 'New description, Markdown.'],
            ],
            'required' => ['event_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['event' => \local_aiintegration\tools\calendar::schema()],
            'required' => ['event']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        $event = \local_aiintegration\tools\calendar::require_event((int) $arguments['event_id']);
        if (!calendar_edit_event_allowed($event, true)) {
            throw new tool_exception('permission_denied', 'You do not have permission to change this calendar event.', 'denied');
        }
        $changes = [];
        if (isset($arguments['name'])) {
            $changes['name'] = content::name($arguments['name']);
        }
        if (isset($arguments['start'])) {
            $changes['timestart'] = content::date($arguments['start'], 'start');
        }
        if (isset($arguments['duration_minutes'])) {
            $changes['timeduration'] = (int) $arguments['duration_minutes'] * MINSECS;
        }
        if (isset($arguments['description'])) {
            $changes['description'] = content::to_html($arguments['description'], 'markdown');
            $changes['format'] = FORMAT_HTML;
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: nothing to change.');
        }
        $context = $event->context;
        $preview = [
            'action' => 'Change the calendar event "' . \local_aiintegration\tools\calendar::describe($event)['name'] . '".',
            'changes' => array_keys($changes),
        ];
        $id = (int) $event->id;
        return new plan($preview, function () use ($id, $changes, $context) {
            $event = \calendar_event::load($id);
            // Everything the caller did not mention is passed back unchanged.
            $data = (object) ($changes + ['id' => $id, 'name' => $event->name, 'timestart' => $event->timestart,
                'timeduration' => $event->timeduration, 'description' => $event->description, 'format' => $event->format]);
            $event->update($data, false);
            $event = \calendar_event::load($id);
            return (new tool_result(['event' => \local_aiintegration\tools\calendar::describe($event)]))
                ->with_target($context, $event->courseid ? (int) $event->courseid : null, 'calendar_event', $id);
        });
    }
}
