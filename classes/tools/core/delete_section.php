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
 * Tool: delete a section.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_section extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_section';
    }

    #[\Override]
    public function title(): string {
        return 'Delete course section';
    }

    #[\Override]
    public function description(): string {
        return 'Deletes one section of a course together with every activity in it, including student work and grades '
            . 'in those activities. Later sections move up by one. The general section (number 0) cannot be deleted. To '
            . 'only hide a section, use moodle_update_section with visible false. Requires permission to edit the course '
            . 'and to delete the activities in the section.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:update'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'section_number' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Number of the section to delete.'],
            ],
            'required' => ['course_id', 'section_number'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'deleted_section_number' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'deleted_activities' => ['type' => 'integer'],
            ],
            'required' => ['deleted_section_number', 'name', 'deleted_activities'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:update', $context, 'delete sections');
        $modinfo = get_fast_modinfo($course);
        $number = (int) $arguments['section_number'];
        $section = $modinfo->get_section_info($number);
        if (!$section || !$section->uservisible) {
            throw new tool_exception('section_not_found', 'This course has no section number ' . $number . '.');
        }
        if (!course_can_delete_section($course, $section)) {
            throw new tool_exception('permission_denied', 'You do not have permission to delete this section and the '
                . 'activities in it.', 'denied');
        }
        $name = helper::plain_string(get_section_name($course, $section), $context);
        $activities = [];
        foreach ($modinfo->sections[$number] ?? [] as $cmid) {
            $cm = $modinfo->get_cm($cmid);
            $activities[] = $cm->modname . ': ' . helper::plain_string($cm->name, $cm->context);
        }
        $preview = [
            'action' => 'Delete section ' . $number . ' ("' . $name . '") of the course "'
                . helper::plain_string($course->fullname, $context) . '" together with the ' . count($activities)
                . ' activities in it, including all student work and grades in them.',
            'course_id' => (int) $course->id,
            'activities_that_will_be_deleted' => $activities,
            'can_be_undone' => 'The activities may be restorable from the course recycle bin if the site has it enabled; '
                . 'the section itself is not.',
        ];
        $sectionid = (int) $section->id;
        $count = count($activities);
        return new plan($preview, function () use ($course, $context, $number, $sectionid, $name, $count) {
            global $DB;

            $section = get_fast_modinfo($course->id)->get_section_info($number, MUST_EXIST);
            if ((int) $section->id !== $sectionid) {
                throw new tool_exception('section_changed', 'The sections of this course changed in the meantime. Nothing '
                    . 'was deleted; look at the course contents again.');
            }
            \core_courseformat\formatactions::section($course)->delete($section, true);
            if ($DB->record_exists('course_sections', ['id' => $sectionid])) {
                throw new tool_exception('delete_failed', 'Moodle did not delete the section.');
            }
            return (new tool_result(['deleted_section_number' => $number, 'name' => $name, 'deleted_activities' => $count]))
                ->with_target($context, (int) $course->id, 'course_section', $sectionid);
        });
    }
}
