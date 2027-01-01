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
 * Tool: one user's assignment submission.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_assignment_submission extends tool {
    /** @var int Longest submitted text returned. */
    private const MAX_TEXT = 20000;

    #[\Override]
    public function name(): string {
        return 'moodle_get_assignment_submission';
    }

    #[\Override]
    public function title(): string {
        return 'Get an assignment submission';
    }

    #[\Override]
    public function description(): string {
        return 'Returns what one user submitted for an assignment: the text they typed (as plain text), the names and '
            . 'sizes of the files they uploaded (not their contents), the state and time of the submission, and the '
            . 'current grade and written feedback if any. Use it to read a student\'s work before grading. Not '
            . 'available for assignments with anonymous marking. Requires permission to grade the assignment and '
            . 'access to the user\'s group.';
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
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user whose submission to read.'],
            ],
            'required' => ['cmid', 'user_id'],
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
                'status' => ['type' => 'string', 'enum' => ['not_submitted', 'draft', 'submitted', 'reopened']],
                'submitted' => helper::date_schema('When the submission was last changed.'),
                'text' => ['type' => 'string', 'description' => helper::untrusted('The text the student typed.')],
                'text_truncated' => ['type' => 'boolean'],
                'files' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['name' => ['type' => 'string'], 'size' => ['type' => 'integer'],
                            'type' => ['type' => 'string']],
                        'required' => ['name', 'size', 'type'],
                    ],
                ],
                'grade' => ['type' => ['number', 'null']],
                'feedback' => ['type' => 'string', 'description' => helper::untrusted('Written feedback from the grader.')],
            ],
            'required' => ['user', 'status', 'submitted', 'text', 'text_truncated', 'files', 'grade', 'feedback'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$assign, $cm, $course, $context] = \local_aiintegration\tools\assignments::require_gradable((int) $arguments['cmid']);
        $user = \local_aiintegration\tools\assignments::require_student($assign, (int) $arguments['user_id'], $course);

        $submission = $assign->get_user_submission($user->id, false);
        $status = $submission ? $submission->status : 'new';
        $text = '';
        $truncated = false;
        $files = [];
        if ($submission) {
            $online = $DB->get_record('assignsubmission_onlinetext', ['submission' => $submission->id]);
            if ($online) {
                $html = format_text((string) $online->onlinetext, $online->onlineformat, ['context' => $context, 'para' => false]);
                $html = preg_replace('#<br\s*/?>|</(p|div|li|h[1-6])>#i', "\n", $html);
                $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (\core_text::strlen($text) > self::MAX_TEXT) {
                    $text = \core_text::substr($text, 0, self::MAX_TEXT);
                    $truncated = true;
                }
            }
            $stored = get_file_storage()->get_area_files(
                $context->id,
                'assignsubmission_file',
                'submission_files',
                $submission->id,
                'filepath, filename',
                false
            );
            foreach ($stored as $file) {
                $files[] = ['name' => ltrim($file->get_filepath() . $file->get_filename(), '/'),
                    'size' => (int) $file->get_filesize(), 'type' => (string) $file->get_mimetype()];
            }
        }
        $grade = $assign->get_user_grade($user->id, false);
        $graded = $grade && $grade->grade !== null && $grade->grade >= 0;
        $comment = $grade ? $DB->get_record('assignfeedback_comments', ['grade' => $grade->id]) : false;
        $data = [
            'user' => ['id' => (int) $user->id, 'full_name' => fullname($user, has_capability(
                'moodle/site:viewfullnames',
                $context
            ))],
            'status' => ['new' => 'not_submitted', 'draft' => 'draft', 'submitted' => 'submitted',
                'reopened' => 'reopened'][$status] ?? 'not_submitted',
            'submitted' => helper::iso_date($submission && $status !== 'new' ? $submission->timemodified : 0),
            'text' => $text,
            'text_truncated' => $truncated,
            'files' => $files,
            'grade' => $graded ? (float) $grade->grade : null,
            'feedback' => $comment ? helper::plain_text($comment->commenttext, $comment->commentformat, $context) : '',
        ];
        return (new tool_result($data))->with_target($context, (int) $course->id, 'user', (int) $user->id);
    }
}
