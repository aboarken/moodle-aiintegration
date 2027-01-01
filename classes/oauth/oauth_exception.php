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

namespace local_aiintegration\oauth;

/**
 * An OAuth protocol error, reported to the client in the form the OAuth specifications define.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class oauth_exception extends \Exception {
    /** @var string OAuth error code, for example invalid_request. */
    public string $error;

    /** @var int HTTP status for endpoints that answer directly. */
    public int $status;

    /**
     * Constructor.
     *
     * @param string $error OAuth error code.
     * @param string $description Human-readable explanation, safe to show.
     * @param int $status HTTP status for endpoints that answer directly.
     */
    public function __construct(string $error, string $description, int $status = 400) {
        parent::__construct($description);
        $this->error = $error;
        $this->status = $status;
    }

    /**
     * The JSON error body.
     *
     * @return array
     */
    public function body(): array {
        return ['error' => $this->error, 'error_description' => $this->getMessage()];
    }
}
