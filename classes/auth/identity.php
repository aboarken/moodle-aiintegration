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

use local_aiintegration\token\manager;

/**
 * Who a request acts as, and with which credential.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class identity {
    /** @var \stdClass Full user record. */
    public \stdClass $user;

    /** @var \stdClass Token record. */
    public \stdClass $token;

    /** @var string Source address of the request. */
    public string $ip;

    /** @var string|null Self-reported client name. Untrusted; for display only. */
    public ?string $client = null;

    /**
     * Constructor.
     *
     * @param \stdClass $user Full user record.
     * @param \stdClass $token Token record.
     * @param string $ip Source address of the request.
     */
    public function __construct(\stdClass $user, \stdClass $token, string $ip) {
        $this->user = $user;
        $this->token = $token;
        $this->ip = $ip;
    }

    /**
     * Whether the credential allows operations that change Moodle.
     *
     * @return bool
     */
    public function can_write(): bool {
        return $this->token->scope === manager::SCOPE_WRITE;
    }

    /**
     * Whether the credential is limited to particular toolsets and, if so, includes this one.
     *
     * @param string $toolset Toolset name.
     * @return bool
     */
    public function allows_toolset(string $toolset): bool {
        if ($toolset === \local_aiintegration\registry\registry::TOOLSET_CORE) {
            return true;
        }
        $allowed = array_filter(explode(',', (string) $this->token->toolsets));
        return !$allowed || in_array($toolset, $allowed, true);
    }
}
