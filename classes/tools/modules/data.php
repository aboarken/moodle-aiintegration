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
 * Database activities. Fields and entries are added with separate tools.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data extends handler {
    #[\Override]
    public function type(): string {
        return 'data';
    }

    #[\Override]
    public function display_name(): string {
        return 'database';
    }

    #[\Override]
    public function purpose(): string {
        return 'A database activity is a collection of entries that participants build together, each entry made of '
            . 'the fields the teacher defines. The new database has no fields: define them with '
            . 'moodle_add_database_field, then entries can be added with moodle_add_database_entry. Its settings and '
            . 'templates cannot be changed through these tools afterwards, only in Moodle.';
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
            'approval_required' => ['type' => 'boolean', 'description' => 'Whether a teacher must approve entries before '
                . 'others see them. Default false.'],
            'allow_comments' => ['type' => 'boolean', 'description' => 'Whether participants may comment on entries. '
                . 'Default false.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        return ['assessed' => 0, 'scale' => 0, 'manageapproved' => 1, 'requiredentries' => 0, 'requiredentriestoview' => 0,
            'maxentries' => 0, 'timeavailablefrom' => 0, 'timeavailableto' => 0, 'timeviewfrom' => 0, 'timeviewto' => 0];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        return [[
            'approval' => (int) ($settings['approval_required'] ?? false),
            'comments' => (int) ($settings['allow_comments'] ?? false),
        ], null];
    }
}
