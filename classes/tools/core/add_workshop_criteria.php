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
 * Tool: define the assessment criteria of a workshop.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_workshop_criteria extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_workshop_criteria';
    }

    #[\Override]
    public function title(): string {
        return 'Define workshop assessment criteria';
    }

    #[\Override]
    public function description(): string {
        return 'Defines the assessment form of a Workshop activity: the criteria (called aspects) by which students '
            . 'assess each other\'s work, each with a description, a maximum grade and a weight. It works once, for a '
            . 'workshop that is in its setup phase, uses the accumulative grading strategy and has no criteria yet; '
            . 'changing the form afterwards is done in Moodle. Requires permission to edit the workshop\'s assessment '
            . 'form.';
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
        return ['mod/workshop:editdimensions'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the workshop.'],
                'criteria' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 20,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5000,
                                'description' => 'What the reviewer should judge, in Markdown.'],
                            'max_grade' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10,
                                'description' => 'Best grade a reviewer can give for this criterion.'],
                            'weight' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 16, 'default' => 1,
                                'description' => 'How much this criterion counts compared with the others.'],
                        ],
                        'required' => ['description'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['workshop_cmid', 'criteria'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer'],
                'criteria' => ['type' => 'integer', 'description' => 'Number of criteria the assessment form has now.'],
                'form_ready' => ['type' => 'boolean', 'description' => 'Whether Moodle considers the assessment form complete.'],
            ],
            'required' => ['workshop_cmid', 'criteria', 'form_ready'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$workshop, $cm, $course, $context] = \local_aiintegration\tools\workshops::resolve(
            (int) $arguments['workshop_cmid'],
            'mod/workshop:editdimensions',
            'edit the assessment form of this workshop'
        );
        if ($workshop->strategy !== 'accumulative') {
            throw new tool_exception('workshop_not_supported', 'This workshop uses a grading strategy other than accumulative '
                . 'grading. Edit its assessment form in Moodle.');
        }
        if ($workshop->phase != \workshop::PHASE_SETUP) {
            throw new tool_exception('workshop_not_in_setup', 'The assessment form can only be defined while the workshop is in '
                . 'its setup phase.');
        }
        if ($DB->record_exists('workshopform_accumulative', ['workshopid' => $workshop->id])) {
            throw new tool_exception('criteria_exist', 'This workshop already has assessment criteria. Change them in Moodle.');
        }
        $criteria = [];
        foreach ($arguments['criteria'] as $criterion) {
            $html = content::to_html($criterion['description'], 'markdown');
            if ($html === '') {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a criterion needs a description.');
            }
            $criteria[] = ['html' => $html, 'grade' => (int) $criterion['max_grade'], 'weight' => (int) $criterion['weight']];
        }
        $preview = [
            'action' => 'Define ' . count($criteria) . ' assessment criteria for the workshop "'
                . helper::plain_string($cm->name, $context) . '".',
            'criteria' => array_map(fn($criterion) => activities::excerpt($criterion['html'], 120) . ' (up to '
                . $criterion['grade'] . ', weight ' . $criterion['weight'] . ')', $criteria),
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($workshop, $criteria, $cmid, $course, $context) {
            global $CFG, $DB, $PAGE;
            require_once($CFG->libdir . '/filelib.php');

            // The grading strategy saves its own form; it reads the activity's context from the page.
            $PAGE->set_context($context);
            $data = (object) ['workshopid' => $workshop->id, 'norepeats' => count($criteria)];
            foreach ($criteria as $i => $criterion) {
                $data->{'dimensionid__idx_' . $i} = 0;
                $data->{'description__idx_' . $i . '_editor'} = ['text' => $criterion['html'], 'format' => FORMAT_HTML,
                    'itemid' => file_get_unused_draft_itemid()];
                $data->{'grade__idx_' . $i} = $criterion['grade'];
                $data->{'weight__idx_' . $i} = $criterion['weight'];
            }
            $workshop->grading_strategy_instance()->save_edit_strategy_form($data);
            $count = $DB->count_records('workshopform_accumulative', ['workshopid' => $workshop->id]);
            if ($count !== count($criteria)) {
                throw new tool_exception('criteria_not_saved', 'Moodle did not save the assessment criteria.');
            }
            return (new tool_result([
                'workshop_cmid' => $cmid,
                'criteria' => $count,
                // Ask a freshly loaded strategy, which reads the criteria back from the database.
                'form_ready' => (bool) (new \workshop_accumulative_strategy($workshop))->form_ready(),
            ]))->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
