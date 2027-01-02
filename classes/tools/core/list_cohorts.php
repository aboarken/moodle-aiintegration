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
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the cohorts that can be synchronised into a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_cohorts extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_cohorts';
    }

    #[\Override]
    public function title(): string {
        return 'List cohorts available to a course';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the cohorts (site-wide or category-wide sets of users, such as a year group or a class) that can be '
            . 'used in a course: id, name, id number, number of members, and whether the course already synchronises '
            . 'with it. Use it before moodle_add_cohort_enrolment. Which cohorts appear follows Moodle\'s own rules for '
            . 'cohort visibility. Requires permission to configure enrolment in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:enrolconfig'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'search' => ['type' => 'string', 'maxLength' => 100,
                    'description' => 'Only cohorts whose name or id number contains this.'],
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
                'cohorts' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'id_number' => ['type' => 'string'],
                            'members' => ['type' => 'integer'],
                            'synchronised' => ['type' => 'boolean',
                                'description' => 'True when this course already enrols its members.'],
                        ],
                        'required' => ['id', 'name', 'id_number', 'members', 'synchronised'],
                    ],
                ],
            ],
            'required' => ['cohorts'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:enrolconfig', $context, 'configure enrolment in this course');
        $synced = $DB->get_fieldset_select('enrol', 'customint1', 'courseid = ? AND enrol = ?', [$course->id, 'cohort']);
        $cohorts = [];
        // Moodle's own function decides which cohorts this user may see from this course.
        foreach (cohort_get_available_cohorts($context, COHORT_ALL, 0, 100, trim($arguments['search'] ?? '')) as $cohort) {
            $cohorts[] = [
                'id' => (int) $cohort->id,
                'name' => helper::plain_string($cohort->name, $context),
                'id_number' => (string) $cohort->idnumber,
                'members' => $DB->count_records('cohort_members', ['cohortid' => $cohort->id]),
                'synchronised' => in_array($cohort->id, $synced),
            ];
        }
        return (new tool_result(['cohorts' => $cohorts]))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
