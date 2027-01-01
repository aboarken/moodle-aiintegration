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
 * Tool: who has submitted an assignment and what is waiting to be graded.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_assignment_submissions extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_assignment_submissions';
    }

    #[\Override]
    public function title(): string {
        return 'List assignment submissions';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the participants of an assignment with the state of their submission: not submitted, draft or '
            . 'submitted, when, whether it was late, whether it has been graded and the grade. Use it to see who has '
            . 'handed in work and what still needs grading. With anonymous marking switched on, names and user ids are '
            . 'withheld and participants are numbered instead. Requires permission to grade the assignment; in separate '
            . 'groups only participants of accessible groups are listed. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'assessment';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/assign:grade'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the assignment.'],
                'only_needing_grading' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to list only submitted work that has no grade yet.'],
            ] + helper::paging_arguments('participants'),
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'assignment' => [
                    'type' => 'object',
                    'properties' => [
                        'cmid' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'due_date' => helper::date_schema('Due date.'),
                        'max_grade' => ['type' => ['number', 'null'],
                            'description' => 'Null when graded with a scale or not graded.'],
                        'anonymous_marking' => ['type' => 'boolean'],
                    ],
                    'required' => ['cmid', 'name', 'due_date', 'max_grade', 'anonymous_marking'],
                ],
                'submissions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => ['integer', 'null'], 'description' => 'Null with anonymous marking.'],
                            'name' => ['type' => 'string'],
                            'status' => ['type' => 'string', 'enum' => ['not_submitted', 'draft', 'submitted', 'reopened']],
                            'submitted' => helper::date_schema('When the submission was last changed.'),
                            'late' => ['type' => 'boolean'],
                            'graded' => ['type' => 'boolean'],
                            'grade' => ['type' => ['number', 'null']],
                            'needs_grading' => ['type' => 'boolean'],
                        ],
                        'required' => ['user_id', 'name', 'status', 'submitted', 'late', 'graded', 'grade', 'needs_grading'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['assignment', 'submissions', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$assign, $cm, $course, $context] = \local_aiintegration\tools\assignments::require_gradable((int) $arguments['cmid']);
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $instance = $assign->get_instance();
        $blind = $assign->is_blind_marking();
        $fullnames = has_capability('moodle/site:viewfullnames', $context);

        // The assignment itself decides which participants this user may see: groups, suspended enrolments and so on.
        $rows = [];
        foreach ($assign->list_participants(groups_get_activity_group($cm, true), false) as $user) {
            $submission = $assign->get_user_submission($user->id, false);
            $grade = $assign->get_user_grade($user->id, false);
            $status = $submission ? $submission->status : 'new';
            $graded = $grade && $grade->grade !== null && $grade->grade >= 0;
            $needs = $status === 'submitted' && (!$graded || $submission->timemodified > $grade->timemodified);
            if (!empty($arguments['only_needing_grading']) && !$needs) {
                continue;
            }
            $time = $submission && $status !== 'new' ? (int) $submission->timemodified : 0;
            $rows[] = [
                'user_id' => $blind ? null : (int) $user->id,
                'name' => $blind ? 'Participant ' . $assign->get_uniqueid_for_user($user->id) : fullname($user, $fullnames),
                'status' => ['new' => 'not_submitted', 'draft' => 'draft', 'submitted' => 'submitted',
                    'reopened' => 'reopened'][$status] ?? 'not_submitted',
                'submitted' => helper::iso_date($time),
                'late' => $time && $instance->duedate && $time > $instance->duedate,
                'graded' => (bool) $graded,
                'grade' => $graded ? (float) $grade->grade : null,
                'needs_grading' => $needs,
            ];
        }
        $data = [
            'assignment' => [
                'cmid' => (int) $cm->id,
                'name' => helper::plain_string($cm->name, $context),
                'due_date' => helper::iso_date($instance->duedate),
                'max_grade' => $instance->grade > 0 ? (float) $instance->grade : null,
                'anonymous_marking' => $blind,
            ],
            'submissions' => array_slice($rows, $offset, $limit),
        ] + helper::page_info(count($rows), $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
