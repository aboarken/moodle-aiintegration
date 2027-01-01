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

namespace local_aiintegration\auth;

/**
 * Thrown when a request cannot be authenticated.
 *
 * The reason is for the audit log only. It is never sent to the caller, who must not be able to tell
 * an unknown token from an expired or revoked one.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auth_exception extends \Exception {
    /** @var string Internal reason code. */
    public string $reason;

    /** @var \stdClass|null The token record, when the token was recognised. */
    public ?\stdClass $token;

    /**
     * Constructor.
     *
     * @param string $reason Internal reason code.
     * @param \stdClass|null $token The token record, when the token was recognised.
     */
    public function __construct(string $reason, ?\stdClass $token = null) {
        parent::__construct('Authentication failed');
        $this->reason = $reason;
        $this->token = $token;
    }
}
