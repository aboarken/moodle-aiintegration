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

namespace local_aiintegration;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\tool;

/**
 * A configurable tool for tests.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_tool extends tool {
    /** @var string Tool name. */
    private string $name;

    /** @var string Operation class. */
    private string $opclass;

    /** @var \Closure|null What to do when executed. */
    private ?\Closure $callback;

    /** @var int Number of times the tool ran. */
    public int $calls = 0;

    /**
     * Constructor.
     *
     * @param string $name Tool name.
     * @param string $opclass Operation class.
     * @param \Closure|null $callback What to do when executed; receives the arguments.
     */
    public function __construct(string $name, string $opclass = tool::OP_READ, ?\Closure $callback = null) {
        $this->name = $name;
        $this->opclass = $opclass;
        $this->callback = $callback;
    }

    #[\Override]
    public function name(): string {
        return $this->name;
    }

    #[\Override]
    public function title(): string {
        return 'Fake tool';
    }

    #[\Override]
    public function description(): string {
        return 'A tool used by automated tests.';
    }

    #[\Override]
    public function toolset(): string {
        return 'test';
    }

    #[\Override]
    public function operation_class(): string {
        return $this->opclass;
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['value' => ['type' => 'string', 'maxLength' => 20]],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object'];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        $this->calls++;
        return new tool_result($this->callback ? ($this->callback)($arguments) : ['ok' => true]);
    }
}
