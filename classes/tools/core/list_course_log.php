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
 * Tool: the activity log of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_log extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_course_log';
    }

    #[\Override]
    public function title(): string {
        return 'List course log';
    }

    #[\Override]
    public function description(): string {
        return 'Lists what happened in a course according to Moodle\'s log, newest first: when, who, what kind of event '
            . '(for example "Course module viewed" or "Submission created"), and the activity it concerned. Filter by '
            . 'user, by activity and by period; without a period the last seven days are covered. Use it to see whether '
            . 'a student has been active, or who changed something. It is the same information as the course\'s Logs '
            . 'report, without IP addresses. Requires permission to view the course logs; in separate groups only '
            . 'members of the user\'s own groups are included. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'reports';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['report/log:view'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only events caused by this user.'],
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only events of this activity.'],
                'from' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Only events at or after this time, ISO 8601.'],
                'to' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Only events before this time, ISO 8601.'],
            ] + helper::paging_arguments('events'),
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'events' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'time' => helper::date_schema('When it happened.'),
                            'user_id' => ['type' => ['integer', 'null']],
                            'user_name' => ['type' => 'string'],
                            'event' => ['type' => 'string', 'description' => 'Name of the kind of event.'],
                            'component' => ['type' => 'string',
                                'description' => 'The part of Moodle it came from, for example mod_quiz.'],
                            'action' => ['type' => 'string', 'enum' => ['create', 'read', 'update', 'delete', 'other']],
                            'cmid' => ['type' => ['integer', 'null'],
                                'description' => 'The activity concerned, when there is one.'],
                        ],
                        'required' => ['time', 'user_id', 'user_name', 'event', 'component', 'action', 'cmid'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['events', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('report/log:view', $context, 'view the logs of this course');
        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        $reader = $readers['logstore_standard'] ?? reset($readers);
        if (!$reader) {
            throw new tool_exception('logs_unavailable', 'This site does not keep a log that can be read.');
        }
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $from = isset($arguments['from']) ? \local_aiintegration\tools\content::date($arguments['from'], 'from')
            : time() - WEEKSECS;
        $to = isset($arguments['to']) ? \local_aiintegration\tools\content::date($arguments['to'], 'to') : time() + MINSECS;

        $select = 'courseid = :courseid AND timecreated >= :from AND timecreated < :to AND anonymous = 0';
        $params = ['courseid' => $course->id, 'from' => $from, 'to' => $to];
        if (isset($arguments['user_id'])) {
            // Also establishes that the caller may see this participant at all.
            $params['userid'] = (int) engine::require_participant((int) $arguments['user_id'], $course, $context)->id;
            $select .= ' AND userid = :userid';
        } else {
            $groups = engine::visible_group_ids($course, $context);
            if ($groups !== null) {
                // Separate groups: only the members of the caller's own groups, as in the Logs report.
                $members = $groups ? array_keys(get_enrolled_users($context, '', $groups, 'u.id')) : [];
                [$insql, $inparams] = $DB->get_in_or_equal($members ?: [0], SQL_PARAMS_NAMED, 'member');
                $select .= ' AND userid ' . $insql;
                $params += $inparams;
            }
        }
        if (isset($arguments['cmid'])) {
            [$cm] = engine::require_activity_access((int) $arguments['cmid']);
            if ($cm->course != $course->id) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . (int) $cm->id
                    . ' is not in this course.');
            }
            $select .= ' AND contextlevel = :level AND contextinstanceid = :cmid';
            $params += ['level' => CONTEXT_MODULE, 'cmid' => $cm->id];
        }

        $total = $reader->get_events_select_count($select, $params);
        $events = [];
        $names = [];
        $fullnames = has_capability('moodle/site:viewfullnames', $context);
        foreach ($reader->get_events_select($select, $params, 'timecreated DESC, id DESC', $offset, $limit) as $event) {
            $userid = (int) $event->userid;
            if ($userid && !isset($names[$userid])) {
                $user = \core_user::get_user($userid);
                $names[$userid] = $user ? fullname($user, $fullnames) : '';
            }
            $events[] = [
                'time' => helper::iso_date($event->timecreated),
                'user_id' => $userid ?: null,
                'user_name' => $names[$userid] ?? '',
                'event' => (string) $event->get_name(),
                'component' => (string) $event->component,
                'action' => ['c' => 'create', 'r' => 'read', 'u' => 'update', 'd' => 'delete'][$event->crud] ?? 'other',
                'cmid' => $event->contextlevel == CONTEXT_MODULE ? (int) $event->contextinstanceid : null,
            ];
        }
        return (new tool_result(['events' => $events] + helper::page_info($total, $offset, $limit)))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
