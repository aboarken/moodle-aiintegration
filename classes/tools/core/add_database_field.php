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
use local_aiintegration\tools\activities;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: add a field to a database activity.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_database_field extends write_tool {
    /** @var string[] Field types that take a list of options. */
    public const CHOICE_TYPES = ['menu', 'radiobutton', 'checkbox', 'multimenu'];

    /** @var string[] Field types this tool can create. */
    public const TYPES = ['text', 'textarea', 'number', 'date', 'url', 'menu', 'radiobutton', 'checkbox', 'multimenu'];

    #[\Override]
    public function name(): string {
        return 'moodle_add_database_field';
    }

    #[\Override]
    public function title(): string {
        return 'Add a field to a database';
    }

    #[\Override]
    public function description(): string {
        return 'Defines one field of a Database activity, which every entry will then have: text (one line), textarea '
            . '(several lines), number, date, url, menu (a dropdown, one choice), radiobutton (one choice), checkbox '
            . '(several choices) or multimenu (several choices). Give "options" for the four choice types. Moodle '
            . 'builds the entry form and the list and single views from the fields. File, picture and location fields, '
            . 'custom templates, and editing or removing fields are done in Moodle. Requires permission to manage the '
            . 'database\'s templates.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/data:managetemplates'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'database_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the database.'],
                'type' => ['type' => 'string', 'enum' => self::TYPES],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100,
                    'description' => 'Field name, unique within the database. Letters, digits, spaces and simple punctuation.'],
                'description' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional plain-text description.'],
                'required' => ['type' => 'boolean', 'default' => false, 'description' => 'Whether every entry must fill it in.'],
                'options' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 50,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'description' => 'For menu, radiobutton, checkbox and multimenu: the choices.'],
            ],
            'required' => ['database_cmid', 'type', 'name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'field_id' => ['type' => 'integer'],
                'database_cmid' => ['type' => 'integer'],
                'fields_in_database' => ['type' => 'array', 'items' => ['type' => 'string'],
                    'description' => 'Names of all fields now.'],
            ],
            'required' => ['field_id', 'database_cmid', 'fields_in_database'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/mod/data/lib.php');

        [$data, $cm, $course, $context] = activities::resolve(
            (int) $arguments['database_cmid'],
            'data',
            'a database',
            'mod/data:managetemplates',
            'define the fields of this database'
        );
        $type = $arguments['type'];
        $name = trim(clean_param($arguments['name'], PARAM_TEXT));
        // Field names become placeholders such as [[Name]] in the templates, so Moodle restricts their characters.
        if ($name === '' || !preg_match('/^[\p{L}\p{N} _.,:;?!()\'-]+$/u', $name)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: name may only contain letters, digits, spaces '
                . 'and simple punctuation.');
        }
        if (data_fieldname_exists($name, $data->id)) {
            throw new tool_exception('field_exists', 'This database already has a field named "' . $name . '".');
        }
        $options = [];
        if (in_array($type, self::CHOICE_TYPES, true)) {
            foreach ($arguments['options'] ?? [] as $option) {
                $option = trim(clean_param($option, PARAM_TEXT));
                if ($option === '' || str_contains($option, "\n") || in_array($option, $options, true)) {
                    throw new tool_exception('invalid_arguments', 'Invalid arguments: options must be different and not empty.');
                }
                $options[] = $option;
            }
            if (count($options) < 2) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a ' . $type . ' field needs "options".');
            }
        }
        // The values Moodle's own field form submits; param1 to param5 are how each field type stores its settings.
        $field = (object) [
            'dataid' => $data->id,
            'type' => $type,
            'name' => $name,
            'description' => trim(clean_param($arguments['description'] ?? '', PARAM_TEXT)),
            'required' => (int) $arguments['required'],
            'param1' => $options ? implode("\n", $options) : (in_array($type, ['text', 'url'], true) ? 1 : ''),
            'param2' => $type === 'textarea' ? 60 : '',
            'param3' => $type === 'textarea' ? 10 : '',
            'param4' => $type === 'textarea' ? FORMAT_HTML : '',
            'param5' => $type === 'textarea' ? 0 : '',
        ];
        $preview = [
            'action' => 'Add the ' . $type . ' field "' . $name . '" to the database "'
                . helper::plain_string($cm->name, $context) . '".',
        ] + ($options ? ['options' => $options] : []);
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($field, $data, $cmid, $course, $context) {
            global $DB;

            // The field type class stores the field, as it does for Moodle's own field form.
            $instance = data_get_field($field, $data);
            $instance->insert_field();
            $id = (int) $instance->field->id;
            if (!$id) {
                throw new tool_exception('field_not_added', 'Moodle did not add the field.');
            }
            return (new tool_result([
                'field_id' => $id,
                'database_cmid' => $cmid,
                'fields_in_database' => array_values($DB->get_fieldset_select(
                    'data_fields',
                    'name',
                    'dataid = ? ORDER BY id',
                    [$data->id]
                )),
            ]))->with_target($context, (int) $course->id, 'data_field', $id);
        });
    }
}
