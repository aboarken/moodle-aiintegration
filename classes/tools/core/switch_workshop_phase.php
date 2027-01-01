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
use local_aiintegration\tools\activities;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: move a workshop to another phase.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class switch_workshop_phase extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_switch_workshop_phase';
    }

    #[\Override]
    public function title(): string {
        return 'Switch workshop phase';
    }

    #[\Override]
    public function description(): string {
        return 'Moves a Workshop activity to another phase: setup, submission (students hand in work), assessment '
            . '(students assess the work allocated to them), evaluation (the teacher calculates the grades) or closed '
            . '(the final grades go to the gradebook and students see them). It changes what every student in the '
            . 'workshop can do at once. Allocating submissions to reviewers, which has to happen before assessment, '
            . 'and calculating the grades in the evaluation phase are done in Moodle. Requires permission to switch '
            . 'the workshop\'s phase.';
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
        return ['mod/workshop:switchphase'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the workshop.'],
                'phase' => ['type' => 'string', 'enum' => array_keys(\local_aiintegration\tools\workshops::PHASES)],
            ],
            'required' => ['workshop_cmid', 'phase'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer'],
                'phase' => ['type' => 'string'],
                'previous_phase' => ['type' => 'string'],
            ],
            'required' => ['workshop_cmid', 'phase', 'previous_phase'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        $workshops = \local_aiintegration\tools\workshops::class;
        [$workshop, $cm, $course, $context] = $workshops::resolve(
            (int) $arguments['workshop_cmid'],
            'mod/workshop:switchphase',
            'switch the phase of this workshop'
        );
        $target = $workshops::PHASES[$arguments['phase']];
        $current = $workshops::phase_name((int) $workshop->phase);
        if ((int) $workshop->phase === $target) {
            throw new tool_exception('already_in_phase', 'The workshop is already in the ' . $current . ' phase.');
        }
        $notes = [];
        if ($target > \workshop::PHASE_SETUP && !$workshop->grading_strategy_instance()->form_ready()) {
            $notes[] = 'The assessment form has no criteria yet, so reviewers will have nothing to fill in.';
        }
        if (
            $target === \workshop::PHASE_ASSESSMENT
                && !$DB->record_exists_sql('SELECT 1 FROM {workshop_assessments} a JOIN {workshop_submissions} s
                    ON s.id = a.submissionid WHERE s.workshopid = ? AND s.example = 0', [$workshop->id])
        ) {
            $notes[] = 'No submissions have been allocated to reviewers yet. Allocate them in Moodle.';
        }
        if ($target === \workshop::PHASE_CLOSED) {
            $notes[] = 'The grades calculated in the evaluation phase are written to the gradebook and shown to students.';
        }
        $preview = [
            'action' => 'Move the workshop "' . helper::plain_string($cm->name, $context) . '" from the ' . $current
                . ' phase to the ' . $arguments['phase'] . ' phase.',
            'affects' => 'Every student in the workshop, at once.',
            'notes' => $notes,
        ];
        $cmid = (int) $cm->id;
        $name = $arguments['phase'];
        return new plan($preview, function () use ($workshop, $target, $name, $current, $cmid, $course, $context) {
            global $DB;

            // The method Moodle's own "switch phase" page calls.
            if (
                !$workshop->switch_phase($target)
                    || (int) $DB->get_field('workshop', 'phase', ['id' => $workshop->id]) !== $target
            ) {
                throw new tool_exception('phase_not_switched', 'Moodle did not switch the phase.');
            }
            return (new tool_result(['workshop_cmid' => $cmid, 'phase' => $name, 'previous_phase' => $current]))
                ->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
