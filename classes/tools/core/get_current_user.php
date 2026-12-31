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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: who the assistant is acting as.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_current_user extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_current_user';
    }

    #[\Override]
    public function title(): string {
        return 'Get current Moodle user';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the Moodle user this connection acts as, the Moodle site it is connected to, and the scope '
            . 'and expiry of the access token in use. Call this first to confirm whose account you are working in, '
            . 'or when the user asks which site or account is connected. Takes no arguments.';
    }

    #[\Override]
    public function toolset(): string {
        return 'core';
    }

    #[\Override]
    public function input_schema(): array {
        return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'username' => ['type' => 'string'],
                        'full_name' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                    ],
                    'required' => ['id', 'username', 'full_name', 'email'],
                ],
                'site' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'url' => ['type' => 'string'],
                    ],
                    'required' => ['name', 'url'],
                ],
                'access_token' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Label the user gave the token.'],
                        'scope' => ['type' => 'string', 'enum' => ['read', 'write'],
                            'description' => 'read: only read tools are available. write: read and write tools.'],
                        'expires' => ['type' => 'string', 'description' => 'ISO 8601 in UTC.'],
                    ],
                    'required' => ['name', 'scope', 'expires'],
                ],
            ],
            'required' => ['user', 'site', 'access_token'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $SITE;

        $user = $identity->user;
        $system = \context_system::instance();
        $data = [
            'user' => [
                'id' => (int) $user->id,
                'username' => $user->username,
                'full_name' => fullname($user),
                'email' => $user->email,
            ],
            'site' => [
                'name' => helper::plain_string($SITE->fullname, $system),
                'url' => $CFG->wwwroot,
            ],
            'access_token' => [
                'name' => $identity->token->name,
                'scope' => $identity->token->scope,
                'expires' => helper::iso_date($identity->token->timeexpires),
            ],
        ];
        return (new tool_result($data))->with_target(\context_user::instance($user->id), null, 'user', (int) $user->id);
    }
}
