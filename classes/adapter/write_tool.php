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

namespace local_aiintegration\adapter;

/**
 * Base class for an adapter's tools that change Moodle. Part of the public adapter API.
 *
 * Implement plan(): perform every check and validation, then return api::plan() with a description of the
 * change and a function that makes it. The platform uses the same plan for previews and for execution, so
 * a tool cannot be run without its checks. Override operation_class() to return OP_SENSITIVE for operations
 * that are irreversible, high-impact or send something to other people.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class write_tool extends \local_aiintegration\registry\write_tool {
}
