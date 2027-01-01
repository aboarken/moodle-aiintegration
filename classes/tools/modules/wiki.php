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
 * Wikis. Pages are written with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wiki extends handler {
    #[\Override]
    public function type(): string {
        return 'wiki';
    }

    #[\Override]
    public function display_name(): string {
        return 'wiki';
    }

    #[\Override]
    public function purpose(): string {
        return 'A wiki is a set of linked pages that participants write together, or that each participant writes for '
            . 'themselves. The new wiki has no pages yet: write them with moodle_save_wiki_page, starting with the first '
            . 'page. Its settings cannot be changed through these tools afterwards, only in Moodle.';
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
            'first_page_title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255,
                'description' => 'Title of the page the wiki opens with. It cannot be changed later.'],
            'mode' => ['type' => 'string', 'enum' => ['collaborative', 'individual'],
                'description' => 'collaborative (default): everyone edits the same wiki. individual: each participant has '
                    . 'their own.'],
        ];
    }

    #[\Override]
    public function required_settings(): array {
        return ['first_page_title'];
    }

    #[\Override]
    public function defaults(): array {
        return ['defaultformat' => 'html', 'forceformat' => 1];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        return [[
            'firstpagetitle' => content::name($settings['first_page_title'] ?? '', 'first_page_title'),
            'wikimode' => $settings['mode'] ?? 'collaborative',
        ], null];
    }
}
