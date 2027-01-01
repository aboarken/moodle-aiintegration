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
 * Tool: change the settings of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_course extends write_tool {
    /** @var string[] Capability needed to change each field. */
    private const FIELD_CAPABILITIES = [
        'full_name' => 'moodle/course:changefullname',
        'short_name' => 'moodle/course:changeshortname',
        'summary' => 'moodle/course:changesummary',
        'visible' => 'moodle/course:visibility',
        'category_id' => 'moodle/course:changecategory',
    ];

    #[\Override]
    public function name(): string {
        return 'moodle_update_course';
    }

    #[\Override]
    public function title(): string {
        return 'Update course';
    }

    #[\Override]
    public function description(): string {
        return 'Changes settings of an existing course: full name, short name, summary, visibility to students, start and '
            . 'end dates, or the category it is in. Only the values given are changed. Requires permission to edit the '
            . 'course settings, and a specific permission for some fields (for example to rename or to show or hide the '
            . 'course). Hiding a course makes it unavailable to its students at once.';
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
                'full_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254],
                'short_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100,
                    'description' => 'Must be unique on the site.'],
            ] + content::text_arguments('summary', 'New course summary.') + [
                'visible' => ['type' => 'boolean', 'description' => 'True to show the course to students, false to hide it.'],
                'start_date' => ['type' => 'string', 'maxLength' => 40, 'description' => 'ISO 8601.'],
                'end_date' => ['type' => ['string', 'null'], 'maxLength' => 40,
                    'description' => 'ISO 8601, or null for no end date.'],
                'category_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the category to move the course to.'],
                'format' => ['type' => 'string', 'enum' => ['topics', 'weeks', 'social'],
                    'description' => 'Course format: topics (custom sections), weeks (one section per week) or social (one '
                        . 'forum).'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['course' => helper::course_schema()], 'required' => ['course']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:update', $context, 'edit the course settings');
        foreach (self::FIELD_CAPABILITIES as $field => $capability) {
            if (array_key_exists($field, $arguments)) {
                engine::require_capability($capability, $context, 'change the ' . str_replace('_', ' ', $field)
                    . ' of this course');
            }
        }

        $data = ['id' => $course->id];
        $changes = [];
        if (isset($arguments['full_name']) && content::name($arguments['full_name'], 'full_name') !== $course->fullname) {
            $data['fullname'] = $changes['full_name'] = content::name($arguments['full_name'], 'full_name');
        }
        if (isset($arguments['short_name']) && content::name($arguments['short_name'], 'short_name') !== $course->shortname) {
            $shortname = content::name($arguments['short_name'], 'short_name');
            if (
                $DB->record_exists_select('course', 'shortname = :name AND id <> :id', ['name' => $shortname,
                'id' => $course->id])
            ) {
                throw new tool_exception('short_name_taken', 'The short name "' . $shortname
                    . '" is already used by another course.');
            }
            $data['shortname'] = $changes['short_name'] = $shortname;
        }
        if (isset($arguments['summary'])) {
            $data['summary'] = content::to_html($arguments['summary'], $arguments['summary_format']);
            $data['summaryformat'] = FORMAT_HTML;
            $changes['summary'] = '[' . \core_text::strlen($arguments['summary']) . ' characters]';
        }
        if (isset($arguments['format']) && $arguments['format'] !== $course->format) {
            if (
                !get_config('format_' . $arguments['format'], 'version')
                    || (class_exists('\core\plugininfo\format')
                        && !\core\plugininfo\format::get_enabled_plugin($arguments['format']))
            ) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: this course format is not enabled on the site.');
            }
            $data['format'] = $changes['format'] = $arguments['format'];
        }
        if (isset($arguments['visible']) && (bool) $arguments['visible'] !== (bool) $course->visible) {
            $data['visible'] = (int) $arguments['visible'];
            $changes['visible_to_students'] = (bool) $arguments['visible'];
        }
        $start = isset($arguments['start_date']) ? content::date($arguments['start_date'], 'start_date') : (int) $course->startdate;
        $end = array_key_exists('end_date', $arguments) ? content::date($arguments['end_date'], 'end_date')
            : (int) $course->enddate;
        if ($end && $end <= $start) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: end_date must be later than start_date.');
        }
        if ($start !== (int) $course->startdate) {
            $changes['start_date'] = helper::iso_date($start);
        }
        if ($end !== (int) $course->enddate) {
            $changes['end_date'] = helper::iso_date($end) ?? '(none)';
        }
        if (isset($changes['start_date']) || isset($changes['end_date'])) {
            // Moodle validates the two dates together, so both are always sent.
            $data['startdate'] = $start;
            $data['enddate'] = $end;
        }
        if (isset($arguments['category_id']) && (int) $arguments['category_id'] !== (int) $course->category) {
            $category = \core_course_category::get((int) $arguments['category_id'], IGNORE_MISSING);
            if (!$category || !has_capability('moodle/course:create', $category->get_context())) {
                throw new tool_exception('category_not_accessible', 'Category ' . (int) $arguments['category_id']
                    . ' does not exist or you may not put courses in it.', 'denied');
            }
            $data['category'] = $category->id;
            $changes['category'] = helper::plain_string($category->name, $category->get_context());
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: nothing to change. Give at least one value '
                . 'that differs from the current one.');
        }
        $preview = [
            'action' => 'Change the settings of the course "' . helper::plain_string($course->fullname, $context) . '".',
            'course_id' => (int) $course->id,
            'changes' => $changes,
        ];
        return new plan($preview, function () use ($data, $context) {
            global $CFG, $DB;
            require_once($CFG->dirroot . '/course/lib.php');

            // Read back from the database: the copy Moodle keeps for the current request is now stale.
            update_course((object) $data);
            return (new tool_result(['course' => helper::course_entry($DB->get_record(
                'course',
                ['id' => $data['id']],
                '*',
                MUST_EXIST
            ))]))
                ->with_target($context, (int) $data['id'], 'course', (int) $data['id']);
        });
    }
}
