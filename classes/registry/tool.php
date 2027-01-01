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
use local_aiintegration\execution\tool_result;

/**
 * Base class of every tool exposed to AI clients.
 *
 * Everything returned by the definition methods is static text written by developers. Course content,
 * user input and database values must never be interpolated into names, descriptions or schemas.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class tool {
    /** @var string Operation that only reads. */
    public const OP_READ = 'read';

    /** @var string Operation that changes Moodle in a reversible way. */
    public const OP_WRITE = 'write';

    /** @var string Operation that is irreversible, high-impact or outward-facing. */
    public const OP_SENSITIVE = 'sensitive';

    /**
     * Stable tool name, moodle_<verb>_<noun>.
     *
     * @return string
     */
    abstract public function name(): string;

    /**
     * Short human-readable title.
     *
     * @return string
     */
    abstract public function title(): string;

    /**
     * Description written for an AI model: what the tool does, when to use it, what it returns, its limits.
     *
     * @return string
     */
    abstract public function description(): string;

    /**
     * JSON Schema of the arguments. Must be of type object.
     *
     * @return array
     */
    abstract public function input_schema(): array;

    /**
     * JSON Schema of the structured result.
     *
     * @return array
     */
    abstract public function output_schema(): array;

    /**
     * The toolset the tool belongs to.
     *
     * @return string
     */
    abstract public function toolset(): string;

    /**
     * Run the tool as the current user. Implementations perform their own access checks through the
     * permission engine against the specific target, on every call.
     *
     * @param array $arguments Arguments, already validated against the input schema.
     * @param identity $identity Who the call acts as.
     * @return tool_result
     * @throws \local_aiintegration\execution\tool_exception For failures that can be reported to the client.
     */
    abstract public function execute(array $arguments, identity $identity): tool_result;

    /**
     * Operation class, one of the OP_ constants.
     *
     * @return string
     */
    public function operation_class(): string {
        return self::OP_READ;
    }

    /** @var bool Whether an administrator requires this tool to be treated as sensitive. */
    private bool $forcedsensitive = false;

    /**
     * The operation class in effect: the tool's own, or sensitive when an administrator raised it.
     *
     * @return string One of the OP_ constants.
     */
    final public function opclass(): string {
        return $this->forcedsensitive && $this instanceof write_tool ? self::OP_SENSITIVE : $this->operation_class();
    }

    /**
     * Treat this tool as sensitive, whatever it declares. Only has an effect on tools that change Moodle.
     */
    final public function force_sensitive(): void {
        $this->forcedsensitive = true;
    }

    /**
     * Whether calling the tool again with the same arguments has no further effect.
     *
     * @return bool
     */
    public function is_idempotent(): bool {
        return $this->operation_class() === self::OP_READ;
    }

    /**
     * Capabilities the user must hold somewhere (site level or in any course) for the tool to be listed.
     *
     * This keeps tools a user could never use out of their tool list. The real check against the specific
     * target happens in execute().
     *
     * @return string[]
     */
    public function required_capabilities(): array {
        return [];
    }

    /**
     * Whether the tool exists on this Moodle version and for this user at all. This only filters the
     * tool list; it is never the basis for allowing a call.
     *
     * @param identity $identity Who is asking.
     * @return bool
     */
    public function is_listed_for(identity $identity): bool {
        foreach ($this->required_capabilities() as $capability) {
            if (!\local_aiintegration\permission\engine::has_capability_anywhere($capability, $identity->user)) {
                return false;
            }
        }
        return true;
    }

    /**
     * The definition sent to MCP clients.
     *
     * @return array
     */
    final public function definition(): array {
        $class = $this->opclass();
        $input = $this->input_schema();
        if (empty($input['properties'])) {
            // An empty PHP array would be encoded as a JSON array.
            $input['properties'] = new \stdClass();
        }
        $output = $this->output_schema();
        $description = $this->description();
        if ($this instanceof write_tool) {
            // Every tool that changes Moodle speaks the same preview-and-confirm protocol.
            $input['properties']['confirmation_id'] = [
                'type' => 'string',
                'description' => 'Only when a previous call returned status "confirmation_required": the confirmation_id '
                    . 'from that response, sent together with exactly the same arguments, after the user agreed.',
            ];
            $output = [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['done', 'confirmation_required'],
                        'description' => 'done: the change was made. confirmation_required: nothing was changed yet.'],
                    'result' => $output,
                    'confirmation' => [
                        'type' => 'object',
                        'description' => 'Present when status is confirmation_required.',
                        'properties' => [
                            'confirmation_id' => ['type' => 'string'],
                            'expires_in_seconds' => ['type' => 'integer'],
                            'approve_in_moodle' => ['type' => 'boolean',
                                'description' => 'True when the user must approve in the Moodle interface first.'],
                            'preview' => ['type' => 'object', 'description' => 'What will change if confirmed.'],
                            'instructions' => ['type' => 'string'],
                        ],
                        'required' => ['confirmation_id', 'expires_in_seconds', 'approve_in_moodle', 'preview', 'instructions'],
                    ],
                ],
                'required' => ['status'],
            ];
            $description .= $class === self::OP_SENSITIVE
                ? ' This operation always needs the user\'s confirmation: the first call changes nothing and returns a '
                    . 'preview with a confirmation_id; show the preview to the user, and call again with the confirmation_id '
                    . 'only after they agree.'
                : ' If the response has status "confirmation_required", nothing was changed: show the preview to the user '
                    . 'and call again with the confirmation_id only after they agree.';
        }
        return [
            'name' => $this->name(),
            'title' => $this->title(),
            'description' => $description,
            'inputSchema' => $input,
            'outputSchema' => $output,
            'annotations' => [
                'title' => $this->title(),
                'readOnlyHint' => $class === self::OP_READ,
                'destructiveHint' => $class === self::OP_SENSITIVE,
                'idempotentHint' => $this->is_idempotent(),
                'openWorldHint' => false,
            ],
        ];
    }
}
