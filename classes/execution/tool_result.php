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
 * The outcome of a successful tool call.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tool_result {
    /** @var array Structured data conforming to the tool's output schema. */
    public array $data;

    /** @var int|null Context the operation was performed in, for the audit log. */
    public ?int $contextid = null;

    /** @var int|null Course the operation was performed in, for the audit log. */
    public ?int $courseid = null;

    /** @var string|null Kind of object the operation targeted, for the audit log. */
    public ?string $objecttype = null;

    /** @var int|null Id of the object the operation targeted, for the audit log. */
    public ?int $objectid = null;

    /**
     * Constructor.
     *
     * @param array $data Structured data conforming to the tool's output schema.
     */
    public function __construct(array $data) {
        $this->data = $data;
    }

    /**
     * Record what the operation targeted.
     *
     * @param \context|null $context Context of the target.
     * @param int|null $courseid Course of the target.
     * @param string|null $objecttype Kind of object.
     * @param int|null $objectid Id of the object.
     * @return $this
     */
    public function with_target(
        ?\context $context,
        ?int $courseid = null,
        ?string $objecttype = null,
        ?int $objectid = null
    ): self {
        $this->contextid = $context ? $context->id : null;
        $this->courseid = $courseid;
        $this->objecttype = $objecttype;
        $this->objectid = $objectid;
        return $this;
    }
}
