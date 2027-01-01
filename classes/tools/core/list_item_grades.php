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
 * Tool: everyone's grade for one grade item.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_item_grades extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_item_grades';
    }

    #[\Override]
    public function title(): string {
        return 'List grades for a grade item';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the grade of every graded participant (normally the students) for one grade item of a course, '
            . 'sorted by last name: for example everyone\'s grade for one assignment, or everyone\'s course total. Use '
            . 'it to see who has or has not been graded, or who is below the pass grade. Get the grade item id from '
            . 'moodle_list_grade_items. Requires permission to view all grades in the course; with separate groups, '
            . 'only members of groups the user can access are listed. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'grades';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/grade:viewall'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'grade_item_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the grade item.'],
                'group_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only list members of this group.'],
            ] + helper::paging_arguments('users'),
            'required' => ['course_id', 'grade_item_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'grade_item' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string'],
                        'grade_min' => ['type' => 'number'],
                        'grade_max' => ['type' => 'number'],
                        'grade_pass' => ['type' => ['number', 'null']],
                    ],
                    'required' => ['id', 'name', 'grade_min', 'grade_max', 'grade_pass'],
                ],
                'grades' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'grade' => ['type' => ['number', 'null'], 'description' => 'Null when not graded.'],
                            'grade_formatted' => ['type' => 'string', 'description' => 'As shown in Moodle, "-" when empty.'],
                            'passed' => ['type' => ['boolean', 'null'],
                                'description' => 'Null when no pass grade is set or the user is not graded.'],
                            'feedback' => ['type' => 'string', 'description' => helper::untrusted('Grader feedback.')],
                            'graded' => helper::date_schema('When the grade was given.'),
                            'hidden' => ['type' => 'boolean', 'description' => 'True when hidden from the student.'],
                        ],
                        'required' => ['user_id', 'full_name', 'grade', 'grade_formatted', 'passed', 'feedback', 'graded',
                            'hidden'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['grade_item', 'grades', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/grade:viewall', $context, 'view all grades');
        $viewhidden = has_capability('moodle/grade:viewhidden', $context);
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];

        $itemid = (int) $arguments['grade_item_id'];
        $item = \grade_item::fetch(['id' => $itemid, 'courseid' => $course->id]);
        $cm = null;
        if ($item && $item->itemtype === 'mod') {
            $cm = get_fast_modinfo($course)->instances[$item->itemmodule][$item->iteminstance] ?? null;
        }
        if (!$item || ($item->is_hidden() && !$viewhidden) || ($item->itemtype === 'mod' && (!$cm || !$cm->uservisible))) {
            throw new tool_exception(
                'grade_item_not_accessible',
                'Grade item ' . $itemid . ' does not exist in this course or you do not have access to it.',
                'denied'
            );
        }
        $groups = engine::resolve_group_filter($course, $context, (int) ($arguments['group_id'] ?? 0));

        $grades = [];
        $total = 0;
        if ($groups !== [] && !empty($CFG->gradebookroles)) {
            // Graded users are the active participants holding one of the site's gradebook roles, as in the grader report.
            [$enrolsql, $params] = get_enrolled_sql($context, '', $groups ?? 0, true);
            [$rolesql, $roleparams] = $DB->get_in_or_equal(explode(',', $CFG->gradebookroles), SQL_PARAMS_NAMED, 'gr');
            [$ctxsql, $ctxparams] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'ctx');
            $from = "FROM {user} u
                     JOIN ($enrolsql) je ON je.id = u.id
                    WHERE u.deleted = 0
                      AND EXISTS (SELECT 1 FROM {role_assignments} ra
                                   WHERE ra.userid = u.id AND ra.roleid $rolesql AND ra.contextid $ctxsql)";
            $params += $roleparams + $ctxparams;
            $total = $DB->count_records_sql("SELECT COUNT(u.id) $from", $params);
            $users = $DB->get_records_sql("SELECT u.* $from ORDER BY u.lastname, u.firstname, u.id", $params, $offset, $limit);
            $records = $users ? \grade_grade::fetch_users_grades($item, array_keys($users), true) : [];
            $fullnames = has_capability('moodle/site:viewfullnames', $context);
            foreach ($users as $user) {
                $grade = $records[$user->id];
                $visible = $viewhidden || !$grade->is_hidden();
                $value = $visible && $grade->finalgrade !== null ? (float) $grade->finalgrade : null;
                $graded = $grade->get_dategraded();
                $grades[] = [
                    'user_id' => (int) $user->id,
                    'full_name' => fullname($user, $fullnames),
                    'grade' => $value,
                    'grade_formatted' => $value === null ? '-' : trim(strip_tags(grade_format_gradevalue($value, $item, true))),
                    'passed' => $value === null || (float) $item->gradepass <= 0 ? null : $value >= (float) $item->gradepass,
                    'feedback' => $visible ? helper::plain_text($grade->feedback, $grade->feedbackformat, $context) : '',
                    'graded' => $visible ? helper::iso_date($graded) : null,
                    'hidden' => (bool) $grade->is_hidden(),
                ];
            }
        }
        $data = [
            'grade_item' => [
                'id' => (int) $item->id,
                'name' => trim(html_entity_decode(strip_tags($item->get_name(true)), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'grade_min' => (float) $item->grademin,
                'grade_max' => (float) $item->grademax,
                'grade_pass' => (float) $item->gradepass > 0 ? (float) $item->gradepass : null,
            ],
            'grades' => $grades,
        ] + helper::page_info($total, $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'grade_item', (int) $item->id);
    }
}
