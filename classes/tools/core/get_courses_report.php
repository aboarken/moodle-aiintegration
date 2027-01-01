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
 * Tool: key figures of several courses at once.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_courses_report extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_courses_report';
    }

    #[\Override]
    public function title(): string {
        return 'Report on several courses';
    }

    #[\Override]
    public function description(): string {
        return 'Gives key figures for several courses in one call: number of participants, sections and activities, how '
            . 'many activities are hidden, how many assignment submissions are waiting to be graded, and whether '
            . 'completion tracking is on. Use it for an overview across the courses someone teaches, for example "which '
            . 'of my courses have work to grade". Figures the user may not see in a course are returned as null. Courses '
            . 'the user cannot access are listed separately by id. At most 20 courses per call.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => ['type' => 'integer',
                    'minimum' => 1],
                    'description' => 'Ids of the courses to report on.'],
            ],
            'required' => ['course_ids'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        $count = fn(string $what) => ['type' => ['integer', 'null'], 'description' => $what];
        return [
            'type' => 'object',
            'properties' => [
                'courses' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'visible' => ['type' => 'boolean'],
                            'participants' => $count('Active enrolments. Null when the user may not view participants.'),
                            'sections' => $count('Sections, not counting the general one.'),
                            'activities' => $count('Activities and resources the user can see.'),
                            'hidden_activities' => $count('Of those, how many are hidden from students.'),
                            'submissions_to_grade' => $count('Assignment submissions waiting for a grade, in assignments '
                                . 'the user may grade. Null when there are none they may grade.'),
                            'completion_tracking' => ['type' => 'boolean'],
                        ],
                        'required' => ['id', 'full_name', 'visible', 'participants', 'sections', 'activities',
                            'hidden_activities', 'submissions_to_grade', 'completion_tracking'],
                    ],
                ],
                'not_accessible' => ['type' => 'array', 'items' => ['type' => 'integer'],
                    'description' => 'Course ids that do not exist or that the user cannot access.'],
            ],
            'required' => ['courses', 'not_accessible'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $courses = [];
        $missing = [];
        foreach (array_unique(array_map('intval', $arguments['course_ids'])) as $courseid) {
            try {
                [$course, $context] = engine::require_course_access($courseid);
            } catch (\local_aiintegration\execution\tool_exception $e) {
                $missing[] = $courseid;
                continue;
            }
            $modinfo = get_fast_modinfo($course);
            $activities = 0;
            $hidden = 0;
            $tograde = null;
            foreach ($modinfo->get_cms() as $cm) {
                if (!$cm->uservisible) {
                    continue;
                }
                $activities++;
                $hidden += (int) !$cm->visible;
                if ($cm->modname === 'assign' && has_capability('mod/assign:grade', $cm->context)) {
                    $assign = new \assign($cm->context, $cm, $course);
                    $tograde = (int) $tograde + (int) $assign->count_submissions_need_grading();
                }
            }
            $courses[] = [
                'id' => (int) $course->id,
                'full_name' => helper::plain_string($course->fullname, $context),
                'visible' => (bool) $course->visible,
                'participants' => has_capability('moodle/course:viewparticipants', $context)
                    ? count_enrolled_users($context, '', 0, true) : null,
                'sections' => max(0, count($modinfo->get_section_info_all()) - 1),
                'activities' => $activities,
                'hidden_activities' => $hidden,
                'submissions_to_grade' => $tograde,
                'completion_tracking' => (bool) $course->enablecompletion,
            ];
        }
        return (new tool_result(['courses' => $courses, 'not_accessible' => $missing]))
            ->with_target(\context_system::instance());
    }
}
