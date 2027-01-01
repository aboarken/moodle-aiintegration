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
 * MCP endpoint (Streamable HTTP transport).
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Credentials come from the Authorization header only. No cookies, no session, no HTML error pages.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('NO_UPGRADE_CHECK', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Authentication is by bearer token, in the endpoint class.
require(__DIR__ . '/../../config.php');

$maxbody = \local_aiintegration\config::get_int('maxpayload');
core_php_time_limit::raise(60);

$request = \local_aiintegration\mcp\http_request::from_globals($maxbody);
\local_aiintegration\mcp\endpoint::handle($request)->send();
