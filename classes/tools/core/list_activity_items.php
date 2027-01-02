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
 * Tool: the chapters, pages, questions, fields or entries of an activity.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_activity_items extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_activity_items';
    }

    #[\Override]
    public function title(): string {
        return 'List what an activity contains';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the pieces inside one activity, in order, with their ids: the chapters of a Book, the pages of a '
            . 'Lesson, the questions of a Feedback survey, the fields of a Database, or the entries of a Glossary. Use it '
            . 'to review what is there, or to find the id of a piece before removing it with '
            . 'moodle_delete_activity_item or changing a chapter with moodle_update_book_chapter. For quiz questions use '
            . 'moodle_list_quiz_questions. Lesson pages and survey questions are listed only for people who may edit '
            . 'them. At most 200 items are returned.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the activity.']],
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'activity_type' => ['type' => 'string'],
                'item_kind' => ['type' => 'string',
                    'description' => 'What the items are: chapter, page, question, field or entry.'],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'position' => ['type' => 'integer'],
                            'title' => ['type' => 'string', 'description' => helper::untrusted('The title or name.')],
                            'details' => ['type' => 'string', 'description' => 'The kind of item and its main settings.'],
                        ],
                        'required' => ['id', 'position', 'title', 'details'],
                    ],
                ],
                'truncated' => ['type' => 'boolean'],
            ],
            'required' => ['activity_type', 'item_kind', 'items', 'truncated'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        $items = \local_aiintegration\tools\items::class;
        [$cm, $course, $context, $kind] = $items::resolve((int) $arguments['cmid'], 'list');
        $all = $items::all($cm, $course, $context);
        return (new tool_result([
            'activity_type' => $cm->modname,
            'item_kind' => $kind['item'],
            'items' => array_slice($all, 0, $items::LIMIT),
            'truncated' => count($all) > $items::LIMIT,
        ]))->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
