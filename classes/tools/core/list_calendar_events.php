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
use local_aiintegration\tools\helper;

/**
 * Tool: calendar events.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_calendar_events extends tool {
    /** @var int Longest period that can be requested, in days. */
    private const MAX_DAYS = 366;

    #[\Override]
    public function name(): string {
        return 'moodle_list_calendar_events';
    }

    #[\Override]
    public function title(): string {
        return 'List calendar events';
    }

    #[\Override]
    public function description(): string {
        return 'Lists events from the user\'s Moodle calendar that start within a period, in chronological order: '
            . 'activity deadlines and opening dates, course events, group events, site events and the user\'s personal '
            . 'events. Use it for questions like "what is due next week". Without a period it covers the next 30 days; '
            . 'the longest period is 366 days. Pass course_id to limit the list to one course. Only events the user '
            . 'would see in their own Moodle calendar are returned.';
    }

    #[\Override]
    public function toolset(): string {
        return 'calendar';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Start of the period, ISO 8601, for example 2027-01-15 or 2027-01-15T09:00:00Z. '
                        . 'Defaults to now.'],
                'to' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'End of the period, ISO 8601. Defaults to 30 days after the start.'],
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only events of this course.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25,
                    'description' => 'Maximum number of events to return. The site may enforce a lower maximum.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Start of the period used, ISO 8601 in UTC.'],
                'to' => ['type' => 'string', 'description' => 'End of the period used, ISO 8601 in UTC.'],
                'events' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => helper::untrusted('Event description.')],
                            'type' => ['type' => 'string',
                                'description' => 'site, category, course, group or user (a personal event).'],
                            'start' => ['type' => 'string', 'description' => 'ISO 8601 in UTC.'],
                            'duration_minutes' => ['type' => 'integer', 'description' => '0 for a point in time.'],
                            'course_id' => ['type' => ['integer', 'null']],
                            'cmid' => ['type' => ['integer', 'null'], 'description' => 'Set for events created by an activity.'],
                            'activity_type' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['id', 'name', 'description', 'type', 'start', 'duration_minutes', 'course_id',
                            'cmid', 'activity_type'],
                    ],
                ],
                'truncated' => ['type' => 'boolean',
                    'description' => 'True when more events exist in the period; narrow the period to see them.'],
            ],
            'required' => ['from', 'to', 'events', 'truncated'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $from = isset($arguments['from']) ? self::parse_date($arguments['from'], 'from') : time();
        $to = isset($arguments['to']) ? self::parse_date($arguments['to'], 'to') : $from + 30 * DAYSECS;
        if ($to <= $from) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: "to" must be later than "from".');
        }
        if ($to - $from > self::MAX_DAYS * DAYSECS) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: the period may be at most '
                . self::MAX_DAYS . ' days.');
        }
        $limit = helper::page_size($arguments + ['limit' => 25]);

        $context = \context_system::instance();
        $courseid = SITEID;
        if (isset($arguments['course_id'])) {
            [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
            $courseid = (int) $course->id;
        }

        // Build the same filters the Moodle calendar page uses for the current user.
        $calendar = \calendar_information::create($from, $courseid);
        $filters = array_map(function ($value) {
            if ($value === true) {
                return null;
            }
            if ($value === false) {
                return [];
            }
            return is_array($value) ? $value : [$value];
        }, [$calendar->users, $calendar->groups, $calendar->courses, $calendar->categories]);
        if ($courseid != SITEID) {
            // One course only: drop personal, site and category events.
            $filters[0] = [];
            $filters[2] = [$courseid];
            $filters[3] = [];
        }
        $found = \core_calendar\local\api::get_events(
            $from,
            $to,
            null,
            null,
            null,
            null,
            $limit + 1,
            null,
            $filters[0],
            $filters[1],
            $filters[2],
            $filters[3],
            true,
            true,
            function ($event) {
                // Leave out events of activities the current user cannot see.
                if ($proxy = $event->get_course_module()) {
                    return $proxy->get_proxied_instance()->uservisible;
                }
                return true;
            }
        );

        $events = [];
        foreach (array_slice(array_values($found), 0, $limit) as $event) {
            $course = $event->get_course();
            $cm = $event->get_course_module();
            // Personal and site events carry a course id of 0 or the site course.
            $eventcourseid = $course ? (int) $course->get('id') : 0;
            if ($eventcourseid <= 0 || $eventcourseid == SITEID) {
                $eventcourseid = null;
            }
            $eventcontext = $eventcourseid ? \context_course::instance($eventcourseid) : $context;
            $times = $event->get_times();
            $events[] = [
                'id' => (int) $event->get_id(),
                'name' => helper::plain_string($event->get_name(), $eventcontext),
                'description' => helper::plain_text(
                    $event->get_description()->get_value(),
                    $event->get_description()->get_format(),
                    $eventcontext
                ),
                'type' => (string) $event->get_type(),
                'start' => helper::iso_date($times->get_start_time()->getTimestamp()),
                'duration_minutes' => (int) round(
                    ($times->get_end_time()->getTimestamp() - $times->get_start_time()->getTimestamp()) / MINSECS
                ),
                'course_id' => $eventcourseid,
                'cmid' => $cm ? (int) $cm->get('id') : null,
                'activity_type' => $cm ? (string) $cm->get('modname') : null,
            ];
        }
        $data = [
            'from' => helper::iso_date($from),
            'to' => helper::iso_date($to),
            'events' => $events,
            'truncated' => count($found) > $limit,
        ];
        return (new tool_result($data))->with_target($context, $courseid != SITEID ? $courseid : null);
    }

    /**
     * Parse an ISO 8601 date or date-time. A value without a time zone is read as UTC.
     *
     * @param string $value The value.
     * @param string $name Name of the argument, for the error message.
     * @return int Unix timestamp.
     * @throws tool_exception When the value is not a date.
     */
    private static function parse_date(string $value, string $name): int {
        $pattern = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/';
        if (preg_match($pattern, trim($value))) {
            try {
                return (new \DateTimeImmutable(trim($value), new \DateTimeZone('UTC')))->getTimestamp();
            } catch (\Exception $e) {
                // Falls through to the error below.
                unset($e);
            }
        }
        throw new tool_exception('invalid_arguments', 'Invalid arguments: "' . $name
            . '" must be an ISO 8601 date such as 2027-01-15 or 2027-01-15T09:00:00Z.');
    }
}
