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
 * Tool: create a grouping.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_grouping extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_grouping';
    }

    #[\Override]
    public function title(): string {
        return 'Create grouping';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a grouping in a course: a named set of groups, used to restrict an activity to those groups or to '
            . 'organise groups. Optionally puts existing groups of the course into it at once. Grouping names must be '
            . 'unique within the course. Requires permission to manage groups in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:managegroups'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254, 'description' => 'Name of the grouping.'],
                'group_ids' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1],
                    'description' => 'Groups of this course to put into the grouping.'],
            ] + content::text_arguments('description', 'Optional description of the grouping.'),
            'required' => ['course_id', 'name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'grouping_id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'group_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            ],
            'required' => ['grouping_id', 'name', 'group_ids'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:managegroups', $context, 'manage groups');
        $name = content::name($arguments['name']);
        if ($DB->record_exists('groupings', ['courseid' => $course->id, 'name' => $name])) {
            throw new tool_exception('grouping_exists', 'This course already has a grouping named "' . $name . '".');
        }
        $groupids = array_values(array_unique(array_map('intval', $arguments['group_ids'] ?? [])));
        foreach ($groupids as $groupid) {
            [$group] = engine::require_group($groupid);
            if ($group->courseid != $course->id) {
                throw new tool_exception('group_not_accessible', 'Group ' . $groupid . ' does not exist or you do not have '
                    . 'access to it.', 'denied');
            }
        }
        $description = content::to_html($arguments['description'] ?? '', $arguments['description_format']);
        $preview = [
            'action' => 'Create the grouping "' . $name . '" in the course "' . helper::plain_string($course->fullname, $context)
                . '"' . ($groupids ? ' with ' . count($groupids) . ' groups' : '') . '.',
        ];
        return new plan($preview, function () use ($course, $context, $name, $description, $groupids) {
            $id = groups_create_grouping((object) ['courseid' => $course->id, 'name' => $name, 'description' => $description,
                'descriptionformat' => FORMAT_HTML]);
            foreach ($groupids as $groupid) {
                groups_assign_grouping($id, $groupid);
            }
            return (new tool_result([
                'grouping_id' => (int) $id,
                'name' => $name,
                'group_ids' => array_map('intval', array_keys(groups_get_all_groups($course->id, 0, $id, 'g.id'))),
            ]))->with_target($context, (int) $course->id, 'grouping', (int) $id);
        });
    }
}
