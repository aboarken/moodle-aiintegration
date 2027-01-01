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
 * Tool: add a question to a quiz.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_quiz_question extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_quiz_question';
    }

    #[\Override]
    public function title(): string {
        return 'Add a question to a quiz';
    }

    #[\Override]
    public function description(): string {
        return 'Creates one question and adds it to the end of a quiz. Six kinds are supported: multichoice (give '
            . '"choices", marking which are correct; one correct choice makes a single-answer question, several make a '
            . 'multiple-answer one), truefalse (give "correct_answer"), shortanswer (give "accepted_answers"), '
            . 'numerical (give "correct_number" and optionally "tolerance"), match (give "pairs" to be matched up) '
            . 'and essay '
            . '(marked by the teacher). The question is stored in the quiz\'s own question bank. Questions cannot be '
            . 'added once students have attempted the quiz. Other question types, editing and removing questions are '
            . 'done in Moodle. Requires permission to edit the quiz.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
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
                'type' => ['type' => 'string', 'enum' => ['multichoice', 'truefalse', 'shortanswer', 'numerical', 'match',
                    'essay']],
                'name' => ['type' => 'string', 'maxLength' => 255,
                    'description' => 'Short name for the question bank. Defaults to the start of the question.'],
            ] + content::text_arguments('question', 'The question as the student sees it.') + [
                'points' => ['type' => 'number', 'minimum' => 0.01, 'maximum' => 1000, 'default' => 1,
                    'description' => 'Marks the question is worth.'],
                'choices' => [
                    'type' => 'array', 'minItems' => 2, 'maxItems' => 10,
                    'description' => 'For multichoice: the options.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                            'correct' => ['type' => 'boolean', 'default' => false],
                            'feedback' => ['type' => 'string', 'maxLength' => 1000,
                                'description' => 'Shown when this option is picked.'],
                        ],
                        'required' => ['text'],
                        'additionalProperties' => false,
                    ],
                ],
                'correct_answer' => ['type' => 'boolean', 'description' => 'For truefalse: whether the statement is true.'],
                'accepted_answers' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 10,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'description' => 'For shortanswer: the answers that are marked correct. Case is ignored; * is a wildcard.'],
                'correct_number' => ['type' => 'number', 'description' => 'For numerical: the correct answer.'],
                'tolerance' => ['type' => 'number', 'minimum' => 0, 'default' => 0,
                    'description' => 'For numerical: how far from the correct answer still counts as correct.'],
                'pairs' => [
                    'type' => 'array', 'minItems' => 2, 'maxItems' => 12,
                    'description' => 'For match: the items and the answer each one goes with. At least three different answers.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'item' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                            'answer' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        ],
                        'required' => ['item', 'answer'],
                        'additionalProperties' => false,
                    ],
                ],
                'general_feedback' => ['type' => 'string', 'maxLength' => 5000,
                    'description' => 'Plain text shown to every student after answering.'],
            ],
            'required' => ['quiz_cmid', 'type', 'question'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'question_id' => ['type' => 'integer'],
                'quiz_cmid' => ['type' => 'integer'],
                'position' => ['type' => 'integer', 'description' => 'Number of the question in the quiz.'],
                'questions_in_quiz' => ['type' => 'integer'],
                'total_marks' => ['type' => 'number', 'description' => 'Sum of the marks of all questions in the quiz.'],
            ],
            'required' => ['question_id', 'quiz_cmid', 'position', 'questions_in_quiz', 'total_marks'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');

        [$quiz, $cm, $course, $context] = \local_aiintegration\tools\quizzes::resolve(
            (int) $arguments['quiz_cmid'],
            'mod/quiz:manage',
            'edit this quiz'
        );
        engine::require_capability('moodle/question:add', $context, 'add questions');
        if (quiz_has_attempts($quiz->id)) {
            throw new tool_exception('quiz_has_attempts', 'Students have already attempted this quiz, so questions can no '
                . 'longer be added.');
        }
        $type = $arguments['type'];
        if (!\question_bank::is_qtype_installed($type) || !\question_bank::qtype_enabled($type)) {
            throw new tool_exception('question_type_unavailable', 'This question type is not enabled on this site.');
        }
        $text = content::to_html($arguments['question'], $arguments['question_format']);
        if ($text === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: question must not be empty.');
        }
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $name = content::name(trim((string) ($arguments['name'] ?? '')) !== '' ? $arguments['name']
            : \core_text::substr($plain, 0, 80));
        $html = fn(string $value): array => ['text' => content::to_html($value, 'plain'), 'format' => FORMAT_HTML];

        // The values Moodle's question editing form would submit for this question.
        $form = [
            'name' => $name,
            'questiontext' => ['text' => $text, 'format' => FORMAT_HTML],
            'defaultmark' => (float) $arguments['points'],
            'generalfeedback' => $html($arguments['general_feedback'] ?? ''),
            'status' => 'ready',
            'idnumber' => '',
            'penalty' => 0.3333333,
        ];
        $summary = [];
        if ($type === 'multichoice') {
            $choices = $arguments['choices'] ?? [];
            $correct = count(array_filter($choices, fn($choice) => !empty($choice['correct'])));
            if (!$choices || $correct === 0) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a multichoice question needs "choices" with '
                    . 'at least one marked correct.');
            }
            $form += ['single' => (int) ($correct === 1), 'shuffleanswers' => 1, 'answernumbering' => 'abc',
                'showstandardinstruction' => 0, 'shownumcorrect' => 1, 'correctfeedback' => $html(''),
                'partiallycorrectfeedback' => $html(''), 'incorrectfeedback' => $html(''), 'noanswers' => count($choices)];
            foreach ($choices as $choice) {
                $form['answer'][] = $html($choice['text']);
                // Correct choices share the full mark; in a multiple-answer question a wrong choice costs as much.
                $form['fraction'][] = !empty($choice['correct']) ? (string) round(1 / $correct, 7)
                    : ($correct > 1 ? (string) -round(1 / $correct, 7) : '0.0');
                $form['feedback'][] = $html($choice['feedback'] ?? '');
                $summary[] = ($choice['correct'] ?? false ? '[correct] ' : '') . $choice['text'];
            }
        } else if ($type === 'truefalse') {
            if (!isset($arguments['correct_answer'])) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a truefalse question needs "correct_answer".');
            }
            $form += ['correctanswer' => (int) $arguments['correct_answer'], 'feedbacktrue' => $html(''),
                'feedbackfalse' => $html('')];
            $form['penalty'] = 1;
            $summary[] = 'Correct answer: ' . ($arguments['correct_answer'] ? 'true' : 'false');
        } else if ($type === 'shortanswer') {
            $answers = $arguments['accepted_answers'] ?? [];
            if (!$answers) {
                throw new tool_exception(
                    'invalid_arguments',
                    'Invalid arguments: a shortanswer question needs "accepted_answers".'
                );
            }
            $form['usecase'] = 0;
            foreach ($answers as $answer) {
                $form['answer'][] = trim(clean_param($answer, PARAM_TEXT));
                $form['fraction'][] = '1.0';
                $form['feedback'][] = $html('');
            }
            $summary = array_map(fn($answer) => 'Accepted: ' . $answer, $answers);
        } else if ($type === 'match') {
            $pairs = $arguments['pairs'] ?? [];
            $answers = array_unique(array_map(fn($pair) => trim(clean_param($pair['answer'], PARAM_TEXT)), $pairs));
            // The matching question type itself insists on two items and three different answers.
            if (count($pairs) < 2 || count($answers) < 3 || in_array('', $answers, true)) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a match question needs "pairs" with at least '
                    . 'two items and three different answers.');
            }
            $form += ['shuffleanswers' => 1, 'shownumcorrect' => 1, 'correctfeedback' => $html(''),
                'partiallycorrectfeedback' => $html(''), 'incorrectfeedback' => $html(''), 'noanswers' => count($pairs)];
            foreach ($pairs as $pair) {
                $form['subquestions'][] = $html($pair['item']);
                $form['subanswers'][] = trim(clean_param($pair['answer'], PARAM_TEXT));
                $summary[] = $pair['item'] . ' -> ' . $pair['answer'];
            }
        } else if ($type === 'numerical') {
            if (!isset($arguments['correct_number'])) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a numerical question needs "correct_number".');
            }
            // One correct answer with a tolerance, and no units.
            $form += ['noanswers' => 1, 'answer' => [(string) (float) $arguments['correct_number']], 'fraction' => ['1.0'],
                'tolerance' => [(float) $arguments['tolerance']], 'feedback' => [$html('')], 'unitrole' => '3',
                'unitpenalty' => 0.1, 'unitgradingtypes' => '1', 'unitsleft' => '0', 'nounits' => 1, 'multiplier' => ['1.0']];
            $summary[] = 'Correct answer: ' . (float) $arguments['correct_number']
                . ($arguments['tolerance'] > 0 ? ' (within ' . (float) $arguments['tolerance'] . ')' : '');
        } else {
            $form += ['responseformat' => 'editor', 'responserequired' => 1, 'responsefieldlines' => 15, 'attachments' => 0,
                'attachmentsrequired' => 0, 'maxbytes' => 0, 'filetypeslist' => '', 'graderinfo' => $html(''),
                'responsetemplate' => $html(''), 'minwordlimit' => null, 'maxwordlimit' => null];
            $summary[] = 'Marked by the teacher.';
        }

        $preview = [
            'action' => 'Add a ' . $type . ' question worth ' . (float) $arguments['points'] . ' marks to the quiz "'
                . helper::plain_string($cm->name, $context) . '".',
            'question' => \core_text::substr($plain, 0, 300),
            'answers' => $summary,
        ];
        return new plan($preview, function () use ($quiz, $cm, $course, $context, $type, $form) {
            global $DB, $USER;

            $category = \local_aiintegration\compat::quiz_question_category($context);
            $question = (object) [
                'category' => $category->id,
                'qtype' => $type,
                'createdby' => $USER->id,
                'formoptions' => (object) ['canedit' => true, 'canmove' => true, 'cansaveasnew' => true],
            ];
            $form['category'] = $category->id . ',' . $category->contextid;
            // The question type class saves the question, as it does for Moodle's own editing form.
            $saved = \question_bank::get_qtype($type)->save_question($question, (object) $form);
            quiz_add_quiz_question($saved->id, $quiz);
            \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

            $slots = $DB->get_records('quiz_slots', ['quizid' => $quiz->id], 'slot');
            if (!$slots) {
                throw new tool_exception('question_not_added', 'Moodle did not add the question to the quiz.');
            }
            return (new tool_result([
                'question_id' => (int) $saved->id,
                'quiz_cmid' => (int) $cm->id,
                'position' => (int) end($slots)->slot,
                'questions_in_quiz' => count($slots),
                'total_marks' => (float) $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->id]),
            ]))->with_target($context, (int) $course->id, 'question', (int) $saved->id);
        });
    }
}
