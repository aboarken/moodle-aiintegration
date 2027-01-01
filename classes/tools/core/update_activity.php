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
 * Tool: change an existing activity or resource.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_activity extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_activity';
    }

    #[\Override]
    public function title(): string {
        return 'Update activity';
    }

    #[\Override]
    public function description(): string {
        return 'Changes an existing activity or resource, identified by its course module id (cmid): its name, its '
            . 'description, whether students can see it, and, for pages, URLs, text and media areas, files, folders, '
            . 'assignments and forums, the type-specific settings accepted by the matching moodle_create_ tool (pass them '
            . 'in "settings", for example {"due_date": "2027-03-01T23:59:00Z"} for an assignment). Only the values given '
            . 'are changed. For other activity types only name, description and visibility can be changed. Requires '
            . 'permission to edit activities in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'content';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:manageactivities'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the activity.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'New name.'],
            ] + content::text_arguments('description', 'New description.') + [
                'visible' => ['type' => 'boolean', 'description' => 'True to show it to students, false to hide it.'],
                'settings' => ['type' => 'object',
                    'description' => 'Type-specific settings to change, named as in the matching moodle_create_ tool.'],
            ],
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['activity' => helper::activity_schema()], 'required' => ['activity']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['cmid']);
        engine::require_capability('moodle/course:manageactivities', $context, 'edit activities');

        $handler = handlers::for_type($cm->modname);
        $settings = $arguments['settings'] ?? [];
        $changes = [];
        $data = [];
        $before = null;
        $name = null;
        if ($settings || isset($arguments['description'])) {
            if (!$handler || !$handler->supports_update()) {
                throw new tool_exception('settings_not_supported', 'The description and the type-specific settings of "'
                    . $cm->modname . '" activities cannot be changed through this tool. Only name and visibility can.');
            }
            $settings = schema_validator::validate($settings, ['type' => 'object',
                'properties' => array_map(fn($schema) => array_diff_key($schema, ['default' => 1]), $handler->settings_schema()),
                'additionalProperties' => false], 'arguments.settings');
            [$data, $before] = $handler->prepare($settings, false, $context);
            if ($settings) {
                $changes['settings'] = $handler->describe($settings);
            }
        }
        if ((isset($arguments['name']) || isset($arguments['description'])) && $handler && !$handler->has_name()) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: a text and media area has no name or '
                . 'description. Change its text with settings: {"text": "..."}.');
        }
        if (isset($arguments['name'])) {
            $name = content::name($arguments['name']);
            $changes['name'] = $name;
        }
        if (isset($arguments['description'])) {
            $data['intro'] = content::to_html($arguments['description'], $arguments['description_format']);
            $data['introformat'] = FORMAT_HTML;
            $changes['description'] = '[' . \core_text::strlen($arguments['description']) . ' characters]';
        }
        $visible = null;
        if (isset($arguments['visible']) && (bool) $arguments['visible'] !== (bool) $cm->visible) {
            engine::require_capability('moodle/course:activityvisibility', $context, 'show or hide activities');
            $visible = (int) $arguments['visible'];
            $changes['visible_to_students'] = (bool) $arguments['visible'];
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: nothing to change. Give at least one of name, '
                . 'description, visible or settings with a value that differs from the current one.');
        }

        $preview = [
            'action' => 'Change the ' . $cm->modname . ' "' . helper::plain_string($cm->name, $context) . '" in the course "'
                . helper::plain_string($course->fullname, \context_course::instance($course->id)) . '".',
            'cmid' => (int) $cm->id,
            'changes' => $changes,
        ];
        $cmid = (int) $cm->id;
        $full = $settings || isset($arguments['description']);
        return new plan($preview, function () use ($cmid, $course, $context, $data, $before, $handler, $name, $visible, $full) {
            global $CFG;
            require_once($CFG->dirroot . '/course/modlib.php');
            require_once($CFG->libdir . '/filelib.php');

            if ($full) {
                // Settings and descriptions go through Moodle's module update, which expects the complete
                // settings form. The handler supplies whatever the form would have sent unchanged.
                $record = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
                [$record, , , $info] = get_moduleinfo_data($record, $course);
                foreach ($data as $field => $value) {
                    $info->$field = $value;
                }
                if ($name !== null) {
                    $info->name = $name;
                }
                $handler->complete_for_update($info, $context);
                if (plugin_supports('mod', $info->modulename, FEATURE_MOD_INTRO, true)) {
                    // Files embedded in the current description are carried over through a draft area.
                    $draftid = 0;
                    $current = file_prepare_draft_area(
                        $draftid,
                        $context->id,
                        'mod_' . $info->modulename,
                        'intro',
                        0,
                        ['subdirs' => true],
                        $info->intro ?? ''
                    );
                    $info->introeditor = [
                        'text' => array_key_exists('intro', $data) ? $data['intro'] : $current,
                        'format' => $info->introformat ?? FORMAT_HTML,
                        'itemid' => $draftid,
                    ];
                }
                if ($before) {
                    $before($info);
                }
                update_moduleinfo($record, $info, $course);
            } else if ($name !== null) {
                // Renaming alone uses the dedicated action, which touches nothing else. Works for every type.
                \core_courseformat\formatactions::cm($course)->rename($cmid, $name);
            }
            if ($visible !== null) {
                \core_courseformat\formatactions::cm($course)->set_visibility($cmid, $visible);
            }
            $activity = helper::activity_entry((int) $course->id, $cmid);
            return (new tool_result(['activity' => $activity]))
                ->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
