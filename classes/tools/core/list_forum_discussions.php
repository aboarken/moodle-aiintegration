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
 * Tool: the discussions of a forum.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_forum_discussions extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_forum_discussions';
    }

    #[\Override]
    public function title(): string {
        return 'List forum discussions';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the discussions of a forum the user can see, most recently active first, with id, subject, who '
            . 'started it, when, the number of replies and the time of the last post. For the Announcements forum of a '
            . 'course give course_id instead of forum_cmid. Use it to find a discussion before reading it with '
            . 'moodle_get_forum_discussion. Group and forum-type restrictions apply as in Moodle. Results are paginated.';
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
                'forum_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the forum.'],
                'course_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Instead of forum_cmid: id of the course whose Announcements forum to list.'],
            ] + helper::paging_arguments('discussions'),
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'forum' => [
                    'type' => 'object',
                    'properties' => ['cmid' => ['type' => 'integer'], 'name' => ['type' => 'string'],
                        'type' => ['type' => 'string']],
                    'required' => ['cmid', 'name', 'type'],
                ],
                'discussions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'subject' => ['type' => 'string'],
                            'started_by' => ['type' => 'string'],
                            'started' => helper::date_schema('When the discussion was started.'),
                            'replies' => ['type' => 'integer'],
                            'last_post' => helper::date_schema('Time of the most recent post.'),
                            'pinned' => ['type' => 'boolean'],
                        ],
                        'required' => ['id', 'subject', 'started_by', 'started', 'replies', 'last_post', 'pinned'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['forum', 'discussions', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$forum, $cm, $course, $context] = \local_aiintegration\tools\forums::resolve($arguments);
        if (!has_capability('mod/forum:viewdiscussion', $context)) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to view discussions in this forum.',
                'denied'
            );
        }
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];

        // Moodle's own listing applies group mode and the rules of the forum type.
        $all = forum_get_discussions($cm, 'd.timemodified DESC, d.id DESC', false);
        $discussions = [];
        foreach (array_slice($all, $offset, $limit) as $record) {
            $discussions[] = [
                'id' => (int) $record->discussion,
                'subject' => helper::plain_string($record->name, $context),
                'started_by' => fullname($record),
                'started' => helper::iso_date($record->created),
                'replies' => max(0, (int) \local_aiintegration\tools\forums::count_posts((int) $record->discussion) - 1),
                'last_post' => helper::iso_date($record->timemodified),
                'pinned' => !empty($record->pinned),
            ];
        }
        $data = [
            'forum' => ['cmid' => (int) $cm->id, 'name' => helper::plain_string($cm->name, $context), 'type' => $forum->type],
            'discussions' => $discussions,
        ] + helper::page_info(count($all), $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
