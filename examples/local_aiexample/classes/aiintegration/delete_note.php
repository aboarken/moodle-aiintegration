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
 * Example sensitive tool: deletes a note. The platform always asks the user to confirm it.
 *
 * @package    local_aiexample
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_note extends \local_aiintegration\adapter\write_tool {
    #[\Override]
    public function name(): string {
        return 'local_aiexample_delete_note';
    }

    #[\Override]
    public function title(): string {
        return 'Delete course note';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes one course note, identified by its id (from local_aiexample_list_notes). This cannot be undone. '
            . 'Requires permission to manage notes in the course the note belongs to.';
    }

    #[\Override]
    public function toolset(): string {
        return 'local_aiexample';
    }

    #[\Override]
    public function operation_class(): string {
        // Irreversible, so sensitive: the first call returns a preview, the second one (with the confirmation) deletes.
        return self::OP_SENSITIVE;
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
                'note_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the note to delete.'],
            ],
            'required' => ['note_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['deleted_note_id' => ['type' => 'integer']],
            'required' => ['deleted_note_id']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        $noteid = (int) $arguments['note_id'];
        // Same answer whether the note does not exist or sits in a course the user cannot enter.
        $denied = api::denied('note_not_accessible', 'Note ' . $noteid . ' does not exist or you do not have access to it.');
        $note = $DB->get_record('local_aiexample_note', ['id' => $noteid]);
        if (!$note) {
            throw $denied;
        }
        try {
            [$course, $context] = api::require_course((int) $note->courseid);
        } catch (\Exception $e) {
            throw $denied;
        }
        api::require_capability('local/aiexample:managenotes', $context, 'delete notes');

        return api::plan(
            'Delete the note "' . \core_text::substr($note->content, 0, 100) . '" from the course "'
                . format_string($course->fullname, true, ['context' => $context]) . '".',
            ['note_id' => $noteid, 'can_be_undone' => 'No.'],
            function () use ($noteid, $course, $context) {
                global $DB;

                $DB->delete_records('local_aiexample_note', ['id' => $noteid]);
                return api::result(['deleted_note_id' => $noteid], $context, (int) $course->id, 'local_aiexample_note', $noteid);
            }
        );
    }
}
