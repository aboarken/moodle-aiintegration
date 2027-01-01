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
 * Tool: reply to a forum post.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reply_forum_post extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_reply_forum_post';
    }

    #[\Override]
    public function title(): string {
        return 'Reply to a forum post';
    }

    #[\Override]
    public function description(): string {
        return 'Posts a reply to an existing forum post, in the current user\'s name. Find the post id with '
            . 'moodle_get_forum_discussion. Subscribers of the discussion are notified by email after the site\'s '
            . 'editing delay, and the message cannot be recalled once sent. Requires permission to reply in that forum; '
            . 'locked discussions and forum cut-off dates apply.';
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
        return ['mod/forum:replypost'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the post to reply to.'],
            ] + content::text_arguments('message', 'The reply.'),
            'required' => ['post_id', 'message'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'post_id' => ['type' => 'integer'],
                'discussion_id' => ['type' => 'integer'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['post_id', 'discussion_id', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB, $USER;

        $postid = (int) $arguments['post_id'];
        $denied = new tool_exception(
            'post_not_accessible',
            'Post ' . $postid . ' does not exist or you do not have access to it.',
            'denied'
        );
        $parent = $DB->get_record('forum_posts', ['id' => $postid, 'deleted' => 0]);
        if (!$parent) {
            throw $denied;
        }
        try {
            [$discussion, $forum, $cm, $course, $context] =
                \local_aiintegration\tools\forums::require_discussion((int) $parent->discussion);
        } catch (tool_exception $e) {
            throw $denied;
        }
        if (!forum_user_can_see_post($forum, $discussion, $parent, null, $cm)) {
            throw $denied;
        }
        if (!forum_user_can_post($forum, $discussion, $USER, $cm, $course, $context)) {
            throw new tool_exception('permission_denied', 'You cannot reply in this discussion.', 'denied');
        }
        $message = content::to_html($arguments['message'], $arguments['message_format']);
        if ($message === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: message must not be empty.');
        }
        $subject = strpos($parent->subject, 'Re:') === 0 ? $parent->subject : 'Re: ' . $parent->subject;
        $preview = [
            'action' => 'Reply, in your name, to the post "' . helper::plain_string($parent->subject, $context)
                . '" in the discussion "' . helper::plain_string($discussion->name, $context) . '" of the forum "'
                . helper::plain_string($cm->name, $context) . '".',
            'message_preview' => \core_text::substr(trim(preg_replace(
                '/\s+/',
                ' ',
                html_entity_decode(strip_tags(str_replace('>', '> ', $message)), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            )), 0, 500),
            'recipients' => 'Subscribers of the discussion will be emailed.',
            'can_be_undone' => 'The post can be edited or deleted for a short time; emails already sent cannot be recalled.',
        ];
        return new plan($preview, function () use ($parent, $discussion, $forum, $course, $context, $subject, $message) {
            global $USER;

            $post = (object) [
                'discussion' => $discussion->id,
                'parent' => $parent->id,
                'privatereplyto' => 0,
                'userid' => $USER->id,
                'subject' => \core_text::substr($subject, 0, 255),
                'message' => $message,
                'messageformat' => FORMAT_HTML,
                'messagetrust' => 0,
                'mailnow' => 0,
                'itemid' => 0,
                'attachments' => null,
                'forum' => $forum->id,
                'course' => $course->id,
            ];
            $id = forum_add_new_post($post, null);
            if (!$id) {
                throw new tool_exception('post_failed', 'Moodle did not save the reply.');
            }
            return (new tool_result([
                'post_id' => (int) $id,
                'discussion_id' => (int) $discussion->id,
                'url' => (new \moodle_url('/mod/forum/discuss.php', ['d' => $discussion->id], 'p' . $id))->out(false),
            ]))->with_target($context, (int) $course->id, 'forum_post', (int) $id);
        });
    }
}
