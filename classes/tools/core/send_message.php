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
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: send a personal message to a user.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_message extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_send_message';
    }

    #[\Override]
    public function title(): string {
        return 'Send a personal message';
    }

    #[\Override]
    public function description(): string {
        return 'Sends a personal message to one Moodle user through Moodle\'s messaging, in the current user\'s name. '
            . 'The recipient sees it in Moodle and may also receive it by email or on their phone; it cannot be '
            . 'recalled. Find the user id with moodle_list_course_participants. Moodle decides whether the current user '
            . 'may message this person (for example only contacts or people in shared courses), and messaging must be '
            . 'enabled on the site.';
    }

    #[\Override]
    public function toolset(): string {
        return 'communication';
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
        return ['moodle/site:sendmessage'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user to message.'],
                'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4000,
                    'description' => 'The message, plain text.'],
            ],
            'required' => ['user_id', 'message'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['message_id' => ['type' => 'integer'], 'recipient' => ['type' => 'string']],
            'required' => ['message_id', 'recipient'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB, $USER;

        if (empty($CFG->messaging)) {
            throw new tool_exception('messaging_disabled', 'Messaging is not enabled on this site.');
        }
        $userid = (int) $arguments['user_id'];
        $recipient = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        // One answer for "no such user" and "you may not message them", so the tool cannot be used to probe accounts.
        if (
            !$recipient || isguestuser($recipient) || $userid == $USER->id
                || !\core_message\api::can_send_message($userid, (int) $USER->id)
        ) {
            throw new tool_exception('cannot_message_user', 'User ' . $userid . ' does not exist or you cannot send them a '
                . 'message.', 'denied');
        }
        $text = trim(clean_param($arguments['message'], PARAM_TEXT));
        if ($text === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: message must not be empty.');
        }
        $name = fullname($recipient);
        $preview = [
            'action' => 'Send a personal message, in your name, to ' . $name . '.',
            'message' => $text,
            'can_be_undone' => 'No. The recipient may receive it by email at once.',
        ];
        return new plan($preview, function () use ($recipient, $text, $name) {
            global $CFG, $USER;
            require_once($CFG->dirroot . '/message/lib.php');

            $id = message_post_message($USER, $recipient, $text, FORMAT_PLAIN);
            if (!$id) {
                throw new tool_exception('message_failed', 'Moodle did not send the message.');
            }
            return (new tool_result(['message_id' => (int) $id, 'recipient' => $name]))
                ->with_target(\context_user::instance($recipient->id), null, 'user', (int) $recipient->id);
        });
    }
}
