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
 * OAuth token endpoint.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('NO_UPGRADE_CHECK', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- The request is authenticated by its grant.
require(__DIR__ . '/../../../config.php');

use local_aiintegration\oauth\http;
use local_aiintegration\oauth\oauth_exception;
use local_aiintegration\oauth\token_service;

http::start(['POST'], 'token', 60);
try {
    http::respond(200, token_service::handle(http::body()));
} catch (oauth_exception $e) {
    http::respond($e->status, $e->body());
} catch (\Throwable $e) {
    debugging('local_aiintegration token endpoint failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
    http::respond(500, ['error' => 'server_error', 'error_description' => 'Internal error.']);
}
