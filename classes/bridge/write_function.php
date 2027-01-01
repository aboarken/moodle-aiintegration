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
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\write_tool;

/**
 * An external function of a plugin that changes data, offered as a tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class write_function extends write_tool {
    use function_trait;

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        // An external function cannot be asked what it would do, so the preview can only restate the call.
        // The function checks the user's permissions when it runs.
        $preview = [
            'action' => 'Call the function "' . $this->info->name . '" of the plugin ' . $this->info->component
                . ' with the arguments shown. The plugin decides whether you are allowed to; that is only known when it runs.',
            'arguments' => \local_aiintegration\audit\logger::summarise_arguments($arguments),
        ];
        return new plan($preview, function () use ($arguments) {
            return (new tool_result($this->call($arguments)))->with_target(\context_system::instance());
        });
    }
}
