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

namespace local_aiexample\aiintegration;

use local_aiintegration\adapter\api;
use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;

/**
 * Example write tool: adds a note to a course.
 *
 * @package    local_aiexample
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_note extends \local_aiintegration\adapter\write_tool {
    #[\Override]
    public function name(): string {
        return 'local_aiexample_add_note';
    }

    #[\Override]
    public function title(): string {
        return 'Add course note';
    }

    #[\Override]
    public function description(): string {
        return 'Attaches a short plain-text note to a course, in the current user\'s name, using the course notes '
            . 'plugin. Requires permission to manage notes in the course. Returns the id of the new note.';
    }

    #[\Override]
    public function toolset(): string {
        return 'local_aiexample';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['local/aiexample:managenotes'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'The note, plain text.'],
            ],
            'required' => ['course_id', 'text'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['note_id' => ['type' => 'integer']], 'required' => ['note_id']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        // The plan does every check and validation but changes nothing. The platform runs it for the preview and
        // again right before the change, so the checks cannot be skipped.
        [$course, $context] = api::require_course((int) $arguments['course_id']);
        api::require_capability('local/aiexample:managenotes', $context, 'add notes');
        $text = trim(clean_param($arguments['text'], PARAM_TEXT));
        if ($text === '') {
            throw api::error('invalid_arguments', 'Invalid arguments: text must not be empty.');
        }

        return api::plan(
            'Add a note to the course "' . format_string($course->fullname, true, ['context' => $context]) . '".',
            ['course_id' => (int) $course->id, 'text' => $text],
            function () use ($course, $context, $text) {
                global $DB, $USER;

                $id = $DB->insert_record('local_aiexample_note', (object) [
                    'courseid' => $course->id,
                    'userid' => $USER->id,
                    'content' => $text,
                    'timecreated' => time(),
                ]);
                return api::result(['note_id' => (int) $id], $context, (int) $course->id, 'local_aiexample_note', (int) $id);
            }
        );
    }
}
