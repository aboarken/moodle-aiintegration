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
 * Tool: start a forum discussion, or post a course announcement.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class post_forum_discussion extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_post_forum_discussion';
    }

    #[\Override]
    public function title(): string {
        return 'Post forum discussion or announcement';
    }

    #[\Override]
    public function description(): string {
        return 'Starts a new discussion in a forum, posted in the current user\'s name. To post a course announcement, '
            . 'give course_id instead of forum_cmid: the message then goes to the course\'s Announcements forum. Everyone '
            . 'subscribed to the forum (for announcements: normally every participant) is notified by email after the '
            . 'site\'s editing delay, and the message cannot be recalled once sent. Requires permission to start '
            . 'discussions in that forum; announcements are normally limited to teachers.';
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
        return ['mod/forum:startdiscussion'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'forum_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the forum to post in.'],
                'course_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Instead of forum_cmid: id of the course whose Announcements forum to post in.'],
                'subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Subject line.'],
            ] + content::text_arguments('message', 'The message.') + [
                'group_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Post to one group only, in forums that use groups. Omit to post to all participants.'],
            ],
            'required' => ['subject', 'message'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'discussion_id' => ['type' => 'integer'],
                'forum_cmid' => ['type' => 'integer'],
                'subject' => ['type' => 'string'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['discussion_id', 'forum_cmid', 'subject', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        if (isset($arguments['forum_cmid']) === isset($arguments['course_id'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give exactly one of forum_cmid and course_id.');
        }
        if (isset($arguments['course_id'])) {
            [$course] = engine::require_course_access((int) $arguments['course_id']);
            // Moodle creates the Announcements forum of a course the first time it is needed, here as on the course page.
            $forum = forum_get_course_forum($course->id, 'news');
            $cmrecord = $forum ? get_coursemodule_from_instance('forum', $forum->id, $course->id) : false;
            if (!$cmrecord) {
                throw new tool_exception('no_announcements_forum', 'This course has no Announcements forum.');
            }
            $cmid = (int) $cmrecord->id;
        } else {
            $cmid = (int) $arguments['forum_cmid'];
        }
        [$cm, $course, $context] = engine::require_activity_access($cmid);
        if ($cm->modname !== 'forum') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . $cmid . ' is not a forum.');
        }
        $forum = $DB->get_record('forum', ['id' => $cm->instance], '*', MUST_EXIST);

        // Moodle's own rule decides: forum type, group mode, cut-off dates and capabilities.
        $groupid = (int) ($arguments['group_id'] ?? 0);
        $groupmode = groups_get_activity_groupmode($cm, $course);
        if ($groupid) {
            if (!$groupmode || !array_key_exists($groupid, groups_get_all_groups($course->id, 0, $cm->groupingid, 'g.id'))) {
                throw new tool_exception('group_not_accessible', 'Group ' . $groupid . ' cannot be used in this forum.', 'denied');
            }
        }
        $target = $groupid ?: ($groupmode ? -1 : null);
        if (!forum_user_can_post_discussion($forum, $target, -1, $cm, $context)) {
            throw new tool_exception('permission_denied', 'You do not have permission to start a discussion in this forum'
                . ($groupmode && !$groupid ? ' for all participants. Give the group_id of one of your groups.' : '.'), 'denied');
        }
        $subject = content::name($arguments['subject'], 'subject');
        $message = content::to_html($arguments['message'], $arguments['message_format']);
        if ($message === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: message must not be empty.');
        }
        $isnews = $forum->type === 'news';
        $preview = [
            'action' => ($isnews ? 'Post an announcement' : 'Start a discussion') . ' titled "' . $subject . '" in the forum "'
                . helper::plain_string($cm->name, $context) . '" of the course "'
                . helper::plain_string($course->fullname, \context_course::instance($course->id)) . '", in your name.',
            'recipients' => 'Everyone subscribed to this forum' . ($groupid ? ' in group ' . $groupid : '') . ' will be emailed'
                . ($isnews ? '; for announcements that is normally every participant of the course' : '') . '.',
            'message_preview' => \core_text::substr(trim(preg_replace(
                '/\s+/',
                ' ',
                html_entity_decode(strip_tags(str_replace('>', '> ', $message)), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            )), 0, 500),
            'can_be_undone' => 'The post can be edited or deleted for a short time; emails already sent cannot be recalled.',
        ];
        return new plan($preview, function () use ($forum, $cm, $course, $context, $subject, $message, $groupid, $groupmode) {
            $discussion = (object) [
                'course' => $course->id,
                'forum' => $forum->id,
                'name' => $subject,
                'message' => $message,
                'messageformat' => FORMAT_HTML,
                'messagetrust' => 0,
                'mailnow' => 0,
                'groupid' => $groupid ?: ($groupmode ? -1 : 0),
                'timestart' => 0,
                'timeend' => 0,
                'pinned' => 0,
                'attachments' => null,
            ];
            $id = forum_add_discussion($discussion);
            if (!$id) {
                throw new tool_exception('post_failed', 'Moodle did not create the discussion.');
            }
            return (new tool_result([
                'discussion_id' => (int) $id,
                'forum_cmid' => (int) $cm->id,
                'subject' => $subject,
                'url' => (new \moodle_url('/mod/forum/discuss.php', ['d' => $id]))->out(false),
            ]))->with_target($context, (int) $course->id, 'forum_discussion', (int) $id);
        });
    }
}
