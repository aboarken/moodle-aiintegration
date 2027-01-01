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

namespace local_aiintegration\event;

/**
 * Event fired when an AI assistant runs a tool on behalf of a user.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_executed extends \core\event\base {
    /**
     * Initialise the event.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:tool_executed', 'local_aiintegration');
    }

    /**
     * Non-localised description for the logs.
     *
     * @return string
     */
    public function get_description() {
        $tool = s($this->other['toolname'] ?? '');
        $status = s($this->other['status'] ?? '');
        return "An AI assistant acting for the user with id '{$this->userid}' called the tool '{$tool}' " .
            "with the result '{$status}'.";
    }

    /**
     * Check the event data.
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['toolname'])) {
            throw new \coding_exception('The \'toolname\' value must be set in other.');
        }
    }
}
