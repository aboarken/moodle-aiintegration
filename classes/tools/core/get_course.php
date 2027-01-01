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
 * Tool: the settings of one course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_course extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_course';
    }

    #[\Override]
    public function title(): string {
        return 'Get course details';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the details of one Moodle course: names, category, summary, format, visibility and dates. For '
            . 'users who can edit the course it also returns its settings (ID number, group mode, completion tracking, '
            . 'whether grades are shown to students, language). Use moodle_get_course_contents for the sections and '
            . 'activities. Fails if the course does not exist or the user has no access to it.';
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
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        $course = helper::course_schema();
        $course['properties'] += [
            'summary' => ['type' => 'string', 'description' => helper::untrusted('Course summary.')],
            'format' => ['type' => 'string', 'description' => 'Course format, for example topics or weeks.'],
            'section_count' => ['type' => 'integer', 'description' => 'Number of sections, not counting section 0.'],
            'settings' => [
                'type' => ['object', 'null'],
                'description' => 'Null unless the user can edit the course settings.',
                'properties' => [
                    'id_number' => ['type' => 'string'],
                    'group_mode' => ['type' => 'string', 'enum' => ['none', 'separate', 'visible']],
                    'group_mode_forced' => ['type' => 'boolean'],
                    'completion_tracking' => ['type' => 'boolean'],
                    'show_grades_to_students' => ['type' => 'boolean'],
                    'language' => ['type' => 'string', 'description' => 'Forced language code, or empty.'],
                ],
            ],
        ];
        $course['required'] = array_merge($course['required'], ['summary', 'format', 'section_count', 'settings']);
        return ['type' => 'object', 'properties' => ['course' => $course], 'required' => ['course']];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);

        $entry = helper::course_entry($course);
        $entry['summary'] = helper::plain_text($course->summary, $course->summaryformat, $context);
        $entry['format'] = $course->format;
        $entry['section_count'] = max(0, count(get_fast_modinfo($course)->get_section_info_all()) - 1);
        $entry['settings'] = null;
        if (has_capability('moodle/course:update', $context)) {
            $entry['settings'] = [
                'id_number' => (string) $course->idnumber,
                'group_mode' => helper::group_mode_name((int) $course->groupmode),
                'group_mode_forced' => (bool) $course->groupmodeforce,
                'completion_tracking' => (bool) $course->enablecompletion,
                'show_grades_to_students' => (bool) $course->showgrades,
                'language' => (string) $course->lang,
            ];
        }
        return (new tool_result(['course' => $entry]))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
