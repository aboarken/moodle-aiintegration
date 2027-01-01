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
 * Base class of an adapter: the piece of code through which a plugin offers tools to AI assistants.
 *
 * This class and everything in the local_aiintegration\adapter namespace is the public adapter API. It is
 * versioned with API_VERSION and will not change incompatibly without that number changing.
 *
 * To provide an adapter, put a class named adapter in the aiintegration namespace of any plugin, for
 * example \mod_example\aiintegration\adapter, extending this class. The adapter may live in the plugin it
 * integrates or in a separate plugin. Nothing it offers is available until an administrator has reviewed
 * and approved it.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class adapter {
    /** @var int Version of the adapter API this plugin implements. */
    public const API_VERSION = 1;

    /**
     * The plugin whose functionality this adapter exposes, for example mod_attendance.
     *
     * @return string Frankenstyle component name of an installed plugin.
     */
    abstract public function component(): string;

    /**
     * The versions of that plugin this adapter has been written for.
     *
     * @return array [int lowest supported version, int|null highest supported version or null for no upper limit].
     *     Versions are the plugin's version.php numbers, for example 2026010100.
     */
    abstract public function supported_versions(): array;

    /**
     * The tools this adapter offers.
     *
     * Tool names must start with the component name and an underscore, for example mod_attendance_list_sessions.
     * Names, descriptions and schemas must be static text: they are reviewed by an administrator, and a changed
     * definition has to be reviewed again before the tool is offered.
     *
     * @return \local_aiintegration\registry\tool[] Instances of {@see tool} or {@see write_tool}.
     */
    abstract public function tools(): array;

    /**
     * Check that the adapter can work on this site. Override to add checks of your own.
     *
     * @return string[] Problems found; empty when everything is fine.
     */
    public function self_test(): array {
        return [];
    }
}
