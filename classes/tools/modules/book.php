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
 * Books. Chapters are added with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book extends handler {
    #[\Override]
    public function type(): string {
        return 'book';
    }

    #[\Override]
    public function display_name(): string {
        return 'book';
    }

    #[\Override]
    public function purpose(): string {
        return 'A book is a multi-page resource with chapters and a table of contents. The new book is empty: add '
            . 'chapters with moodle_add_book_chapter.';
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
        return [];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/book/locallib.php');
        return ['numbering' => BOOK_NUM_NUMBERS, 'navstyle' => 1, 'customtitles' => 0];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        return [[], null];
    }
}
