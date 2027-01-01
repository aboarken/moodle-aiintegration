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

namespace local_aiintegration\registry;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_result;

/**
 * Base class of tools that change Moodle.
 *
 * Subclasses implement plan(), which checks everything and describes the change without making it.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class write_tool extends tool {
    /**
     * Check that the operation is allowed and valid, and describe it, without changing anything.
     *
     * @param array $arguments Arguments, already validated against the input schema.
     * @param identity $identity Who the call acts as.
     * @return plan
     * @throws \local_aiintegration\execution\tool_exception When the operation is not allowed or not valid.
     */
    abstract public function plan(array $arguments, identity $identity): plan;

    #[\Override]
    public function operation_class(): string {
        return self::OP_WRITE;
    }

    #[\Override]
    final public function execute(array $arguments, identity $identity): tool_result {
        return $this->plan($arguments, $identity)->commit();
    }
}
