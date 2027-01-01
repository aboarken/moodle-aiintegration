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
 * Tool: the gradebook structure of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_grade_items extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_grade_items';
    }

    #[\Override]
    public function title(): string {
        return 'List grade items';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the grade items of a course gradebook for teachers: every graded activity, manual item, category '
            . 'total and the course total, with id, name, the activity it belongs to, minimum, maximum and pass grade, '
            . 'and whether it is hidden or locked. Use it to find a grade item id for moodle_list_item_grades. Requires '
            . 'permission to view all grades in the course; students should use moodle_get_user_grades instead.';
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
                'grade_items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Grade item id.'],
                            'name' => ['type' => 'string'],
                            'kind' => ['type' => 'string', 'enum' => ['activity', 'manual', 'category_total', 'course_total']],
                            'activity_type' => ['type' => ['string', 'null'], 'description' => 'Module type for activities.'],
                            'cmid' => ['type' => ['integer', 'null'], 'description' => 'Course module id for activities.'],
                            'grade_type' => ['type' => 'string', 'enum' => ['value', 'scale', 'text', 'none']],
                            'grade_min' => ['type' => 'number'],
                            'grade_max' => ['type' => 'number'],
                            'grade_pass' => ['type' => ['number', 'null'], 'description' => 'Null when no pass grade is set.'],
                            'hidden' => ['type' => 'boolean', 'description' => 'True when hidden from students.'],
                            'locked' => ['type' => 'boolean'],
                        ],
                        'required' => ['id', 'name', 'kind', 'activity_type', 'cmid', 'grade_type', 'grade_min',
                            'grade_max', 'grade_pass', 'hidden', 'locked'],
                    ],
                ],
            ],
            'required' => ['grade_items'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/grade:viewall', $context, 'view all grades');
        $viewhidden = has_capability('moodle/grade:viewhidden', $context);
        $modinfo = get_fast_modinfo($course);

        $items = [];
        $all = \grade_item::fetch_all(['courseid' => $course->id]) ?: [];
        usort($all, fn($a, $b) => $a->sortorder <=> $b->sortorder ?: $a->id <=> $b->id);
        foreach ($all as $item) {
            if ($item->is_hidden() && !$viewhidden) {
                continue;
            }
            $cm = $item->itemtype === 'mod' ? ($modinfo->instances[$item->itemmodule][$item->iteminstance] ?? null) : null;
            if ($item->itemtype === 'mod' && (!$cm || !$cm->uservisible)) {
                continue;
            }
            $kinds = ['mod' => 'activity', 'manual' => 'manual', 'category' => 'category_total', 'course' => 'course_total'];
            $types = [GRADE_TYPE_VALUE => 'value', GRADE_TYPE_SCALE => 'scale', GRADE_TYPE_TEXT => 'text',
                GRADE_TYPE_NONE => 'none'];
            $items[] = [
                'id' => (int) $item->id,
                'name' => trim(html_entity_decode(strip_tags($item->get_name(true)), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'kind' => $kinds[$item->itemtype] ?? 'manual',
                'activity_type' => $cm ? $item->itemmodule : null,
                'cmid' => $cm ? (int) $cm->id : null,
                'grade_type' => $types[(int) $item->gradetype] ?? 'none',
                'grade_min' => (float) $item->grademin,
                'grade_max' => (float) $item->grademax,
                'grade_pass' => (float) $item->gradepass > 0 ? (float) $item->gradepass : null,
                'hidden' => (bool) $item->is_hidden(),
                'locked' => (bool) $item->is_locked(),
            ];
        }
        return (new tool_result(['grade_items' => $items]))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
