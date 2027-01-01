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
use local_aiintegration\tools\helper;

/**
 * Tool: remove a question from a quiz.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remove_quiz_question extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_remove_quiz_question';
    }

    #[\Override]
    public function title(): string {
        return 'Remove a question from a quiz';
    }

    #[\Override]
    public function description(): string {
        return 'Removes the question at one position from a quiz. The question itself stays in the question bank and can '
            . 'be added again in Moodle; the quiz total is recalculated. Positions are listed by '
            . 'moodle_list_quiz_questions and shift down after a removal. Questions cannot be removed once students '
            . 'have attempted the quiz. Requires permission to edit the quiz.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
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
                'position' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Position of the question in the quiz.'],
            ],
            'required' => ['quiz_cmid', 'position'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'quiz_cmid' => ['type' => 'integer'],
                'questions_in_quiz' => ['type' => 'integer'],
                'total_marks' => ['type' => 'number'],
            ],
            'required' => ['quiz_cmid', 'questions_in_quiz', 'total_marks'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$quiz, $cm, $course, $context] = \local_aiintegration\tools\quizzes::resolve(
            (int) $arguments['quiz_cmid'],
            'mod/quiz:manage',
            'edit this quiz'
        );
        if (quiz_has_attempts($quiz->id)) {
            throw new tool_exception('quiz_has_attempts', 'Students have already attempted this quiz, so questions can no '
                . 'longer be removed.');
        }
        $position = (int) $arguments['position'];
        $structure = \mod_quiz\quiz_settings::create($quiz->id)->get_structure();
        $slot = null;
        foreach ($structure->get_slots() as $candidate) {
            if ((int) $candidate->slot === $position) {
                $slot = $candidate;
            }
        }
        if (!$slot) {
            throw new tool_exception('question_not_found', 'This quiz has no question at position ' . $position . '.');
        }
        if ($structure->is_only_slot_in_section($position) && $structure->get_section_count() > 1) {
            throw new tool_exception('last_in_section', 'This is the only question of its section of the quiz. Remove the '
                . 'section in Moodle first.');
        }
        $preview = [
            'action' => 'Remove question ' . $position . ' ("' . helper::plain_string($slot->name ?? '', $context)
                . '") from the quiz "' . helper::plain_string($cm->name, $context) . '".',
            'can_be_undone' => 'The question stays in the question bank and can be added again in Moodle.',
        ];
        $cmid = (int) $cm->id;
        $quizid = (int) $quiz->id;
        return new plan($preview, function () use ($quizid, $position, $cmid, $course, $context) {
            global $DB;
            $settings = \mod_quiz\quiz_settings::create($quizid);
            // The method Moodle's own quiz editing page calls.
            $settings->get_structure()->remove_slot($position);
            \mod_quiz\quiz_settings::create($quizid)->get_grade_calculator()->recompute_quiz_sumgrades();
            return (new tool_result([
                'quiz_cmid' => $cmid,
                'questions_in_quiz' => $DB->count_records('quiz_slots', ['quizid' => $quizid]),
                'total_marks' => (float) $DB->get_field('quiz', 'sumgrades', ['id' => $quizid]),
            ]))->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
