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
 * Tool: add a section to a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_section extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_section';
    }

    #[\Override]
    public function title(): string {
        return 'Create course section';
    }

    #[\Override]
    public function description(): string {
        return 'Adds a new section (a topic or week) to a course, at the end or at a given position, optionally with a '
            . 'name and a summary. Later sections move down by one. Requires permission to edit the course settings. '
            . 'Returns the new section with its number, which is what the other tools use to refer to it.';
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
                'name' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Section name. Empty for the default name.'],
            ] + content::text_arguments('summary', 'Optional text shown at the top of the section.') + [
                'position' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Section number the new section should get. Omit to add it at the end.'],
            ],
            'required' => ['course_id'],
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
        engine::require_capability('moodle/course:update', $context, 'add sections');
        $last = max(array_keys(get_fast_modinfo($course)->get_section_info_all()));
        $position = (int) ($arguments['position'] ?? 0);
        if ($position > $last + 1) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: position can be at most ' . ($last + 1) . '.');
        }
        $limit = (int) get_config('moodlecourse', 'maxsections');
        if ($limit && $last >= $limit) {
            throw new tool_exception('section_limit', 'This course already has the maximum number of sections (' . $limit . ').');
        }
        $fields = [];
        if (isset($arguments['name']) && trim($arguments['name']) !== '') {
            $fields['name'] = content::name($arguments['name']);
        }
        if (isset($arguments['summary'])) {
            $fields['summary'] = content::to_html($arguments['summary'], $arguments['summary_format']);
            $fields['summaryformat'] = FORMAT_HTML;
        }
        $preview = [
            'action' => 'Add a new section' . (isset($fields['name']) ? ' named "' . $fields['name'] . '"' : '')
                . ' to the course "'
                . helper::plain_string($course->fullname, $context) . '"' . ($position ? ' as section ' . $position
                    : ' at the end') . '.',
            'course_id' => (int) $course->id,
        ];
        return new plan($preview, function () use ($course, $context, $position, $fields) {
            $actions = \core_courseformat\formatactions::section($course);
            $created = $actions->create($position);
            if ($fields) {
                $actions->update(get_fast_modinfo($course->id)->get_section_info($created->section, MUST_EXIST), $fields);
            }
            return (new tool_result(['section' => helper::section_entry((int) $course->id, (int) $created->section)]))
                ->with_target($context, (int) $course->id, 'course_section', (int) $created->id);
        });
    }
}
