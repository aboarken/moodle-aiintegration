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
 * Tool: add an entry to a database activity.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_database_entry extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_database_entry';
    }

    #[\Override]
    public function title(): string {
        return 'Add an entry to a database';
    }

    #[\Override]
    public function description(): string {
        return 'Adds one entry to a Database activity, in the current user\'s name. Give "values" as an object whose '
            . 'keys are the field names: text for text, textarea, url, menu and radiobutton fields; a number for number '
            . 'fields; a date such as 2030-05-17 for date fields; a list of options for checkbox and multimenu fields. '
            . 'Fields left out stay empty, unless they are required. Whether the entry needs approval, and how many '
            . 'entries one person may add, follows the database\'s settings. File, picture and location fields cannot '
            . 'be filled here. Requires permission to add entries.';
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
        return ['mod/data:writeentry'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'database_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the database.'],
                'values' => [
                    'type' => 'object',
                    'description' => 'Field name to value.',
                    'additionalProperties' => [
                        'type' => ['string', 'number', 'array'],
                        'maxLength' => 20000,
                        'maxItems' => 50,
                        'items' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
            ],
            'required' => ['database_cmid', 'values'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'entry_id' => ['type' => 'integer'],
                'database_cmid' => ['type' => 'integer'],
                'approved' => ['type' => 'boolean', 'description' => 'False when the entry waits for a teacher\'s approval.'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['entry_id', 'database_cmid', 'approved', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/data/lib.php');

        [$data, $cm, $course, $context] = activities::resolve(
            (int) $arguments['database_cmid'],
            'data',
            'a database',
            'mod/data:writeentry',
            'add entries to this database'
        );
        $fields = [];
        foreach ($DB->get_records('data_fields', ['dataid' => $data->id], 'id') as $field) {
            $fields[$field->name] = $field;
        }
        if (!$fields) {
            throw new tool_exception('no_fields', 'This database has no fields yet. Define them with moodle_add_database_field.');
        }
        $values = (array) $arguments['values'];
        if (!$values) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: values must name at least one field.');
        }

        // Translate to the per-field form values the Database module's web service function takes.
        $submission = [];
        $summary = [];
        $add = function (\stdClass $field, string $subfield, $value) use (&$submission) {
            $submission[] = ['fieldid' => (int) $field->id, 'subfield' => $subfield, 'value' => json_encode($value)];
        };
        foreach ($values as $name => $value) {
            $field = $fields[$name] ?? null;
            if (!$field) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: this database has no field "'
                    . clean_param((string) $name, PARAM_TEXT) . '". Its fields are: ' . implode(', ', array_keys($fields)) . '.');
            }
            $invalid = new tool_exception('invalid_arguments', 'Invalid arguments: the value for "' . $name
                . '" does not fit a ' . $field->type . ' field.');
            $options = array_values(array_filter(array_map('trim', explode("\n", (string) $field->param1)), 'strlen'));
            switch ($field->type) {
                case 'text':
                    if (is_array($value)) {
                        throw $invalid;
                    }
                    $add($field, '', trim(clean_param((string) $value, PARAM_TEXT)));
                    break;
                case 'url':
                    $link = is_array($value) ? '' : clean_param(trim((string) $value), PARAM_URL);
                    if ($link === '' || !preg_match('#^https?://#i', $link)) {
                        throw $invalid;
                    }
                    // The URL field stores the link in its first part; the second is an optional link text.
                    $add($field, '0', $link);
                    break;
                case 'textarea':
                    if (is_array($value)) {
                        throw $invalid;
                    }
                    $add($field, '', content::to_html((string) $value, 'plain'));
                    $add($field, 'content1', (string) FORMAT_HTML);
                    break;
                case 'number':
                    if (!is_numeric($value)) {
                        throw $invalid;
                    }
                    $add($field, '', (string) $value);
                    break;
                case 'date':
                    $time = is_string($value) ? strtotime($value . ' UTC') : false;
                    if ($time === false) {
                        throw $invalid;
                    }
                    $add($field, 'day', (int) gmdate('j', $time));
                    $add($field, 'month', (int) gmdate('n', $time));
                    $add($field, 'year', (int) gmdate('Y', $time));
                    break;
                case 'menu':
                case 'radiobutton':
                    if (is_array($value) || !in_array((string) $value, $options, true)) {
                        throw new tool_exception('invalid_arguments', 'Invalid arguments: "' . $name . '" must be one of: '
                            . implode(', ', $options) . '.');
                    }
                    $add($field, '', (string) $value);
                    break;
                case 'checkbox':
                case 'multimenu':
                    $chosen = is_array($value) ? array_values($value) : [$value];
                    if (array_filter($chosen, fn($item) => !is_scalar($item))) {
                        throw $invalid;
                    }
                    $chosen = array_map('strval', $chosen);
                    if (array_diff($chosen, $options)) {
                        throw new tool_exception('invalid_arguments', 'Invalid arguments: "' . $name . '" takes a list of: '
                            . implode(', ', $options) . '.');
                    }
                    $add($field, '', $chosen);
                    break;
                default:
                    throw new tool_exception('field_not_supported', 'The field "' . $name . '" is a ' . $field->type
                        . ' field, which cannot be filled through this tool.');
            }
            $summary[$name] = is_array($value) ? implode(', ', $value) : \core_text::substr((string) $value, 0, 200);
        }

        $preview = [
            'action' => 'Add an entry, in your name, to the database "' . helper::plain_string($cm->name, $context) . '".',
            'values' => $summary,
        ];
        $cmid = (int) $cm->id;
        $dataid = (int) $data->id;
        return new plan($preview, function () use ($submission, $dataid, $cmid, $course, $context) {
            global $DB;

            try {
                // The Database module's own web service function: it checks access, limits and required fields.
                $result = \mod_data_external::add_entry($dataid, 0, $submission);
            } catch (\moodle_exception $e) {
                throw new tool_exception('entry_not_added', 'The database refused the entry (' . $e->errorcode . ').', 'denied');
            }
            if (empty($result['newentryid'])) {
                $reasons = array_merge(
                    array_map(
                        fn($note) => $note['fieldname'] . ': ' . strip_tags($note['notification']),
                        $result['fieldnotifications'] ?? []
                    ),
                    array_map('strip_tags', $result['generalnotifications'] ?? [])
                );
                throw new tool_exception('entry_not_added', 'The database did not accept the entry. ' . implode(' ', $reasons));
            }
            $id = (int) $result['newentryid'];
            return (new tool_result([
                'entry_id' => $id,
                'database_cmid' => $cmid,
                'approved' => (bool) $DB->get_field('data_records', 'approved', ['id' => $id]),
                'url' => (new \moodle_url('/mod/data/view.php', ['d' => $dataid, 'rid' => $id]))->out(false),
            ]))->with_target($context, (int) $course->id, 'data_record', $id);
        });
    }
}
