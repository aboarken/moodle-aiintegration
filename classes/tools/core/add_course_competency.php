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
 * Tool: link a competency to a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_course_competency extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_course_competency';
    }

    #[\Override]
    public function title(): string {
        return 'Link a competency to a course';
    }

    #[\Override]
    public function description(): string {
        return 'Links an existing competency from one of the site\'s competency frameworks to a course, so that students '
            . 'can be rated against it there. Find competencies by searching their names with search, or give the '
            . 'competency id directly. Requires competencies to be enabled and permission to manage the course\'s '
            . 'competencies.';
    }

    #[\Override]
    public function toolset(): string {
        return 'competencies';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/competency:coursecompetencymanage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'competency_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the competency.'],
                'search' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100,
                    'description' => 'Instead of competency_id: part of the short name or id number. It must match exactly one.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'competency_id' => ['type' => 'integer'],
                'short_name' => ['type' => 'string'],
                'course_competencies' => ['type' => 'integer', 'description' => 'Number of competencies linked to the course now.'],
            ],
            'required' => ['competency_id', 'short_name', 'course_competencies'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!\core_competency\api::is_enabled()) {
            throw new tool_exception('competencies_disabled', 'Competencies are not enabled on this site.');
        }
        engine::require_capability('moodle/competency:coursecompetencymanage', $context, 'manage the competencies of this course');
        if (isset($arguments['competency_id']) === isset($arguments['search'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give exactly one of competency_id and search.');
        }
        if (isset($arguments['search'])) {
            $like = '%' . $DB->sql_like_escape(trim($arguments['search'])) . '%';
            $matches = $DB->get_records_select('competency', $DB->sql_like('shortname', ':a', false) . ' OR '
                . $DB->sql_like('idnumber', ':b', false), ['a' => $like, 'b' => $like], 'shortname', 'id, shortname', 0, 6);
        } else {
            $matches = $DB->get_records('competency', ['id' => (int) $arguments['competency_id']], '', 'id, shortname');
        }
        // Only competencies of frameworks this user may read count as existing.
        $matches = array_filter($matches, fn($match) => (new \core_competency\competency($match->id))->get_framework()->can_read());
        if (count($matches) !== 1) {
            throw new tool_exception($matches ? 'ambiguous_competency' : 'competency_not_found', $matches
                ? 'Several competencies match: ' . implode(', ', array_map(
                    fn($m) => $m->shortname . ' (id ' . $m->id . ')',
                    $matches
                ))
                    . '. Give competency_id.'
                : 'No competency matches, or you do not have access to it.', $matches ? 'error' : 'denied');
        }
        $competency = reset($matches);
        if ($DB->record_exists('competency_coursecomp', ['courseid' => $course->id, 'competencyid' => $competency->id])) {
            throw new tool_exception('already_linked', 'This competency is already linked to the course.');
        }
        $name = helper::plain_string($competency->shortname, $context);
        $preview = ['action' => 'Link the competency "' . $name . '" to the course "'
            . helper::plain_string($course->fullname, $context) . '".'];
        $id = (int) $competency->id;
        return new plan($preview, function () use ($course, $context, $id, $name) {
            global $DB;
            // Moodle's competency API does its own permission checks as well.
            if (!\core_competency\api::add_competency_to_course($course->id, $id)) {
                throw new tool_exception('competency_not_linked', 'Moodle did not link the competency.');
            }
            return (new tool_result(['competency_id' => $id, 'short_name' => $name,
                'course_competencies' => $DB->count_records('competency_coursecomp', ['courseid' => $course->id])]))
                ->with_target($context, (int) $course->id, 'competency', $id);
        });
    }
}
