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

namespace local_aiintegration\tools;

use local_aiintegration\execution\tool_exception;
use local_aiintegration\permission\engine;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/forum/lib.php');

/**
 * What the forum tools share: resolving forums and discussions the user may see.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forums {
    /**
     * Resolve a forum from forum_cmid, or the Announcements forum of a course from course_id.
     *
     * @param array $arguments Tool arguments containing exactly one of forum_cmid and course_id.
     * @return array [\stdClass forum, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the forum is missing or not accessible.
     */
    public static function resolve(array $arguments): array {
        global $DB;

        if (isset($arguments['forum_cmid']) === isset($arguments['course_id'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give exactly one of forum_cmid and course_id.');
        }
        if (isset($arguments['course_id'])) {
            [$course] = engine::require_course_access((int) $arguments['course_id']);
            // Moodle creates the Announcements forum of a course the first time it is needed, here as on the course page.
            $forum = forum_get_course_forum($course->id, 'news');
            $record = $forum ? get_coursemodule_from_instance('forum', $forum->id, $course->id) : false;
            if (!$record) {
                throw new tool_exception('no_announcements_forum', 'This course has no Announcements forum.');
            }
            $cmid = (int) $record->id;
        } else {
            $cmid = (int) $arguments['forum_cmid'];
        }
        [$cm, $course, $context] = engine::require_activity_access($cmid);
        if ($cm->modname !== 'forum') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . $cmid . ' is not a forum.');
        }
        return [$DB->get_record('forum', ['id' => $cm->instance], '*', MUST_EXIST), $cm, $course, $context];
    }

    /**
     * Resolve a discussion the current user may see.
     *
     * A discussion that does not exist and one the user may not see are reported identically.
     *
     * @param int $discussionid Discussion id.
     * @return array [\stdClass discussion, \stdClass forum, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the discussion is missing or not accessible.
     */
    public static function require_discussion(int $discussionid): array {
        global $DB;

        $denied = new tool_exception(
            'discussion_not_accessible',
            'Discussion ' . $discussionid . ' does not exist or you do not have access to it.',
            'denied'
        );
        $discussion = $discussionid > 0 ? $DB->get_record('forum_discussions', ['id' => $discussionid]) : false;
        $record = $discussion ? get_coursemodule_from_instance('forum', $discussion->forum, $discussion->course) : false;
        if (!$record) {
            throw $denied;
        }
        try {
            [$cm, $course, $context] = engine::require_activity_access((int) $record->id);
        } catch (tool_exception $e) {
            throw $denied;
        }
        $forum = $DB->get_record('forum', ['id' => $cm->instance], '*', MUST_EXIST);
        if (!forum_user_can_see_discussion($forum, $discussion, $context)) {
            throw $denied;
        }
        return [$discussion, $forum, $cm, $course, $context];
    }

    /**
     * Number of posts in a discussion.
     *
     * @param int $discussionid Discussion id.
     * @return int
     */
    public static function count_posts(int $discussionid): int {
        global $DB;
        return $DB->count_records('forum_posts', ['discussion' => $discussionid, 'deleted' => 0]);
    }
}
