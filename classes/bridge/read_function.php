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

namespace local_aiintegration\bridge;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\tool;

/**
 * A read-only external function of a plugin, offered as a tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_function extends tool {
    use function_trait;

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        return (new tool_result($this->call($arguments)))->with_target(\context_system::instance());
    }
}
