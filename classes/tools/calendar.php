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

namespace local_aiintegration\tools;

use local_aiintegration\execution\tool_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/calendar/lib.php');

/**
 * What the calendar tools share.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar {
    /**
     * Resolve a calendar event the current user can see and that was made by hand, not by an activity.
     *
     * An event that does not exist and one the user may not see are reported identically.
     *
     * @param int $eventid Event id.
     * @return \calendar_event
     * @throws tool_exception When the event is missing, not visible, or belongs to an activity.
     */
    public static function require_event(int $eventid): \calendar_event {
        global $DB;

        $denied = new tool_exception('event_not_accessible', 'Calendar event ' . $eventid . ' does not exist or you do not have '
            . 'access to it.', 'denied');
        if ($eventid <= 0 || !$DB->record_exists('event', ['id' => $eventid])) {
            throw $denied;
        }
        $event = \calendar_event::load($eventid);
        if (!calendar_view_event_allowed($event)) {
            throw $denied;
        }
        if (!empty($event->modulename) || !in_array($event->eventtype, ['course', 'group', 'user'], true)) {
            throw new tool_exception('event_not_editable', 'This event belongs to an activity or to the site or a category. '
                . 'Change the activity\'s dates, or edit the event in Moodle.');
        }
        return $event;
    }

    /**
     * Describe an event.
     *
     * @param \calendar_event $event The event.
     * @return array
     */
    public static function describe(\calendar_event $event): array {
        return [
            'id' => (int) $event->id,
            'name' => trim(html_entity_decode(strip_tags(format_string($event->name)), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'type' => (string) $event->eventtype,
            'course_id' => $event->courseid ? (int) $event->courseid : null,
            'group_id' => $event->groupid ? (int) $event->groupid : null,
            'start' => helper::iso_date($event->timestart),
            'duration_minutes' => (int) round($event->timeduration / MINSECS),
        ];
    }

    /**
     * JSON schema of a described event.
     *
     * @return array
     */
    public static function schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => ['course', 'group', 'user']],
                'course_id' => ['type' => ['integer', 'null']],
                'group_id' => ['type' => ['integer', 'null']],
                'start' => helper::date_schema('Start.'),
                'duration_minutes' => ['type' => 'integer'],
            ],
            'required' => ['id', 'name', 'type', 'course_id', 'group_id', 'start', 'duration_minutes'],
        ];
    }
}
