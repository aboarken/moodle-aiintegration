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
 * Tool: calculate the grades of a workshop in its evaluation phase.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculate_workshop_grades extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_calculate_workshop_grades';
    }

    #[\Override]
    public function title(): string {
        return 'Calculate workshop grades';
    }

    #[\Override]
    public function description(): string {
        return 'Calculates the grades of a Workshop activity that is in its evaluation phase: each submission\'s grade '
            . 'from the assessments it received, and each reviewer\'s grade for how well they assessed, as the '
            . '"Re-calculate grades" button does. Grades a teacher has overridden are kept. Students do not see the '
            . 'grades, and the gradebook is not touched, until the workshop is closed with '
            . 'moodle_switch_workshop_phase. Requires permission to override grades in the workshop.';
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
        return ['mod/workshop:overridegrades'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the workshop.'],
            ],
            'required' => ['workshop_cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer'],
                'submissions_graded' => ['type' => 'integer'],
                'reviewers_graded' => ['type' => 'integer'],
            ],
            'required' => ['workshop_cmid', 'submissions_graded', 'reviewers_graded'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$workshop, $cm, $course, $context] = \local_aiintegration\tools\workshops::resolve(
            (int) $arguments['workshop_cmid'],
            'mod/workshop:overridegrades',
            'calculate the grades of this workshop'
        );
        if ($workshop->phase != \workshop::PHASE_EVALUATION) {
            throw new tool_exception('workshop_phase', 'Grades are calculated in the evaluation phase. Switch the workshop to it '
                . 'first.');
        }
        if ($workshop->evaluation !== 'best') {
            throw new tool_exception('workshop_not_supported', 'This workshop uses a grading evaluation method other than '
                . '"Comparison with the best assessment". Calculate its grades in Moodle.');
        }
        $preview = [
            'action' => 'Calculate the grades of the workshop "' . helper::plain_string($cm->name, $context) . '" from the '
                . 'assessments made.',
            'note' => 'Overridden grades are kept. Nothing reaches the gradebook until the workshop is closed.',
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($workshop, $cmid, $course, $context) {
            global $DB;
            // The three steps Moodle's own "Re-calculate grades" button performs, with the setting last used.
            $comparison = $DB->get_field('workshopeval_best_settings', 'comparison', ['workshopid' => $workshop->id]);
            $workshop->aggregate_submission_grades();
            $workshop->grading_evaluation_instance()->update_grading_grades((object) ['comparison' => $comparison ?: 5]);
            $workshop->aggregate_grading_grades();
            return (new tool_result([
                'workshop_cmid' => $cmid,
                'submissions_graded' => $DB->count_records_select(
                    'workshop_submissions',
                    'workshopid = ? AND example = 0 AND grade IS NOT NULL',
                    [$workshop->id]
                ),
                'reviewers_graded' => $DB->count_records_select(
                    'workshop_aggregations',
                    'workshopid = ? AND gradinggrade IS NOT NULL',
                    [$workshop->id]
                ),
            ]))->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
