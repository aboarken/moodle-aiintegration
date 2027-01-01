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
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the grades of one user in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_user_grades extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_user_grades';
    }

    #[\Override]
    public function title(): string {
        return 'Get a user\'s grades';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the grade report of one user in one course: each grade item with the grade, range, percentage '
            . 'and feedback, ending with the course total. Without user_id it returns the current user\'s own grades. '
            . 'Viewing another user\'s grades requires permission to view all grades in the course and, with separate '
            . 'groups, access to that user\'s group. The report is the one Moodle shows on the User report page, so '
            . 'hidden grades are handled the same way.';
    }

    #[\Override]
    public function toolset(): string {
        return 'grades';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['gradereport/user:view'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the user whose grades to return. Omit for the current user.'],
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
                'user' => [
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'integer'], 'full_name' => ['type' => 'string']],
                    'required' => ['id', 'full_name'],
                ],
                'grades' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'grade_item_id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'kind' => ['type' => 'string', 'enum' => ['activity', 'manual', 'category_total', 'course_total']],
                            'activity_type' => ['type' => ['string', 'null']],
                            'cmid' => ['type' => ['integer', 'null']],
                            'grade' => ['type' => ['number', 'null'], 'description' => 'Null when not graded or not visible.'],
                            'grade_formatted' => ['type' => 'string', 'description' => 'As shown in Moodle, "-" when empty.'],
                            'grade_min' => ['type' => ['number', 'null']],
                            'grade_max' => ['type' => ['number', 'null']],
                            'percentage' => ['type' => 'string', 'description' => 'As shown in Moodle, "-" when empty.'],
                            'feedback' => ['type' => 'string', 'description' => helper::untrusted('Grader feedback.')],
                            'graded' => helper::date_schema('When the grade was given.'),
                            'hidden' => ['type' => 'boolean', 'description' => 'True when the grade is hidden from the student.'],
                        ],
                        'required' => ['grade_item_id', 'name', 'kind', 'activity_type', 'cmid', 'grade', 'grade_formatted',
                            'grade_min', 'grade_max', 'percentage', 'feedback', 'graded', 'hidden'],
                    ],
                ],
            ],
            'required' => ['user', 'grades'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $USER;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        $userid = (int) ($arguments['user_id'] ?? $USER->id);
        $denied = new tool_exception(
            'grades_not_accessible',
            'You do not have permission to view these grades, or the user is not a participant of this course.',
            'denied'
        );
        if (!has_capability('gradereport/user:view', $context)) {
            throw $denied;
        }
        if ($userid == $USER->id) {
            if (
                !has_capability('moodle/grade:viewall', $context)
                    && !(has_capability('moodle/grade:view', $context) && $course->showgrades)
            ) {
                throw $denied;
            }
            $user = $USER;
        } else {
            if (!has_capability('moodle/grade:viewall', $context)) {
                throw $denied;
            }
            try {
                $user = engine::require_participant($userid, $course, $context);
            } catch (tool_exception $e) {
                throw $denied;
            }
        }

        // Moodle's own user report builds the figures, so hidden items, hidden totals and overrides match the site.
        try {
            $report = \gradereport_user\external\user::get_grade_items((int) $course->id, $userid);
        } catch (\moodle_exception $e) {
            throw $denied;
        }
        $kinds = ['mod' => 'activity', 'manual' => 'manual', 'category' => 'category_total', 'course' => 'course_total'];
        $number = fn($value) => $value === null || $value === '' ? null : (float) $value;
        $grades = [];
        foreach ($report['usergrades'][0]['gradeitems'] ?? [] as $item) {
            $grades[] = [
                'grade_item_id' => (int) $item['id'],
                'name' => trim(html_entity_decode(strip_tags((string) ($item['itemname'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                    ?: ($item['itemtype'] === 'course' ? 'Course total' : 'Category total'),
                'kind' => $kinds[$item['itemtype']] ?? 'manual',
                'activity_type' => $item['itemtype'] === 'mod' ? $item['itemmodule'] : null,
                'cmid' => !empty($item['cmid']) ? (int) $item['cmid'] : null,
                'grade' => $number($item['graderaw'] ?? null),
                'grade_formatted' => trim(strip_tags((string) ($item['gradeformatted'] ?? '-'))),
                'grade_min' => $number($item['grademin'] ?? null),
                'grade_max' => $number($item['grademax'] ?? null),
                'percentage' => trim(strip_tags((string) ($item['percentageformatted'] ?? '-'))),
                'feedback' => helper::plain_text($item['feedback'] ?? '', FORMAT_HTML, $context),
                'graded' => helper::iso_date($item['gradedategraded'] ?? 0),
                'hidden' => !empty($item['gradeishidden']),
            ];
        }
        $data = [
            'user' => ['id' => $userid, 'full_name' => fullname($user)],
            'grades' => $grades,
        ];
        return (new tool_result($data))->with_target($context, (int) $course->id, 'user', $userid);
    }
}
