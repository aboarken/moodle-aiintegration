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
 * Tool: create a manual grade item in the gradebook.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_grade_item extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_grade_item';
    }

    #[\Override]
    public function title(): string {
        return 'Create manual grade item';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a manual grade item in a course gradebook: a column for grades that do not come from an activity, '
            . 'such as participation or an oral exam. Optionally puts it in a gradebook category. Grades are then '
            . 'entered with moodle_update_grade. Requires permission to manage the gradebook of the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'assessment';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/grade:manage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254, 'description' => 'Name of the grade item.'],
                'max_grade' => ['type' => 'number', 'minimum' => 1, 'maximum' => 10000, 'default' => 100,
                    'description' => 'Highest grade.'],
                'category_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Gradebook category to put it in. Defaults to the top level.'],
                'hidden' => ['type' => 'boolean', 'default' => false, 'description' => 'True to hide it from students.'],
            ],
            'required' => ['course_id', 'name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'grade_item_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'max_grade' => ['type' => 'number'],
                'category_id' => ['type' => 'integer'],
            ],
            'required' => ['grade_item_id', 'name', 'max_grade', 'category_id'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/grade:manage', $context, 'manage the gradebook of this course');
        $name = content::name($arguments['name']);
        $parent = \grade_category::fetch_course_category($course->id);
        if (isset($arguments['category_id'])) {
            $parent = \grade_category::fetch(['id' => (int) $arguments['category_id'], 'courseid' => $course->id]);
            if (!$parent) {
                throw new tool_exception('category_not_accessible', 'Gradebook category ' . (int) $arguments['category_id']
                    . ' does not exist in this course.', 'denied');
            }
        }
        if (!empty($arguments['hidden'])) {
            engine::require_capability('moodle/grade:hide', $context, 'hide grade items');
        }
        $preview = ['action' => 'Create the manual grade item "' . $name . '" (0 to ' . (float) $arguments['max_grade']
            . ') in the gradebook of the course "' . helper::plain_string($course->fullname, $context) . '".'];
        $max = (float) $arguments['max_grade'];
        $hidden = (int) $arguments['hidden'];
        return new plan($preview, function () use ($course, $context, $name, $max, $hidden, $parent) {
            $item = new \grade_item(['courseid' => $course->id, 'itemtype' => 'manual', 'itemname' => $name,
                'gradetype' => GRADE_TYPE_VALUE, 'grademax' => $max, 'grademin' => 0, 'hidden' => $hidden,
                'categoryid' => $parent->id], false);
            $id = $item->insert('local_aiintegration');
            if (!$id) {
                throw new tool_exception('item_not_created', 'Moodle did not create the grade item.');
            }
            return (new tool_result(['grade_item_id' => (int) $id, 'name' => $name, 'max_grade' => (float) $item->grademax,
                'category_id' => (int) $item->categoryid]))->with_target($context, (int) $course->id, 'grade_item', (int) $id);
        });
    }
}
