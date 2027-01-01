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
use local_aiintegration\tools\helper;

/**
 * Tool: rate a user on a competency in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_course_competency extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_rate_course_competency';
    }

    #[\Override]
    public function title(): string {
        return 'Rate a student on a course competency';
    }

    #[\Override]
    public function description(): string {
        return 'Rates one participant on a competency linked to a course, in the current user\'s name, with an optional '
            . 'note kept as evidence. The rating is a value of the scale the competency uses; give its name exactly as '
            . 'the scale has it, for example "Competent" or "Not yet competent". The rating shows on the student\'s '
            . 'competency pages and in their learning plans. Requires permission to rate competencies in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'competencies';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/competency:competencygrade'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'competency_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the competency.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the participant.'],
                'rating' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Name of the scale value.'],
                'note' => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Optional plain-text note.'],
            ],
            'required' => ['course_id', 'competency_id', 'user_id', 'rating'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'competency_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'rating' => ['type' => 'string'],
                'proficient' => ['type' => ['boolean', 'null']],
            ],
            'required' => ['competency_id', 'user_id', 'rating', 'proficient'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!\core_competency\api::is_enabled()) {
            throw new tool_exception('competencies_disabled', 'Competencies are not enabled on this site.');
        }
        engine::require_capability('moodle/competency:competencygrade', $context, 'rate competencies in this course');
        $id = (int) $arguments['competency_id'];
        if (!$DB->record_exists('competency_coursecomp', ['courseid' => $course->id, 'competencyid' => $id])) {
            throw new tool_exception('competency_not_linked', 'Competency ' . $id . ' is not linked to this course.', 'denied');
        }
        $user = engine::require_participant((int) $arguments['user_id'], $course, $context);
        $competency = new \core_competency\competency($id);
        $values = array_map('trim', $competency->get_scale()->load_items());
        $position = array_search(\core_text::strtolower(trim($arguments['rating'])), array_map(
            '\core_text::strtolower',
            $values
        ), true);
        if ($position === false) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: rating must be one of: ' . implode(', ', $values)
                . '.');
        }
        $grade = $position + 1;
        $note = trim(clean_param($arguments['note'] ?? '', PARAM_TEXT));
        $preview = [
            'action' => 'Rate ' . fullname($user, has_capability('moodle/site:viewfullnames', $context)) . ' as "'
                . $values[$position] . '" on the competency "' . helper::plain_string($competency->get('shortname'), $context)
                . '" in the course "' . helper::plain_string($course->fullname, $context) . '".',
            'note' => 'The student can see the rating.',
        ];
        return new plan($preview, function () use ($course, $context, $user, $id, $grade, $note, $values, $position) {
            // Moodle's competency API does its own permission checks as well, and records the evidence.
            \core_competency\api::grade_competency_in_course($course->id, $user->id, $id, $grade, $note !== '' ? $note : null);
            $rating = \core_competency\api::get_user_competency_in_course($course->id, $user->id, $id);
            if ((int) $rating->get('grade') !== $grade) {
                throw new tool_exception('rating_not_saved', 'Moodle did not save the rating.');
            }
            $proficiency = $rating->get('proficiency');
            return (new tool_result(['competency_id' => $id, 'user_id' => (int) $user->id, 'rating' => $values[$position],
                'proficient' => $proficiency === null ? null : (bool) $proficiency]))
                ->with_target($context, (int) $course->id, 'user', (int) $user->id);
        });
    }
}
