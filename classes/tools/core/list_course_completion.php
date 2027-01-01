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
 * Tool: completion progress of the participants of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_completion extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_course_completion';
    }

    #[\Override]
    public function title(): string {
        return 'List course completion progress';
    }

    #[\Override]
    public function description(): string {
        return 'Gives an overview of completion progress in a course, like the Activity completion report: the list of '
            . 'tracked activities and, for each tracked participant (normally the students), how many they completed, '
            . 'which ones are still incomplete, and whether they completed the course. Use it to find who is behind or '
            . 'who has not done a particular activity. Requires permission to view the course progress reports. With '
            . 'separate groups, users without access to all groups must pass the group_id of one of their groups. '
            . 'Results are paginated by participant.';
    }

    #[\Override]
    public function toolset(): string {
        return 'completion';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['report/progress:view'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only report on members of this group.'],
            ] + helper::paging_arguments('participants'),
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'activities' => [
                    'type' => 'array',
                    'description' => 'The activities with completion tracking, in course order.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'cmid' => ['type' => 'integer'],
                            'type' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                        ],
                        'required' => ['cmid', 'type', 'name'],
                    ],
                ],
                'participants' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'completed_count' => ['type' => 'integer', 'description' => 'Tracked activities completed.'],
                            'incomplete_cmids' => ['type' => 'array', 'items' => ['type' => 'integer'],
                                'description' => 'Course module ids of tracked activities not yet completed.'],
                            'course_complete' => ['type' => ['boolean', 'null'],
                                'description' => 'Null when the course has no completion criteria.'],
                        ],
                        'required' => ['user_id', 'full_name', 'completed_count', 'incomplete_cmids', 'course_complete'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['activities', 'participants', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('report/progress:view', $context, 'view the completion report');
        $info = new \completion_info($course);
        if (!$info->is_enabled()) {
            throw new tool_exception('completion_disabled', 'Completion tracking is not enabled for this course.');
        }
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $groups = engine::resolve_group_filter($course, $context, (int) ($arguments['group_id'] ?? 0));
        if ($groups !== null && count($groups) > 1) {
            throw new tool_exception('group_required', 'This course uses separate groups and you belong to several. '
                . 'Pass group_id with one of your groups: ' . implode(', ', $groups) . '.');
        }

        $cms = array_filter($info->get_activities(), fn($cm) => $cm->uservisible);
        $activities = [];
        foreach ($cms as $cm) {
            $activities[] = [
                'cmid' => (int) $cm->id,
                'type' => $cm->modname,
                'name' => helper::plain_string($cm->name, $cm->context),
            ];
        }
        $participants = [];
        $total = 0;
        if ($groups !== []) {
            $groupid = $groups[0] ?? 0;
            $total = (int) $info->get_num_tracked_users('', [], $groupid);
            $progress = $info->get_progress_all(
                '',
                [],
                $groupid,
                'u.lastname ASC, u.firstname ASC, u.id ASC',
                $limit,
                $offset,
                $context
            );
            $hascriteria = $info->has_criteria();
            $fullnames = has_capability('moodle/site:viewfullnames', $context);
            foreach ($progress as $user) {
                $incomplete = [];
                foreach ($cms as $cm) {
                    $state = $user->progress[$cm->id]->completionstate ?? COMPLETION_INCOMPLETE;
                    if ($state == COMPLETION_INCOMPLETE) {
                        $incomplete[] = (int) $cm->id;
                    }
                }
                $participants[] = [
                    'user_id' => (int) $user->id,
                    'full_name' => fullname($user, $fullnames),
                    'completed_count' => count($cms) - count($incomplete),
                    'incomplete_cmids' => $incomplete,
                    'course_complete' => $hascriteria ? (bool) $info->is_course_complete($user->id) : null,
                ];
            }
        }
        $data = ['activities' => $activities, 'participants' => $participants]
            + helper::page_info($total, $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
