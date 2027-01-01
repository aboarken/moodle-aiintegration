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
 * Tool: unlink a competency from a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remove_course_competency extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_remove_course_competency';
    }

    #[\Override]
    public function title(): string {
        return 'Unlink a competency from a course';
    }

    #[\Override]
    public function description(): string {
        return 'Removes the link between a competency and a course. The competency itself stays in its framework, and '
            . 'ratings students already received for it are kept, but it no longer appears in the course. Requires '
            . 'permission to manage the course\'s competencies.';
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
        return ['moodle/competency:coursecompetencymanage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'competency_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the competency, from moodle_list_course_competencies.'],
            ],
            'required' => ['course_id', 'competency_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['competency_id' => ['type' => 'integer'], 'removed' => ['type' => 'boolean']],
            'required' => ['competency_id', 'removed'],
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
        $id = (int) $arguments['competency_id'];
        if (!$DB->record_exists('competency_coursecomp', ['courseid' => $course->id, 'competencyid' => $id])) {
            throw new tool_exception('competency_not_linked', 'Competency ' . $id . ' is not linked to this course.', 'denied');
        }
        $name = helper::plain_string($DB->get_field('competency', 'shortname', ['id' => $id]), $context);
        $preview = ['action' => 'Remove the competency "' . $name . '" from the course "'
            . helper::plain_string($course->fullname, $context) . '".', 'ratings' => 'Ratings already given are kept.'];
        return new plan($preview, function () use ($course, $context, $id) {
            if (!\core_competency\api::remove_competency_from_course($course->id, $id)) {
                throw new tool_exception('competency_not_removed', 'Moodle did not remove the competency.');
            }
            return (new tool_result(['competency_id' => $id, 'removed' => true]))
                ->with_target($context, (int) $course->id, 'competency', $id);
        });
    }
}
