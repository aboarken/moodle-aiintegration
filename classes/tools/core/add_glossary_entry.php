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
 * Tool: add an entry to a glossary.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_glossary_entry extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_glossary_entry';
    }

    #[\Override]
    public function title(): string {
        return 'Add a glossary entry';
    }

    #[\Override]
    public function description(): string {
        return 'Adds one term with its definition to a Glossary activity, in the current user\'s name, optionally with '
            . 'other words that should lead to the same entry. Whether an entry with the same term may exist twice, and '
            . 'whether the entry needs a teacher\'s approval before others see it, follows the glossary\'s settings. '
            . 'Requires permission to add entries to the glossary.';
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
        return ['mod/glossary:write'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'glossary_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the glossary.'],
                'term' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'The term being defined.'],
            ] + content::text_arguments('definition', 'The definition.') + [
                'aliases' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'minLength' => 1,
                    'maxLength' => 255],
                    'description' => 'Other words for the same term.'],
            ],
            'required' => ['glossary_cmid', 'term', 'definition'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'entry_id' => ['type' => 'integer'],
                'glossary_cmid' => ['type' => 'integer'],
                'approved' => ['type' => 'boolean', 'description' => 'False when the entry waits for a teacher\'s approval.'],
            ],
            'required' => ['entry_id', 'glossary_cmid', 'approved'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['glossary_cmid']);
        if ($cm->modname !== 'glossary') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . (int) $cm->id . ' is not a glossary.');
        }
        engine::require_capability('mod/glossary:write', $context, 'add entries to this glossary');
        $term = content::name($arguments['term'], 'term');
        $definition = content::to_html($arguments['definition'], $arguments['definition_format']);
        if ($definition === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: definition must not be empty.');
        }
        $glossary = $DB->get_record('glossary', ['id' => $cm->instance], '*', MUST_EXIST);
        if (
            !$glossary->allowduplicatedentries && $DB->record_exists_select(
                'glossary_entries',
                'glossaryid = :id AND LOWER(concept) = :concept',
                ['id' => $glossary->id, 'concept' => \core_text::strtolower($term)]
            )
        ) {
            throw new tool_exception('duplicate_entry', 'This glossary already has an entry for "' . $term . '" and does not '
                . 'allow duplicates.');
        }
        $aliases = array_values(array_unique(array_filter(array_map(
            fn($alias) => trim(clean_param($alias, PARAM_TEXT)),
            $arguments['aliases'] ?? []
        ))));
        $preview = [
            'action' => 'Add the entry "' . $term . '" to the glossary "' . helper::plain_string($cm->name, $context) . '".',
            'aliases' => $aliases,
        ];
        $cmid = (int) $cm->id;
        $glossaryid = (int) $glossary->id;
        return new plan($preview, function () use ($cmid, $glossaryid, $course, $context, $term, $definition, $aliases) {
            global $CFG, $DB;
            require_once($CFG->dirroot . '/mod/glossary/lib.php');

            // The glossary's own web service function adds the entry and performs the module's checks.
            $options = $aliases ? [['name' => 'aliases', 'value' => implode(',', $aliases)]] : [];
            try {
                $result = \mod_glossary_external::add_entry($glossaryid, $term, $definition, FORMAT_HTML, $options);
            } catch (\moodle_exception $e) {
                throw new tool_exception('entry_not_added', 'The glossary refused the entry (' . $e->errorcode . ').');
            }
            $entry = $DB->get_record('glossary_entries', ['id' => $result['entryid']], '*', MUST_EXIST);
            return (new tool_result([
                'entry_id' => (int) $entry->id,
                'glossary_cmid' => $cmid,
                'approved' => (bool) $entry->approved,
            ]))->with_target($context, (int) $course->id, 'glossary_entry', (int) $entry->id);
        });
    }
}
