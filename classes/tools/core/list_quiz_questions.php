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
 * Tool: the questions of a quiz.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_quiz_questions extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_quiz_questions';
    }

    #[\Override]
    public function title(): string {
        return 'List quiz questions';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the questions of a quiz in order, for someone who edits it: position, page, question type, name, '
            . 'the question text as plain text and the marks it is worth, plus the quiz totals. Correct answers are not '
            . 'included. Use it to review a quiz or to see what is already in it before adding questions. Requires '
            . 'permission to edit the quiz, so students cannot use it to see questions in advance.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/quiz:manage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'quiz_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the quiz.'],
            ],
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
                    'properties' => [
                        'cmid' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'total_marks' => ['type' => 'number'],
                        'max_grade' => ['type' => 'number'],
                        'has_attempts' => ['type' => 'boolean', 'description' => 'True when questions can no longer be added.'],
                    ],
                    'required' => ['cmid', 'name', 'total_marks', 'max_grade', 'has_attempts'],
                ],
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'position' => ['type' => 'integer'],
                            'page' => ['type' => 'integer'],
                            'question_id' => ['type' => ['integer', 'null'], 'description' => 'Null for a random question.'],
                            'type' => ['type' => 'string'],
                            'name' => ['type' => 'string'],
                            'text' => ['type' => 'string', 'description' => helper::untrusted('The question.')],
                            'marks' => ['type' => 'number'],
                        ],
                        'required' => ['position', 'page', 'question_id', 'type', 'name', 'text', 'marks'],
                    ],
                ],
            ],
            'required' => ['quiz', 'questions'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$quiz, $cm, $course, $context] = \local_aiintegration\tools\quizzes::resolve(
            (int) $arguments['quiz_cmid'],
            'mod/quiz:manage',
            'edit this quiz'
        );

        $questions = [];
        // The quiz structure resolves each slot to the question version the quiz uses.
        foreach (\mod_quiz\quiz_settings::create($quiz->id)->get_structure()->get_slots() as $slot) {
            $questions[] = [
                'position' => (int) $slot->slot,
                'page' => (int) $slot->page,
                'question_id' => !empty($slot->questionid) ? (int) $slot->questionid : null,
                'type' => (string) ($slot->qtype ?? 'random'),
                'name' => helper::plain_string($slot->name ?? '', $context),
                'text' => helper::plain_text($slot->questiontext ?? '', $slot->questiontextformat ?? FORMAT_HTML, $context),
                'marks' => (float) $slot->maxmark,
            ];
        }
        $data = [
            'quiz' => [
                'cmid' => (int) $cm->id,
                'name' => helper::plain_string($cm->name, $context),
                'total_marks' => (float) $quiz->sumgrades,
                'max_grade' => (float) $quiz->grade,
                'has_attempts' => (bool) quiz_has_attempts($quiz->id),
            ],
            'questions' => $questions,
        ];
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
