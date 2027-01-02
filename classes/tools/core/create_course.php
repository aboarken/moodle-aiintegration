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
 * Tool: create a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_course extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_course';
    }

    #[\Override]
    public function title(): string {
        return 'Create course';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a new, empty course in a course category. Requires permission to create courses in that '
            . 'category (use moodle_list_categories to find the category id). The short name must be unique on the site. '
            . 'The course is created hidden from students unless visible is true and the user may show courses. If the '
            . 'site is set up that way, the creator is enrolled in the new course as Moodle does for manually created '
            . 'courses. Returns the new course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function required_capabilities(): array {
        return [];
    }

    #[\Override]
    public function is_listed_for(identity $identity): bool {
        // The capability is held in category contexts, which the generic check does not look at.
        return (bool) \core_course_category::make_categories_list('moodle/course:create');
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'full_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254,
                    'description' => 'Full name of the course.'],
                'short_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100,
                    'description' => 'Short name, unique on the site, for example BIO101-2027.'],
                'category_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the category to create it in.'],
            ] + content::text_arguments('summary', 'Optional course summary.') + [
                'format' => ['type' => 'string', 'enum' => ['topics', 'weeks', 'social'], 'default' => 'topics',
                    'description' => 'topics: sections by topic. weeks: one section per week from the start date.'],
                'number_of_sections' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 52, 'default' => 4,
                    'description' => 'How many sections to create besides the general one.'],
                'start_date' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Course start, ISO 8601. Defaults to today.'],
                'end_date' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Optional course end, ISO 8601.'],
                'visible' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to make it visible to students at once.'],
            ],
            'required' => ['full_name', 'short_name', 'category_id'],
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

        $category = \core_course_category::get((int) $arguments['category_id'], IGNORE_MISSING);
        if (!$category) {
            throw new tool_exception('category_not_accessible', 'Category ' . (int) $arguments['category_id']
                . ' does not exist or you do not have access to it.', 'denied');
        }
        $context = $category->get_context();
        engine::require_capability('moodle/course:create', $context, 'create courses');
        $visible = (bool) $arguments['visible'];
        if ($visible) {
            engine::require_capability('moodle/course:visibility', $context, 'make courses visible');
        }
        $fullname = content::name($arguments['full_name'], 'full_name');
        $shortname = content::name($arguments['short_name'], 'short_name');
        if ($DB->record_exists('course', ['shortname' => $shortname])) {
            throw new tool_exception('short_name_taken', 'The short name "' . $shortname . '" is already used by another '
                . 'course. Choose a different one.');
        }
        $start = isset($arguments['start_date']) ? content::date($arguments['start_date'], 'start_date')
            : usergetmidnight(time());
        $end = content::date($arguments['end_date'] ?? null, 'end_date');
        if ($end && $end <= $start) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: end_date must be later than start_date.');
        }
        if (
            !in_array($arguments['format'], array_keys(\core_component::get_plugin_list('format')), true)
                || !get_config('format_' . $arguments['format'], 'version')
                || (class_exists('\core\plugininfo\format') && !\core\plugininfo\format::get_enabled_plugin($arguments['format']))
        ) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: this course format is not enabled on the site.');
        }
        $data = (object) [
            'fullname' => $fullname,
            'shortname' => $shortname,
            'category' => $category->id,
            'summary' => content::to_html($arguments['summary'] ?? '', $arguments['summary_format']),
            'summaryformat' => FORMAT_HTML,
            'format' => $arguments['format'],
            'numsections' => (int) $arguments['number_of_sections'],
            'startdate' => $start,
            'enddate' => $end,
            'visible' => (int) $visible,
        ];
        $preview = [
            'action' => 'Create a new course "' . $fullname . '" (' . $shortname . ') in the category "'
                . helper::plain_string($category->name, $context) . '".',
            'visible_to_students' => $visible,
            'sections' => $data->numsections,
            'start_date' => helper::iso_date($start),
        ];
        return new plan($preview, function () use ($data) {
            global $CFG, $DB, $USER;
            require_once($CFG->dirroot . '/course/lib.php');

            $course = create_course($data);
            $context = \context_course::instance($course->id);
            // As Moodle's own course creation page does: give the creator a role in the new course when they
            // would otherwise have no way into it.
            if (
                !empty($CFG->creatornewroleid) && !is_viewing($context, null, 'moodle/role:assign')
                    && !is_enrolled($context, null, 'moodle/role:assign')
            ) {
                enrol_try_internal_enrol($course->id, $USER->id, $CFG->creatornewroleid);
            }
            return (new tool_result(['course' => helper::course_entry($DB->get_record(
                'course',
                ['id' => $course->id],
                '*',
                MUST_EXIST
            ))]))
                ->with_target($context, (int) $course->id, 'course', (int) $course->id);
        });
    }
}
