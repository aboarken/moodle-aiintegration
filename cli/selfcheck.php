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
 * Checks, outside PHPUnit, that every tool definition can be built and encoded.
 *
 * PHPUnit preloads most Moodle libraries, so it cannot notice a tool that relies on a library the web
 * endpoint has not loaded. This script starts Moodle the way the endpoint does and builds every definition.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');

$failures = 0;
// Where the plugin is present but the site is not installed, as on a CI runner, only the built-in tools are checked.
$installed = $DB->get_manager()->table_exists('local_aiintegration_provider');
$tools = \local_aiintegration\registry\registry::all($installed);
foreach ($tools as $name => $tool) {
    try {
        $definition = $tool->definition();
        json_encode($definition, JSON_THROW_ON_ERROR);
        foreach (['name', 'title', 'description', 'inputSchema', 'outputSchema', 'annotations'] as $key) {
            if (empty($definition[$key])) {
                throw new \coding_exception("Definition has no $key.");
            }
        }
        $tool->operation_class();
        $tool->required_capabilities();
        mtrace("ok    $name");
    } catch (\Throwable $e) {
        $failures++;
        mtrace("FAIL  $name: " . $e->getMessage());
    }
}
mtrace(count($tools) . ' tools checked, ' . $failures . ' failed.');
exit($failures ? 1 : 0);
