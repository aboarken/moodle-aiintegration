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
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the posts of a forum discussion.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_forum_discussion extends tool {
    /** @var int Most posts returned. */
    private const MAX_POSTS = 100;

    #[\Override]
    public function name(): string {
        return 'moodle_get_forum_discussion';
    }

    #[\Override]
    public function title(): string {
        return 'Read a forum discussion';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the posts of one forum discussion in the order they were written: id, the post it replies to, '
            . 'author, time, subject and the message as plain text. Use it to read or summarise a discussion, or to '
            . 'find the id of a post to reply to with moodle_reply_forum_post. Posts the user may not see yet (for '
            . 'example in a question-and-answer forum before they have answered) are left out. At most 100 posts are '
            . 'returned, oldest first.';
    }

    #[\Override]
    public function toolset(): string {
        return 'communication';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'discussion_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the discussion, from moodle_list_forum_discussions.'],
            ],
            'required' => ['discussion_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'discussion' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'subject' => ['type' => 'string'],
                        'forum_cmid' => ['type' => 'integer'],
                        'course_id' => ['type' => 'integer'],
                    ],
                    'required' => ['id', 'subject', 'forum_cmid', 'course_id'],
                ],
                'posts' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'reply_to' => ['type' => ['integer', 'null'], 'description' => 'Null for the first post.'],
                            'author' => ['type' => 'string'],
                            'created' => helper::date_schema('When the post was written.'),
                            'subject' => ['type' => 'string'],
                            'message' => ['type' => 'string', 'description' => helper::untrusted('The post.')],
                        ],
                        'required' => ['id', 'reply_to', 'author', 'created', 'subject', 'message'],
                    ],
                ],
                'truncated' => ['type' => 'boolean',
                    'description' => 'True when the discussion has more posts than were returned.'],
            ],
            'required' => ['discussion', 'posts', 'truncated'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$discussion, $forum, $cm, $course, $context] =
            \local_aiintegration\tools\forums::require_discussion((int) $arguments['discussion_id']);

        $posts = [];
        $all = forum_get_all_discussion_posts($discussion->id, 'p.created ASC, p.id ASC');
        foreach ($all as $post) {
            // Moodle decides post by post: deleted posts, question-and-answer forums, private replies.
            if (!forum_user_can_see_post($forum, $discussion, $post, null, $cm)) {
                continue;
            }
            if (count($posts) >= self::MAX_POSTS) {
                break;
            }
            $posts[] = [
                'id' => (int) $post->id,
                'reply_to' => $post->parent ? (int) $post->parent : null,
                'author' => fullname($post),
                'created' => helper::iso_date($post->created),
                'subject' => helper::plain_string($post->subject, $context),
                'message' => helper::plain_text($post->message, $post->messageformat, $context),
            ];
        }
        $data = [
            'discussion' => [
                'id' => (int) $discussion->id,
                'subject' => helper::plain_string($discussion->name, $context),
                'forum_cmid' => (int) $cm->id,
                'course_id' => (int) $course->id,
            ],
            'posts' => $posts,
            'truncated' => count($all) > self::MAX_POSTS,
        ];
        return (new tool_result($data))->with_target($context, (int) $course->id, 'forum_discussion', (int) $discussion->id);
    }
}
