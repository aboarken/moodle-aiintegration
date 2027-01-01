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
 * Tool: add a page to a lesson.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_lesson_page extends write_tool {
    /** @var int[] Lesson page type numbers, by the name used in this tool. */
    private const TYPES = ['content' => 20, 'multichoice' => 3, 'truefalse' => 2, 'shortanswer' => 1, 'essay' => 10];

    #[\Override]
    public function name(): string {
        return 'moodle_add_lesson_page';
    }

    #[\Override]
    public function title(): string {
        return 'Add a page to a lesson';
    }

    #[\Override]
    public function description(): string {
        return 'Adds one page to the end of a Lesson activity. A "content" page shows text and a button to continue. The '
            . 'other types show the text as a question: multichoice (give "choices", marking which are correct), '
            . 'truefalse (give "correct_answer"), shortanswer (give "accepted_answers") and essay (marked by the '
            . 'teacher). A correct answer takes the student to the next page and earns the points; a wrong answer '
            . 'keeps them on the page. Add the pages in reading order, one per call. Branching to other pages, '
            . 'clusters, and editing or removing pages are done in Moodle. Requires permission to edit the lesson.';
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
        return ['mod/lesson:edit'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'lesson_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the lesson.'],
                'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES)],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title of the page.'],
            ] + content::text_arguments('content', 'The text of the page, or the question.') + [
                'choices' => [
                    'type' => 'array', 'minItems' => 2, 'maxItems' => 8,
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
                'accepted_answers' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 8,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'description' => 'For shortanswer: the answers that count as correct.'],
                'points' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100, 'default' => 1,
                    'description' => 'Points for a correct answer. Ignored for content pages.'],
            ],
            'required' => ['lesson_cmid', 'type', 'title', 'content'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer'],
                'lesson_cmid' => ['type' => 'integer'],
                'position' => ['type' => 'integer', 'description' => 'Position of the page in the lesson.'],
            ],
            'required' => ['page_id', 'lesson_cmid', 'position'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');

        [$record, $cm, $course, $context] = \local_aiintegration\tools\activities::resolve(
            (int) $arguments['lesson_cmid'],
            'lesson',
            'a lesson',
            'mod/lesson:edit',
            'edit this lesson'
        );
        $type = $arguments['type'];
        $title = content::name($arguments['title'], 'title');
        $html = content::to_html($arguments['content'], $arguments['content_format']);
        if ($html === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: content must not be empty.');
        }
        $points = (int) $arguments['points'];
        $answer = fn(string $text) => ['text' => content::to_html($text, 'plain'), 'format' => FORMAT_HTML];
        $plain = fn(string $text) => ['text' => trim(clean_param($text, PARAM_TEXT)), 'format' => FORMAT_MOODLE];

        // The values Moodle's own "add a page" form submits for this kind of page.
        $properties = ['qtype' => self::TYPES[$type], 'title' => $title,
            'contents_editor' => ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => 0]];
        $summary = [];
        if ($type === 'content') {
            $properties += ['layout' => 1, 'display' => 1];
            $properties['answer_editor'][0] = $plain(get_string('continue'));
            $properties['jumpto'][0] = LESSON_NEXTPAGE;
            $summary[] = 'A "' . get_string('continue') . '" button leads to the next page.';
        } else if ($type === 'multichoice') {
            $choices = $arguments['choices'] ?? [];
            $correct = count(array_filter($choices, fn($choice) => !empty($choice['correct'])));
            if ($correct === 0) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a multichoice page needs "choices" with at '
                    . 'least one marked correct.');
            }
            $properties['qoption'] = (int) ($correct > 1);
            foreach ($choices as $i => $choice) {
                $right = !empty($choice['correct']);
                $properties['answer_editor'][$i] = $answer($choice['text']);
                $properties['response_editor'][$i] = $answer($choice['feedback'] ?? '');
                $properties['jumpto'][$i] = $right ? LESSON_NEXTPAGE : LESSON_THISPAGE;
                $properties['score'][$i] = $right ? $points : 0;
                $summary[] = ($right ? '[correct] ' : '') . $choice['text'];
            }
        } else if ($type === 'truefalse') {
            if (!isset($arguments['correct_answer'])) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a truefalse page needs "correct_answer".');
            }
            $labels = $arguments['correct_answer'] ? [get_string('true', 'lesson'), get_string('false', 'lesson')]
                : [get_string('false', 'lesson'), get_string('true', 'lesson')];
            // Moodle's form puts the correct answer first and shuffles them when the page is shown.
            foreach ($labels as $i => $label) {
                $properties['answer_editor'][$i] = $answer($label);
                $properties['response_editor'][$i] = $answer('');
                $properties['jumpto'][$i] = $i === 0 ? LESSON_NEXTPAGE : LESSON_THISPAGE;
                $properties['score'][$i] = $i === 0 ? $points : 0;
            }
            $summary[] = 'Correct answer: ' . ($arguments['correct_answer'] ? 'true' : 'false');
        } else if ($type === 'shortanswer') {
            $accepted = $arguments['accepted_answers'] ?? [];
            if (!$accepted) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a shortanswer page needs "accepted_answers".');
            }
            $properties['qoption'] = 0;
            foreach ($accepted as $i => $text) {
                $properties['answer_editor'][$i] = trim(clean_param($text, PARAM_TEXT));
                $properties['response_editor'][$i] = $answer('');
                $properties['jumpto'][$i] = LESSON_NEXTPAGE;
                $properties['score'][$i] = $points;
                $summary[] = 'Accepted: ' . $text;
            }
        } else {
            $properties['jumpto'][0] = LESSON_NEXTPAGE;
            $properties['score'][0] = $points;
            $summary[] = 'Marked by the teacher.';
        }

        $preview = [
            'action' => 'Add the ' . ($type === 'content' ? 'content' : $type . ' question') . ' page "' . $title
                . '" to the end of the lesson "' . helper::plain_string($cm->name, $context) . '".',
            'content' => \local_aiintegration\tools\activities::excerpt($html),
            'answers' => $summary,
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($record, $cmid, $course, $context, $properties) {
            global $CFG;

            $lesson = new \lesson($record, get_coursemodule_from_id('lesson', $cmid, 0, false, MUST_EXIST), $course);
            // New pages go after the page that is currently last.
            $after = 0;
            $count = 0;
            foreach ($lesson->load_all_pages() as $page) {
                $count++;
                if (!$page->nextpageid) {
                    $after = (int) $page->id;
                }
            }
            $properties += ['lessonid' => $lesson->id, 'pageid' => $after, 'timecreated' => time()];
            // The function Moodle's page editing form calls.
            $page = \lesson_page::create((object) $properties, $lesson, $context, $CFG->maxbytes);
            return (new tool_result([
                'page_id' => (int) $page->id,
                'lesson_cmid' => $cmid,
                'position' => $count + 1,
            ]))->with_target($context, (int) $course->id, 'lesson_page', (int) $page->id);
        });
    }
}
