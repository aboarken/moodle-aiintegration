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
 * Tool: the activity completion of one user in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_activity_completion extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_activity_completion';
    }

    #[\Override]
    public function title(): string {
        return 'Get a user\'s activity completion';
    }

    #[\Override]
    public function description(): string {
        return 'Returns, for one user in one course, the completion state of every activity that has completion '
            . 'tracking switched on, and whether the course itself is complete. Without user_id it reports on the '
            . 'current user. Reporting on another user requires permission to view the course progress reports and, '
            . 'with separate groups, access to that user\'s group. Fails when completion tracking is off for the course. '
            . 'For an overview of all participants use moodle_list_course_completion.';
    }

    #[\Override]
    public function toolset(): string {
        return 'completion';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the user to report on. Omit for the current user.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user' => [
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'integer'], 'full_name' => ['type' => 'string']],
                    'required' => ['id', 'full_name'],
                ],
                'course_complete' => ['type' => ['boolean', 'null'],
                    'description' => 'Null when the course has no completion criteria.'],
                'activities' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'cmid' => ['type' => 'integer'],
                            'type' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                            'tracking' => ['type' => 'string', 'enum' => ['manual', 'automatic']],
                            'state' => ['type' => 'string',
                                'enum' => ['incomplete', 'complete', 'complete_pass', 'complete_fail'],
                                'description' => 'complete_fail means finished without reaching the pass grade.'],
                            'changed' => helper::date_schema('When the state last changed.'),
                            'overridden' => ['type' => 'boolean', 'description' => 'True when a teacher set the state.'],
                        ],
                        'required' => ['cmid', 'type', 'name', 'tracking', 'state', 'changed', 'overridden'],
                    ],
                ],
            ],
            'required' => ['user', 'course_complete', 'activities'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $USER;
        require_once($CFG->libdir . '/completionlib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        $info = new \completion_info($course);
        if (!$info->is_enabled()) {
            throw new tool_exception('completion_disabled', 'Completion tracking is not enabled for this course.');
        }
        $userid = (int) ($arguments['user_id'] ?? $USER->id);
        $user = $USER;
        if ($userid != $USER->id) {
            $denied = new tool_exception('completion_not_accessible', 'You do not have permission to view this user\'s '
                . 'completion, or the user is not a participant of this course.', 'denied');
            try {
                $user = engine::require_participant($userid, $course, $context);
            } catch (tool_exception $e) {
                throw $denied;
            }
            if (!completion_can_view_data($userid, $course)) {
                throw $denied;
            }
        }

        $activities = [];
        foreach ($info->get_activities() as $cm) {
            if (!$cm->uservisible) {
                continue;
            }
            $data = $info->get_data($cm, true, $userid);
            $activities[] = [
                'cmid' => (int) $cm->id,
                'type' => $cm->modname,
                'name' => helper::plain_string($cm->name, $cm->context),
                'tracking' => $cm->completion == COMPLETION_TRACKING_MANUAL ? 'manual' : 'automatic',
                'state' => [
                    COMPLETION_COMPLETE => 'complete',
                    COMPLETION_COMPLETE_PASS => 'complete_pass',
                    COMPLETION_COMPLETE_FAIL => 'complete_fail',
                ][(int) $data->completionstate] ?? 'incomplete',
                'changed' => helper::iso_date($data->timemodified ?? 0),
                'overridden' => !empty($data->overrideby),
            ];
        }
        $result = [
            'user' => ['id' => $userid, 'full_name' => fullname($user)],
            'course_complete' => $info->has_criteria() ? (bool) $info->is_course_complete($userid) : null,
            'activities' => $activities,
        ];
        return (new tool_result($result))->with_target($context, (int) $course->id, 'user', $userid);
    }
}
