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
 * OAuth issuer URL. Serves the authorization server metadata, including at the discovery paths appended to it.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('NO_UPGRADE_CHECK', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Public discovery document.
require(__DIR__ . '/../../config.php');

use local_aiintegration\oauth\http;
use local_aiintegration\oauth\metadata;

http::start(['GET'], 'metadata', 120);
$path = rtrim((string) ($_SERVER['PATH_INFO'] ?? ''), '/');
switch ($path) {
    case '':
    case '/.well-known/openid-configuration':
    case '/.well-known/oauth-authorization-server':
        http::respond(200, metadata::authorization_server(), ['Cache-Control' => 'public, max-age=300']);
        // No break needed: respond() ends the request.
    case '/.well-known/oauth-protected-resource':
        http::respond(200, metadata::protected_resource(), ['Cache-Control' => 'public, max-age=300']);
        // No break needed.
    case '/jwks':
        // No signing keys: this server issues opaque tokens only.
        http::respond(200, ['keys' => []]);
        // No break needed.
    default:
        http::respond(404, ['error' => 'not_found', 'error_description' => 'Unknown path.']);
}
