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

namespace local_aiexample\aiintegration;

/**
 * Example adapter: offers the course notes of this plugin to AI assistants.
 *
 * This is everything a plugin needs to be discovered by the AI integration: a class called adapter in the
 * plugin's aiintegration namespace. The tools it returns stay hidden until an administrator approves them
 * in the AI Plugin and Tool Manager.
 *
 * @package    local_aiexample
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class adapter extends \local_aiintegration\adapter\adapter {
    #[\Override]
    public function component(): string {
        // The plugin this adapter integrates. Here it is the plugin itself; an adapter shipped separately
        // would name the plugin it was written for, for example mod_attendance.
        return 'local_aiexample';
    }

    #[\Override]
    public function supported_versions(): array {
        // Lowest and highest version of that plugin this adapter was written and tested for. Outside this range
        // the tools are switched off and the administrators are told.
        return [2027010100, null];
    }

    #[\Override]
    public function tools(): array {
        return [new list_notes(), new add_note(), new delete_note()];
    }

    #[\Override]
    public function self_test(): array {
        global $DB;
        return $DB->get_manager()->table_exists('local_aiexample_note') ? [] : ['The notes table is missing.'];
    }
}
