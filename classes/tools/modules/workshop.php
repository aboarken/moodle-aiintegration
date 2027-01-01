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

namespace local_aiintegration\tools\modules;

use local_aiintegration\execution\tool_exception;
use local_aiintegration\tools\content;

/**
 * Workshops (peer assessment). The assessment form and the phases are handled by separate tools.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workshop extends handler {
    #[\Override]
    public function type(): string {
        return 'workshop';
    }

    #[\Override]
    public function display_name(): string {
        return 'workshop';
    }

    #[\Override]
    public function purpose(): string {
        return 'A workshop is a peer assessment activity: students submit work, then assess each other\'s work with a '
            . 'form the teacher defines, in phases the teacher controls. The new workshop is in its setup phase and uses '
            . 'the "accumulative grading" strategy: define its assessment criteria with moodle_add_workshop_criteria, '
            . 'and move it on with moodle_switch_workshop_phase. Allocating submissions to reviewers and calculating '
            . 'the final grades are done in Moodle. Its settings cannot be changed through these tools afterwards.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function supports_update(): bool {
        return false;
    }

    #[\Override]
    public function settings_schema(): array {
        $date = fn(string $what) => ['type' => ['string', 'null'], 'maxLength' => 40,
            'description' => $what . ' ISO 8601. Null or omitted for none.'];
        $text = fn(string $what) => ['type' => 'string', 'maxLength' => 20000, 'description' => $what . ' Markdown.'];
        return [
            'instructions_for_submission' => $text('What students are asked to submit.'),
            'instructions_for_assessment' => $text('How students should assess the work of others.'),
            'submissions_start' => $date('When students may start submitting.'),
            'submissions_end' => $date('Deadline for submissions.'),
            'assessments_start' => $date('When students may start assessing.'),
            'assessments_end' => $date('Deadline for assessments.'),
            'grade_for_submission' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100,
                'description' => 'Maximum grade for the submitted work. Default 80.'],
            'grade_for_assessment' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100,
                'description' => 'Maximum grade for how well a student assessed others. Default 20.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        $config = get_config('workshop');
        $maxbytes = $config->maxbytes ?? 0;
        // The values Moodle's workshop form submits when nothing is changed.
        return [
            'strategy' => 'accumulative', 'gradedecimals' => $config->gradedecimals ?? 0, 'nattachments' => 1,
            'submissiontypetext' => 1, 'submissiontypefile' => 1, 'submissionfiletypes' => null, 'maxbytes' => $maxbytes,
            'latesubmissions' => 0, 'useselfassessment' => 0, 'overallfeedbackmode' => 1, 'overallfeedbackfiles' => 0,
            'overallfeedbackfiletypes' => null, 'overallfeedbackmaxbytes' => $maxbytes, 'useexamples' => 0,
            'examplesmode' => $config->examplesmode ?? 0, 'phaseswitchassessment' => 0, 'usepeerassessment' => 1,
            'evaluation' => 'best',
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $dates = [];
        $fields = ['submissions_start' => 'submissionstart', 'submissions_end' => 'submissionend',
            'assessments_start' => 'assessmentstart', 'assessments_end' => 'assessmentend'];
        foreach ($fields as $setting => $field) {
            $dates[$field] = content::date($settings[$setting] ?? null, $setting);
        }
        $order = array_values(array_filter($dates));
        $sorted = $order;
        sort($sorted);
        if ($order !== $sorted) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: the dates must be in order: submissions start, '
                . 'submissions end, assessments start, assessments end.');
        }
        $authors = content::to_html($settings['instructions_for_submission'] ?? '', 'markdown');
        $reviewers = content::to_html($settings['instructions_for_assessment'] ?? '', 'markdown');
        $courseid = $context->get_course_context()->instanceid;
        $data = $dates + [
            'grade' => (int) ($settings['grade_for_submission'] ?? 80),
            'gradinggrade' => (int) ($settings['grade_for_assessment'] ?? 20),
        ];
        return [$data, function (\stdClass $info) use ($authors, $reviewers, $courseid) {
            global $CFG;
            require_once($CFG->libdir . '/filelib.php');

            $category = array_key_first(grade_get_categories_menu($courseid));
            $info->gradecategory = $category;
            $info->gradinggradecategory = $category;
            // The three rich text fields of the workshop form, each with its (empty) draft file area.
            $editors = ['instructauthorseditor' => $authors, 'instructreviewerseditor' => $reviewers, 'conclusioneditor' => ''];
            foreach ($editors as $field => $html) {
                $info->$field = ['text' => $html, 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()];
            }
        }];
    }
}
