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

namespace local_aiattendance\aiintegration;

/**
 * Adapter that offers the Attendance activity (mod_attendance) to AI assistants.
 *
 * It is shipped as a plugin of its own, so neither the AI integration nor the Attendance plugin has to know about
 * the other. It only calls public methods of the Attendance plugin's structure class, the ones its own pages use.
 *
 * @package    local_aiattendance
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class adapter extends \local_aiintegration\adapter\adapter {
    #[\Override]
    public function component(): string {
        return 'mod_attendance';
    }

    #[\Override]
    public function supported_versions(): array {
        // Tested with the releases for Moodle 4.5 (2024082405) and Moodle 5.3 (2026111201).
        return [2024082400, 2026129999];
    }

    #[\Override]
    public function tools(): array {
        return [new list_sessions(), new get_register(), new take_attendance()];
    }

    #[\Override]
    public function self_test(): array {
        global $CFG;

        $problems = [];
        if (!file_exists($CFG->dirroot . '/mod/attendance/locallib.php')) {
            return ['The Attendance activity is not installed.'];
        }
        require_once($CFG->dirroot . '/mod/attendance/locallib.php');
        foreach (['get_session_info', 'get_statuses', 'get_users', 'get_session_log', 'take_from_form_data'] as $method) {
            if (!method_exists('mod_attendance_structure', $method)) {
                $problems[] = 'The Attendance plugin no longer has the method ' . $method . '() this adapter relies on.';
            }
        }
        if (!class_exists('mod_attendance_take_page_params')) {
            $problems[] = 'The Attendance plugin no longer has the class mod_attendance_take_page_params.';
        }
        return $problems;
    }
}
