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
 * An authorization error that is reported to the client by redirecting back to it.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class redirect_exception extends \Exception {
    /** @var \stdClass The request, validated at least as far as the redirect URI. */
    public \stdClass $request;

    /** @var string OAuth error code. */
    public string $error;

    /**
     * Constructor.
     *
     * @param \stdClass $request The request, validated at least as far as the redirect URI.
     * @param string $error OAuth error code.
     * @param string $description Explanation.
     */
    public function __construct(\stdClass $request, string $error, string $description) {
        parent::__construct($description);
        $this->request = $request;
        $this->error = $error;
    }

    /**
     * The URL to redirect the browser to.
     *
     * @return string
     */
    public function url(): string {
        return authorization::error_redirect($this->request, $this->error, $this->getMessage());
    }
}
