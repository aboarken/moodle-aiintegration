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

namespace local_aiintegration\execution;

/**
 * What a write tool is about to do: a description for the user, and the action itself.
 *
 * Building a plan performs every permission check and validation but changes nothing. The same plan is
 * used to produce the preview and to execute, so the two can never disagree about what is allowed.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan {
    /** @var array Description of what will change, in plain terms, for the user to confirm. */
    public array $preview;

    /** @var \Closure Performs the operation and returns a tool_result. */
    private \Closure $commit;

    /**
     * Constructor.
     *
     * @param array $preview Description of what will change. Must include an "action" sentence.
     * @param \Closure $commit Performs the operation and returns a tool_result.
     */
    public function __construct(array $preview, \Closure $commit) {
        $this->preview = $preview;
        $this->commit = $commit;
    }

    /**
     * Perform the operation.
     *
     * @return tool_result
     */
    public function commit(): tool_result {
        return ($this->commit)();
    }
}
