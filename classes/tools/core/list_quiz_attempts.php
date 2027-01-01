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
 * Tool: how the participants did in a quiz.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_quiz_attempts extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_quiz_attempts';
    }

    #[\Override]
    public function title(): string {
        return 'List quiz results';
    }

    #[\Override]
    public function description(): string {
        return 'Lists, for each participant who may attempt a quiz, how many attempts they made, the state and time of '
            . 'their latest attempt and their quiz grade. Use it to see who has or has not taken a quiz and how they '
            . 'did. It does not return the answers given. Requires permission to view the quiz reports; in separate '
            . 'groups only members of accessible groups are listed. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'assessment';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/quiz:viewreports'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'quiz_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the quiz.'],
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only list members of this group.'],
            ] + helper::paging_arguments('participants'),
            'required' => ['quiz_cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'quiz' => [
                    'type' => 'object',
                    'properties' => ['cmid' => ['type' => 'integer'], 'name' => ['type' => 'string'],
                        'max_grade' => ['type' => 'number']],
                    'required' => ['cmid', 'name', 'max_grade'],
                ],
                'participants' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'attempts' => ['type' => 'integer'],
                            'latest_state' => ['type' => ['string', 'null'],
                                'description' => 'inprogress, overdue, finished or abandoned. Null when never attempted.'],
                            'latest_finished' => helper::date_schema('When the latest attempt was submitted.'),
                            'grade' => ['type' => ['number', 'null'], 'description' => 'Quiz grade, null when there is none yet.'],
                        ],
                        'required' => ['user_id', 'full_name', 'attempts', 'latest_state', 'latest_finished', 'grade'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['quiz', 'participants', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$quiz, $cm, $course, $context] = \local_aiintegration\tools\quizzes::resolve(
            (int) $arguments['quiz_cmid'],
            'mod/quiz:viewreports',
            'view the results of this quiz'
        );
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $coursecontext = \context_course::instance($course->id);
        $groups = engine::resolve_group_filter($course, $coursecontext, (int) ($arguments['group_id'] ?? 0));

        $participants = [];
        $total = 0;
        if ($groups !== []) {
            // The people who may attempt the quiz, as in the quiz reports.
            $total = count_enrolled_users($context, 'mod/quiz:attempt', $groups ?? 0, true);
            $users = get_enrolled_users(
                $context,
                'mod/quiz:attempt',
                $groups ?? 0,
                'u.*',
                'u.lastname, u.firstname, u.id',
                $offset,
                $limit,
                true
            );
            $fullnames = has_capability('moodle/site:viewfullnames', $context);
            foreach ($users as $user) {
                $attempts = $DB->get_records(
                    'quiz_attempts',
                    ['quiz' => $quiz->id, 'userid' => $user->id, 'preview' => 0],
                    'attempt DESC',
                    'id, attempt, state, timefinish'
                );
                $latest = reset($attempts) ?: null;
                $grade = $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]);
                $participants[] = [
                    'user_id' => (int) $user->id,
                    'full_name' => fullname($user, $fullnames),
                    'attempts' => count($attempts),
                    'latest_state' => $latest ? (string) $latest->state : null,
                    'latest_finished' => helper::iso_date($latest->timefinish ?? 0),
                    'grade' => $grade === false ? null : (float) $grade,
                ];
            }
        }
        $data = [
            'quiz' => ['cmid' => (int) $cm->id, 'name' => helper::plain_string($cm->name, $context),
                'max_grade' => (float) $quiz->grade],
            'participants' => $participants,
        ] + helper::page_info($total, $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
