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
 * Tool: create a calendar event.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_calendar_event extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_calendar_event';
    }

    #[\Override]
    public function title(): string {
        return 'Create calendar event';
    }

    #[\Override]
    public function description(): string {
        return 'Adds an event to the Moodle calendar: for everyone in a course (give course_id), for one group of a course '
            . '(give group_id), or a personal event that only the current user sees (give neither). Course and group '
            . 'events appear in the calendars of the participants and in their upcoming events. Dates of activities, '
            . 'such as an assignment deadline, are not calendar events of this kind: they come from the activity. '
            . 'Requires permission to manage calendar entries of that kind.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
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
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Name of the event.'],
                'start' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Start of the event, ISO 8601.'],
                'duration_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 525600, 'default' => 0,
                    'description' => 'Length of the event in minutes. 0 for an event without duration.'],
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'For a course event: the course.'],
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'For a group event: the group.'],
            ] + content::text_arguments('description', 'Optional description of the event.'),
            'required' => ['name', 'start'],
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
        global $CFG, $USER;
        require_once($CFG->dirroot . '/calendar/lib.php');

        if (isset($arguments['course_id']) && isset($arguments['group_id'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give course_id or group_id, not both.');
        }
        $properties = ['name' => content::name($arguments['name']), 'timestart' => content::date($arguments['start'], 'start'),
            'timeduration' => (int) $arguments['duration_minutes'] * MINSECS, 'format' => FORMAT_HTML, 'visible' => 1,
            'description' => content::to_html($arguments['description'] ?? '', $arguments['description_format']),
            'courseid' => 0, 'groupid' => 0, 'userid' => $USER->id, 'eventtype' => 'user', 'modulename' => '', 'instance' => 0];
        if (!$properties['timestart']) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: start is required.');
        }
        $context = \context_user::instance($USER->id);
        $where = 'your own calendar';
        if (isset($arguments['group_id'])) {
            [$group, $course, $context] = engine::require_group((int) $arguments['group_id']);
            $properties = ['courseid' => (int) $course->id, 'groupid' => (int) $group->id, 'eventtype' => 'group'] + $properties;
            $where = 'the calendar of the group "' . helper::plain_string($group->name, $context) . '"';
        } else if (isset($arguments['course_id'])) {
            [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
            $properties = ['courseid' => (int) $course->id, 'eventtype' => 'course'] + $properties;
            $where = 'the calendar of the course "' . helper::plain_string($course->fullname, $context) . '"';
        }
        // Moodle's own rule for who may add which kind of event.
        if (!calendar_add_event_allowed((object) ($properties + ['context' => $context]))) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to add this kind of calendar event here.',
                'denied'
            );
        }
        $preview = [
            'action' => 'Add the event "' . $properties['name'] . '" on ' . userdate($properties['timestart']) . ' to ' . $where
                . '.',
            'seen_by' => $properties['eventtype'] === 'user' ? 'Only you.' : 'The participants concerned.',
        ];
        return new plan($preview, function () use ($properties, $context) {
            $event = \calendar_event::create((object) $properties, false);
            if (!$event || empty($event->id)) {
                throw new tool_exception('event_not_created', 'Moodle did not create the event.');
            }
            return (new tool_result(['event' => \local_aiintegration\tools\calendar::describe($event)]))
                ->with_target($context, $properties['courseid'] ?: null, 'calendar_event', (int) $event->id);
        });
    }
}
