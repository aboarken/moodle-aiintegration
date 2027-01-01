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
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;

/**
 * Tool: create a user account.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_user extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_user';
    }

    #[\Override]
    public function title(): string {
        return 'Create a user account';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a new Moodle user account with manual sign-in. Moodle generates a password and emails it to the '
            . 'new user, who must change it at first sign-in; the password is never returned or shown to the assistant. '
            . 'The username and the email address must not be in use. The account has no role and is not enrolled '
            . 'anywhere: enrol it with moodle_enrol_user. Requires permission to create users on the site.';
    }

    #[\Override]
    public function toolset(): string {
        return 'useradmin';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/user:create'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'username' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100,
                    'description' => 'Sign-in name: lower-case letters, digits, and . _ - @ only.'],
                'first_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'last_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'email' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 100,
                    'description' => 'Where the password is sent.'],
            ],
            'required' => ['username', 'first_name', 'last_name', 'email'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'username' => ['type' => 'string'],
                'password' => ['type' => 'string', 'description' => 'Always "sent to the user by email".'],
            ],
            'required' => ['user_id', 'username', 'password'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;

        $system = \context_system::instance();
        engine::require_capability('moodle/user:create', $system, 'create user accounts');
        $username = trim($arguments['username']);
        if ($username !== \core_text::strtolower($username) || $username !== \core_user::clean_field($username, 'username')) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: username may only contain lower-case letters, '
                . 'digits and . _ - @');
        }
        $first = trim(clean_param($arguments['first_name'], PARAM_NOTAGS));
        $last = trim(clean_param($arguments['last_name'], PARAM_NOTAGS));
        $email = trim($arguments['email']);
        if ($first === '' || $last === '' || !validate_email($email)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: first_name, last_name and a valid email are needed.');
        }
        if ($message = email_is_not_allowed($email)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: this site does not accept that email address.');
        }
        if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
            throw new tool_exception('username_taken', 'The username "' . $username . '" is already in use.');
        }
        if (
            empty($CFG->allowaccountssameemail) && $DB->record_exists_select('user', $DB->sql_equal('email', ':email', false)
                . ' AND mnethostid = :host AND deleted = 0', ['email' => $email, 'host' => $CFG->mnet_localhost_id])
        ) {
            throw new tool_exception('email_taken', 'Another account already uses that email address.');
        }
        if (!is_enabled_auth('manual')) {
            throw new tool_exception('manual_accounts_disabled', 'Manual accounts are not enabled on this site.');
        }
        $preview = [
            'action' => 'Create the user account "' . $username . '" for ' . $first . ' ' . $last . ' (' . $email . ').',
            'password' => 'Generated by Moodle and emailed to that address; it must be changed at first sign-in.',
            'access' => 'None yet: the account is not enrolled in any course.',
        ];
        $user = ['username' => $username, 'firstname' => $first, 'lastname' => $last, 'email' => $email, 'auth' => 'manual',
            'createpassword' => true, 'firstnamephonetic' => '', 'lastnamephonetic' => '', 'middlename' => '',
            'alternatename' => ''];
        return new plan($preview, function () use ($user, $system) {
            global $CFG;
            require_once($CFG->dirroot . '/user/externallib.php');
            try {
                // Moodle's own web service function: it repeats the checks, generates the password and emails it.
                $created = \core_user_external::create_users([$user]);
            } catch (\moodle_exception $e) {
                throw new tool_exception('user_not_created', 'Moodle did not create the account (' . $e->errorcode . ').');
            }
            $id = (int) $created[0]['id'];
            return (new tool_result(['user_id' => $id, 'username' => $user['username'], 'password' => 'sent to the user by email']))
                ->with_target(\context_user::instance($id), null, 'user', $id);
        });
    }
}
