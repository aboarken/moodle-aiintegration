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

namespace local_aiintegration\execution;

/**
 * A failure of a tool call that is safe to report to the AI client.
 *
 * The message is written by developers and must never contain stack traces, SQL, paths or data the
 * caller is not allowed to see.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_exception extends \Exception {
    /** @var string Stable machine-readable error code. */
    public string $errorcode;

    /** @var string Audit status: error or denied. */
    public string $status;

    /**
     * Constructor.
     *
     * @param string $errorcode Stable machine-readable error code.
     * @param string $message Actionable message for the AI model.
     * @param string $status Audit status: error or denied.
     */
    public function __construct(string $errorcode, string $message, string $status = 'error') {
        parent::__construct($message);
        $this->errorcode = $errorcode;
        $this->status = $status;
    }
}
