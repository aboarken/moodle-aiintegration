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

namespace local_aiintegration\tools\modules;

use local_aiintegration\execution\tool_exception;
use local_aiintegration\tools\content;

/**
 * Glossaries. Entries are added with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class glossary extends handler {
    #[\Override]
    public function type(): string {
        return 'glossary';
    }

    #[\Override]
    public function display_name(): string {
        return 'glossary';
    }

    #[\Override]
    public function purpose(): string {
        return 'A glossary is a list of terms and their definitions that participants can browse and search. The new '
            . 'glossary is empty: add entries with moodle_add_glossary_entry.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function supports_update(): bool {
        return false;
    }

    #[\Override]
    public function settings_schema(): array {
        return [
            'students_can_add_entries_without_approval' => ['type' => 'boolean',
                'description' => 'True (default) to publish entries by students at once; false to hold them for approval.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        return [
            'globalglossary' => 0, 'mainglossary' => 0, 'allowduplicatedentries' => (int) ($CFG->glossary_dupentries ?? 0),
            'allowcomments' => (int) ($CFG->glossary_allowcomments ?? 0),
            'usedynalink' => (int) ($CFG->glossary_linkbydefault ?? 1),
            'displayformat' => 'dictionary', 'approvaldisplayformat' => 'default',
            'entbypage' => !empty($CFG->glossary_entbypage) ? (int) $CFG->glossary_entbypage : 10, 'showalphabet' => 1,
            'showall' => 1, 'showspecial' => 1, 'allowprintview' => 1, 'rsstype' => 0, 'rssarticles' => 0, 'grade' => 100,
            'assessed' => 0, 'editalways' => 0,
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        return [['defaultapproval' => (int) ($settings['students_can_add_entries_without_approval'] ?? true)], null];
    }
}
