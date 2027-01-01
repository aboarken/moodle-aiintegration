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

/**
 * OAuth dynamic client registration endpoint (RFC 7591).
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('NO_UPGRADE_CHECK', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Open registration of public clients, rate limited.
require(__DIR__ . '/../../../config.php');

use local_aiintegration\oauth\client_registry;
use local_aiintegration\oauth\http;
use local_aiintegration\oauth\oauth_exception;

http::start(['POST'], 'register', 10);
try {
    $client = client_registry::register(http::body(true), getremoteaddr('0.0.0.0'));
    http::respond(201, [
        'client_id' => $client->clientid,
        'client_id_issued_at' => (int) $client->timecreated,
        'client_name' => $client->name,
        'redirect_uris' => json_decode($client->redirecturis, true),
        'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'],
        'token_endpoint_auth_method' => 'none',
    ]);
} catch (oauth_exception $e) {
    http::respond($e->status, $e->body());
}
