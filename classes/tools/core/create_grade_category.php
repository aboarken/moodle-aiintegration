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
 * Tool: create a category in the gradebook.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_grade_category extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_grade_category';
    }

    #[\Override]
    public function title(): string {
        return 'Create gradebook category';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a category in a course gradebook, to group grade items and give the group its own total, for '
            . 'example "Homework" or "Exams". The category is added at the top level and uses the site\'s default way '
            . 'of combining grades. Move grade items into it with moodle_create_grade_item (for new manual items) or in '
            . 'Moodle. Requires permission to manage the gradebook of the course.';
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
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254, 'description' => 'Name of the category.'],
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
                'category_id' => ['type' => 'integer'],
                'total_grade_item_id' => ['type' => 'integer', 'description' => 'The grade item holding the category total.'],
                'name' => ['type' => 'string'],
            ],
            'required' => ['category_id', 'total_grade_item_id', 'name'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/grade:manage', $context, 'manage the gradebook of this course');
        $name = content::name($arguments['name']);
        if (\grade_category::fetch(['courseid' => $course->id, 'fullname' => $name])) {
            throw new tool_exception('category_exists', 'The gradebook already has a category named "' . $name . '".');
        }
        $preview = ['action' => 'Create the gradebook category "' . $name . '" in the course "'
            . helper::plain_string($course->fullname, $context) . '".'];
        return new plan($preview, function () use ($course, $context, $name) {
            // The gradebook's own object: it applies the site defaults and creates the category's total item.
            $category = new \grade_category(['courseid' => $course->id], false);
            $category->apply_default_settings();
            $category->apply_forced_settings();
            $category->fullname = $name;
            $id = $category->insert('local_aiintegration');
            $item = $id ? $category->load_grade_item() : null;
            if (!$id || !$item) {
                throw new tool_exception('category_not_created', 'Moodle did not create the category.');
            }
            return (new tool_result(['category_id' => (int) $id, 'total_grade_item_id' => (int) $item->id, 'name' => $name]))
                ->with_target($context, (int) $course->id, 'grade_category', (int) $id);
        });
    }
}
