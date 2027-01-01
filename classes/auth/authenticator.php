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

use local_aiintegration\config;
use local_aiintegration\mcp\http_request;
use local_aiintegration\permission\engine;
use local_aiintegration\token\manager;

/**
 * Authenticates a request and makes it run as the owner of the token.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class authenticator {
    /**
     * Authenticate a request. Every check is repeated on every request; nothing is cached.
     *
     * On success the global user is the token's owner for the rest of the request.
     *
     * @param http_request $request The request.
     * @return identity
     * @throws auth_exception When the request must be rejected.
     */
    public static function authenticate(http_request $request): identity {
        global $DB, $CFG;

        $header = $request->header('authorization');
        if ($header === null || $header === '') {
            throw new auth_exception('missing');
        }
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            throw new auth_exception('malformed');
        }
        $token = manager::find($matches[1]);
        if (!$token) {
            throw new auth_exception('unknown');
        }
        $status = manager::status($token);
        if ($status !== 'active') {
            throw new auth_exception($status, $token);
        }

        $sitelist = config::get_list('ipallowlist');
        if ($sitelist !== '' && !address_in_subnet($request->ip, $sitelist)) {
            throw new auth_exception('ip_site', $token);
        }
        if (!empty($token->iprestriction) && !address_in_subnet($request->ip, $token->iprestriction)) {
            throw new auth_exception('ip_token', $token);
        }

        $user = $DB->get_record('user', ['id' => $token->userid, 'mnethostid' => $CFG->mnet_localhost_id]);
        if (!$user) {
            throw new auth_exception('nouser', $token);
        }
        $reason = engine::reason_user_cannot_use($user);
        if ($reason !== null) {
            throw new auth_exception('user_' . $reason, $token);
        }
        if (!empty($CFG->maintenance_enabled) && !is_siteadmin($user)) {
            throw new auth_exception('maintenance', $token);
        }
        if (get_user_preferences('auth_forcepasswordchange', false, $user)) {
            throw new auth_exception('passwordchange', $token);
        }
        if (user_not_fully_set_up($user, false)) {
            throw new auth_exception('profileincomplete', $token);
        }
        if (!is_siteadmin($user) && empty($user->policyagreed)) {
            $policies = new \core_privacy\local\sitepolicy\manager();
            if ($policies->is_defined()) {
                throw new auth_exception('policy', $token);
            }
        }

        // Run the rest of the request as the owner, the same way Moodle's web service layer does.
        enrol_check_plugins($user, false);
        \core\session\manager::set_user($user);
        set_login_session_preferences();

        return new identity($user, $token, $request->ip);
    }
}
