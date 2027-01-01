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
use local_aiintegration\execution\schema_validator;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;
use local_aiintegration\tools\modules\handler;
use local_aiintegration\tools\modules\handlers;

/**
 * Base of the tools that create an activity or resource of one type.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class create_activity extends write_tool {
    /**
     * The handler of the activity type this tool creates.
     *
     * @return handler
     */
    abstract protected function handler(): handler;

    #[\Override]
    public function name(): string {
        $names = ['resource' => 'file', 'assign' => 'assignment', 'data' => 'database', 'h5pactivity' => 'h5p'];
        $type = $this->handler()->type();
        return 'moodle_create_' . ($names[$type] ?? $type);
    }

    #[\Override]
    public function title(): string {
        return 'Create ' . $this->handler()->display_name();
    }

    #[\Override]
    public function description(): string {
        $handler = $this->handler();
        return 'Creates a new ' . $handler->display_name() . ' in a section of a course. ' . $handler->purpose() . ' Requires '
            . 'permission to add this kind of item to the course. Settings not listed here get the site defaults and can '
            . 'be changed later in Moodle. Returns the new item with its course module id (cmid) and URL.';
    }

    #[\Override]
    public function toolset(): string {
        return $this->handler()->toolset();
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:manageactivities'];
    }

    #[\Override]
    public function input_schema(): array {
        $handler = $this->handler();
        $properties = [
            'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
            'section_number' => ['type' => 'integer', 'minimum' => 0, 'default' => 0,
                'description' => 'Number of the section to add it to, as returned by moodle_get_course_contents. '
                    . '0 is the general section at the top.'],
        ];
        $required = ['course_id'];
        if ($handler->has_name()) {
            $properties['name'] = ['type' => 'string', 'minLength' => 1, 'maxLength' => 255,
                'description' => 'Name shown in the course.'];
            $properties += content::text_arguments('description', 'Optional description or instructions.');
            $required[] = 'name';
        }
        $properties += $handler->settings_schema();
        $properties['visible'] = ['type' => 'boolean', 'default' => true,
            'description' => 'False to create it hidden from students.'];
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_merge($required, $handler->required_settings()),
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['activity' => helper::activity_schema()], 'required' => ['activity']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');

        $handler = $this->handler();
        $type = $handler->type();
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:manageactivities', $context, 'add activities');
        $module = $DB->get_record('modules', ['name' => $type, 'visible' => 1]);
        if (!$module) {
            throw new tool_exception('activity_type_unavailable', 'This kind of activity is not available on this site.');
        }
        if (!course_allowed_module($course, $type)) {
            throw new tool_exception('permission_denied', 'You do not have permission to add this kind of item here.', 'denied');
        }
        $sectionnumber = (int) $arguments['section_number'];
        if (!get_fast_modinfo($course)->get_section_info($sectionnumber)) {
            throw new tool_exception('section_not_found', 'This course has no section number ' . $sectionnumber
                . '. Use moodle_get_course_contents to see its sections.');
        }
        $visible = (bool) $arguments['visible'];
        if (!$visible) {
            engine::require_capability('moodle/course:activityvisibility', $context, 'hide activities');
        }

        $settings = array_intersect_key($arguments, $handler->settings_schema());
        [$data, $before] = $handler->prepare($settings, true, $context);
        $name = '';
        if ($handler->has_name()) {
            $name = content::name($arguments['name']);
            $data['name'] = $name;
            $data['intro'] = content::to_html($arguments['description'] ?? '', $arguments['description_format']);
            $data['introformat'] = FORMAT_HTML;
        }

        $coursename = helper::plain_string($course->fullname, $context);
        $preview = [
            'action' => 'Create a new ' . $handler->display_name() . ($name !== '' ? ' named "' . $name . '"' : '') . ' in section '
                . $sectionnumber . ' of the course "' . $coursename . '".',
            'course_id' => (int) $course->id,
            'visible_to_students' => $visible,
            'settings' => $handler->describe($settings) ?: new \stdClass(),
        ];
        return new plan($preview, function () use ($course, $context, $module, $handler, $data, $before, $sectionnumber, $visible) {
            global $CFG;
            require_once($CFG->dirroot . '/course/modlib.php');

            // The common settings, as Moodle's own module form would submit them.
            $info = (object) ($data + $handler->defaults() + [
                'modulename' => $handler->type(),
                'module' => $module->id,
                'course' => $course->id,
                'section' => $sectionnumber,
                'visible' => (int) $visible,
                'visibleoncoursepage' => 1,
                'cmidnumber' => '',
                'groupmode' => 0,
                'groupingid' => 0,
                'availability' => null,
                'completion' => 0,
                'completionview' => 0,
                'completionexpected' => 0,
                'completionpassgrade' => 0,
                'showdescription' => 0,
                'intro' => '',
                'introformat' => FORMAT_HTML,
            ]);
            if ($before) {
                $before($info);
            }
            $created = add_moduleinfo($info, $course);
            try {
                $handler->after_create((int) $created->coursemodule, $info);
            } catch (tool_exception $e) {
                // Not usable after all: take it away again rather than leave a broken activity behind.
                \local_aiintegration\compat::delete_module($course, (int) $created->coursemodule, false);
                throw $e;
            }
            // Read the result back from Moodle, so that success means the item really exists.
            $activity = helper::activity_entry((int) $course->id, (int) $created->coursemodule);
            return (new tool_result(['activity' => $activity]))
                ->with_target(
                    \context_module::instance($created->coursemodule),
                    (int) $course->id,
                    'course_module',
                    (int) $created->coursemodule
                );
        });
    }
}
