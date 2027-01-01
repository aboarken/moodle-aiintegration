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
 * Tool: change, show, hide or move a section.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_section extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_section';
    }

    #[\Override]
    public function title(): string {
        return 'Update course section';
    }

    #[\Override]
    public function description(): string {
        return 'Changes one section of a course: its name, its summary, whether students can see it, or its position '
            . 'among the sections. Only the values given are changed. Hiding a section also hides the activities in it. '
            . 'The general section (number 0) cannot be hidden or moved. Requires permission to edit the course, and '
            . 'specific permissions to show or hide sections and to move them.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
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
                'section_number' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Number of the section to change.'],
                'name' => ['type' => 'string', 'maxLength' => 255,
                    'description' => 'New name. Empty to go back to the default name.'],
            ] + content::text_arguments('summary', 'New summary.') + [
                'visible' => ['type' => 'boolean', 'description' => 'True to show the section to students, false to hide it.'],
                'move_to' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Section number to move this section to.'],
            ],
            'required' => ['course_id', 'section_number'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['section' => helper::section_schema()], 'required' => ['section']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:update', $context, 'edit sections');
        $modinfo = get_fast_modinfo($course);
        $number = (int) $arguments['section_number'];
        $section = $modinfo->get_section_info($number);
        if (!$section || !$section->uservisible) {
            throw new tool_exception('section_not_found', 'This course has no section number ' . $number . '.');
        }

        $fields = [];
        $changes = [];
        if (isset($arguments['name'])) {
            $fields['name'] = trim($arguments['name']) === '' ? null : content::name($arguments['name']);
            $changes['name'] = $fields['name'] ?? '(default name)';
        }
        if (isset($arguments['summary'])) {
            $fields['summary'] = content::to_html($arguments['summary'], $arguments['summary_format']);
            $fields['summaryformat'] = FORMAT_HTML;
            $changes['summary'] = '[' . \core_text::strlen($arguments['summary']) . ' characters]';
        }
        if (isset($arguments['visible']) && (bool) $arguments['visible'] !== (bool) $section->visible) {
            engine::require_capability('moodle/course:sectionvisibility', $context, 'show or hide sections');
            if ($number === 0) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: the general section cannot be hidden.');
            }
            $fields['visible'] = (int) $arguments['visible'];
            $changes['visible_to_students'] = (bool) $arguments['visible'];
        }
        $moveto = null;
        if (isset($arguments['move_to']) && (int) $arguments['move_to'] !== $number) {
            engine::require_capability('moodle/course:movesections', $context, 'move sections');
            $moveto = (int) $arguments['move_to'];
            if ($number === 0 || !$modinfo->get_section_info($moveto)) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: move_to must be the number of an existing '
                    . 'section, and the general section cannot be moved.');
            }
            $changes['position'] = 'section ' . $number . ' becomes section ' . $moveto;
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: nothing to change. Give at least one value '
                . 'that differs from the current one.');
        }
        $preview = [
            'action' => 'Change section ' . $number . ' ("' . helper::plain_string(get_section_name($course, $section), $context)
                . '") of the course "' . helper::plain_string($course->fullname, $context) . '".',
            'course_id' => (int) $course->id,
            'changes' => $changes,
        ];
        $sectionid = (int) $section->id;
        return new plan($preview, function () use ($course, $context, $number, $sectionid, $fields, $moveto) {
            if ($fields) {
                \core_courseformat\formatactions::section($course)->update(
                    get_fast_modinfo($course->id)->get_section_info($number, MUST_EXIST),
                    $fields
                );
            }
            $final = $number;
            if ($moveto !== null) {
                if (!\local_aiintegration\compat::move_section($course, $number, $moveto)) {
                    throw new tool_exception('move_failed', 'Moodle did not move the section.');
                }
                rebuild_course_cache($course->id, true);
                $final = $moveto;
            }
            return (new tool_result(['section' => helper::section_entry((int) $course->id, $final)]))
                ->with_target($context, (int) $course->id, 'course_section', $sectionid);
        });
    }
}
