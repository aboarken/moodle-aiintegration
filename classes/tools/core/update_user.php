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
 * Tool: change or suspend a user account.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_user extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_user';
    }

    #[\Override]
    public function title(): string {
        return 'Update a user account';
    }

    #[\Override]
    public function description(): string {
        return 'Changes the first name, last name or email address of a user account, or suspends or reactivates it. A '
            . 'suspended user cannot sign in and is signed out at once, but nothing of theirs is deleted. Passwords, '
            . 'usernames and sign-in methods cannot be changed here, and neither can site administrators, the guest '
            . 'account or the current user\'s own account. Requires permission to update users on the site.';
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
    public function required_capabilities(): array {
        return ['moodle/user:update'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the account.'],
                'first_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'last_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'email' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 100],
                'suspended' => ['type' => 'boolean', 'description' => 'True to suspend the account, false to reactivate it.'],
            ],
            'required' => ['user_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'full_name' => ['type' => 'string'],
                'email' => ['type' => 'string'],
                'suspended' => ['type' => 'boolean'],
            ],
            'required' => ['user_id', 'full_name', 'email', 'suspended'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB, $USER;

        $system = \context_system::instance();
        engine::require_capability('moodle/user:update', $system, 'update user accounts');
        $id = (int) $arguments['user_id'];
        $user = $DB->get_record('user', ['id' => $id, 'deleted' => 0, 'mnethostid' => $CFG->mnet_localhost_id]);
        if (!$user) {
            throw new tool_exception('user_not_found', 'There is no user account with id ' . $id . '.', 'denied');
        }
        if ($id == $USER->id || isguestuser($user) || is_siteadmin($user)) {
            throw new tool_exception('account_protected', 'Your own account, the guest account and site administrators cannot '
                . 'be changed through this tool.', 'denied');
        }
        $changes = ['id' => $id];
        $summary = [];
        foreach (['first_name' => 'firstname', 'last_name' => 'lastname'] as $argument => $field) {
            if (isset($arguments[$argument])) {
                $value = trim(clean_param($arguments[$argument], PARAM_NOTAGS));
                if ($value === '') {
                    throw new tool_exception('invalid_arguments', 'Invalid arguments: ' . $argument . ' must not be empty.');
                }
                if ($value !== $user->$field) {
                    $changes[$field] = $summary[$argument] = $value;
                }
            }
        }
        if (isset($arguments['email']) && trim($arguments['email']) !== $user->email) {
            $email = trim($arguments['email']);
            if (!validate_email($email) || email_is_not_allowed($email)) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: this email address is not valid or not accepted '
                    . 'by the site.');
            }
            if (
                empty($CFG->allowaccountssameemail) && $DB->record_exists_select(
                    'user',
                    $DB->sql_equal('email', ':email', false)
                    . ' AND mnethostid = :host AND deleted = 0 AND id <> :id',
                    ['email' => $email, 'host' => $CFG->mnet_localhost_id, 'id' => $id]
                )
            ) {
                throw new tool_exception('email_taken', 'Another account already uses that email address.');
            }
            $changes['email'] = $summary['email'] = $email;
        }
        if (isset($arguments['suspended']) && (bool) $arguments['suspended'] !== (bool) $user->suspended) {
            $changes['suspended'] = (int) $arguments['suspended'];
            $summary['suspended'] = (bool) $arguments['suspended'];
        }
        if (!$summary) {
            throw new tool_exception('nothing_to_change', 'The account already has these values.');
        }
        $preview = [
            'action' => 'Change the user account of ' . fullname($user) . ' (' . $user->username . ').',
            'changes' => $summary,
        ] + (!empty($summary['suspended']) ? ['effect' => 'The user is signed out at once and cannot sign in until the '
            . 'account is reactivated. Their AI integration tokens stop working.'] : []);
        return new plan($preview, function () use ($changes, $id) {
            global $CFG, $DB;
            try {
                // The function Moodle's own user editing pages and web services call; it validates the fields.
                \local_aiintegration\compat::update_user((object) $changes);
            } catch (\moodle_exception $e) {
                throw new tool_exception('user_not_updated', 'Moodle did not update the account (' . $e->errorcode . ').');
            }
            if (!empty($changes['suspended'])) {
                // A suspended user is signed out everywhere, as Moodle does when an administrator suspends someone.
                if (method_exists('\core\session\manager', 'destroy_user_sessions')) {
                    \core\session\manager::destroy_user_sessions($id);
                } else {
                    \core\session\manager::kill_user_sessions($id);
                }
            }
            $user = $DB->get_record('user', ['id' => $id], '*', MUST_EXIST);
            foreach (array_diff_key($changes, ['id' => 1]) as $field => $value) {
                if ((string) $user->$field !== (string) $value) {
                    throw new tool_exception('user_not_updated', 'Moodle did not apply the change to ' . $field . '.');
                }
            }
            return (new tool_result(['user_id' => $id, 'full_name' => fullname($user), 'email' => (string) $user->email,
                'suspended' => (bool) $user->suspended]))->with_target(\context_user::instance($id), null, 'user', $id);
        });
    }
}
