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

namespace local_aiintegration\task;

/**
 * Scheduled task that removes old tokens and audit records.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:cleanup', 'local_aiintegration');
    }

    /**
     * Run the task.
     */
    public function execute() {
        $tokens = \local_aiintegration\token\manager::cleanup();
        $audit = \local_aiintegration\audit\logger::cleanup();
        $clients = \local_aiintegration\oauth\client_registry::cleanup();
        \local_aiintegration\execution\confirmation::cleanup();
        \local_aiintegration\job\manager::cleanup();
        mtrace("local_aiintegration: deleted {$tokens} old tokens and {$audit} old audit records.");
        mtrace("local_aiintegration: deleted {$clients} unused OAuth clients.");
    }
}
