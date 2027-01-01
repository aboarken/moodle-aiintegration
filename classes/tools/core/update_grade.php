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
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: set a grade in the gradebook.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_grade extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_grade';
    }

    #[\Override]
    public function title(): string {
        return 'Set a grade in the gradebook';
    }

    #[\Override]
    public function description(): string {
        return 'Sets or clears one user\'s grade, and optionally the feedback, for one grade item in the course '
            . 'gradebook, the way a teacher does in the grader report. Works for manual grade items and for activity '
            . 'grade items; for an activity this overrides the grade the activity gave, and the activity can no longer '
            . 'change it until the override is removed in Moodle. Category and course totals cannot be set here. To '
            . 'grade an assignment submission with its own feedback, use moodle_grade_assignment_submission instead. '
            . 'Requires permission to edit grades in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'assessment';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/grade:edit'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'grade_item_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the grade item, from moodle_list_grade_items.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user to grade.'],
                'grade' => ['type' => ['number', 'null'],
                    'description' => 'The grade, within the item\'s range. Null clears the grade.'],
            ] + content::text_arguments('feedback', 'Optional feedback shown to the student with the grade.'),
            'required' => ['course_id', 'grade_item_id', 'user_id', 'grade'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'grade_item_id' => ['type' => 'integer'],
                'grade' => ['type' => ['number', 'null']],
                'grade_formatted' => ['type' => 'string'],
                'overridden' => ['type' => 'boolean', 'description' => 'True when this replaces a grade given by an activity.'],
            ],
            'required' => ['user_id', 'grade_item_id', 'grade', 'grade_formatted', 'overridden'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/grade:edit', $context, 'edit grades');
        $itemid = (int) $arguments['grade_item_id'];
        $item = \grade_item::fetch(['id' => $itemid, 'courseid' => $course->id]);
        if (!$item || ($item->is_hidden() && !has_capability('moodle/grade:viewhidden', $context))) {
            throw new tool_exception(
                'grade_item_not_accessible',
                'Grade item ' . $itemid . ' does not exist in this course or you do not have access to it.',
                'denied'
            );
        }
        if (!in_array($item->itemtype, ['manual', 'mod'], true)) {
            throw new tool_exception(
                'grade_item_not_editable',
                'Category and course totals are calculated and cannot be set here.'
            );
        }
        if ($item->is_locked()) {
            throw new tool_exception('grade_item_locked', 'This grade item is locked.');
        }
        $user = engine::require_participant((int) $arguments['user_id'], $course, $context);
        $existing = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $user->id]);
        if ($existing && $existing->is_locked()) {
            throw new tool_exception('grade_locked', 'This user\'s grade for this item is locked.');
        }
        $grade = $arguments['grade'];
        if ($grade !== null) {
            $grade = (float) $grade;
            if ($item->gradetype == GRADE_TYPE_NONE || $item->gradetype == GRADE_TYPE_TEXT) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: this grade item does not take a numeric grade.');
            }
            if ($grade < (float) $item->grademin || $grade > (float) $item->grademax) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: grade must be between '
                    . (float) $item->grademin . ' and ' . (float) $item->grademax . '.');
            }
            if ($item->gradetype == GRADE_TYPE_SCALE && floor($grade) != $grade) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: this item uses a scale; give the position '
                    . 'of the scale value as a whole number.');
            }
        }
        $feedback = isset($arguments['feedback']) ? content::to_html($arguments['feedback'], $arguments['feedback_format']) : false;
        $name = trim(html_entity_decode(strip_tags($item->get_name(true)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $fullname = fullname($user, has_capability('moodle/site:viewfullnames', $context));
        $current = $existing && $existing->finalgrade !== null ? (float) $existing->finalgrade : null;
        $preview = [
            'action' => ($grade === null ? 'Clear the grade of ' : 'Set the grade of ') . $fullname . ' for "' . $name . '" in the '
                . 'course "' . helper::plain_string($course->fullname, $context) . '"' . ($grade === null ? '' : ' to ' . $grade)
                . '.',
            'current_grade' => $current,
            'new_grade' => $grade,
            'feedback_changes' => $feedback !== false,
            'note' => $item->itemtype === 'mod'
                ? 'This overrides the grade given by the activity; the activity cannot change it afterwards.'
                : 'The student may be notified and can see the grade unless it is hidden.',
        ];
        return new plan($preview, function () use ($item, $user, $grade, $feedback, $context, $course) {
            $ok = $item->update_final_grade($user->id, $grade, 'local_aiintegration', $feedback, FORMAT_HTML);
            $saved = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $user->id]);
            $value = $saved && $saved->finalgrade !== null ? (float) $saved->finalgrade : null;
            if (!$ok || $value !== $grade) {
                throw new tool_exception('grade_not_saved', 'Moodle did not save the grade.');
            }
            return (new tool_result([
                'user_id' => (int) $user->id,
                'grade_item_id' => (int) $item->id,
                'grade' => $value,
                'grade_formatted' => $value === null ? '-' : trim(strip_tags(grade_format_gradevalue($value, $item, true))),
                'overridden' => (bool) $saved->is_overridden(),
            ]))->with_target($context, (int) $course->id, 'grade_item', (int) $item->id);
        });
    }
}
