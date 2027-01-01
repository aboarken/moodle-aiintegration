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
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: change the title or text of a book chapter.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_book_chapter extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_update_book_chapter';
    }

    #[\Override]
    public function title(): string {
        return 'Change a book chapter';
    }

    #[\Override]
    public function description(): string {
        return 'Changes the title, the text, or both, of one chapter of a Book. Giving content replaces the whole text of '
            . 'the chapter; what is not given stays as it is. Find the chapter id with moodle_list_activity_items. The '
            . 'earlier text is not kept, so read it first if it matters. Requires permission to edit the book.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/book:edit'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'book_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the book.'],
                'chapter_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the chapter.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'New title.'],
                'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200000,
                    'description' => 'New text of the chapter, in Markdown.'],
            ],
            'required' => ['book_cmid', 'chapter_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'chapter_id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['chapter_id', 'title', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$book, $cm, $course, $context] = \local_aiintegration\tools\activities::resolve(
            (int) $arguments['book_cmid'],
            'book',
            'a book',
            'mod/book:edit',
            'edit this book'
        );
        $id = (int) $arguments['chapter_id'];
        $chapter = $DB->get_record('book_chapters', ['id' => $id, 'bookid' => $book->id]);
        if (!$chapter) {
            throw new tool_exception('item_not_found', 'This book has no chapter with id ' . $id . '.', 'denied');
        }
        $changes = [];
        if (isset($arguments['title'])) {
            $changes['title'] = content::name($arguments['title'], 'title');
        }
        if (isset($arguments['content'])) {
            $changes['content'] = content::to_html($arguments['content'], 'markdown');
            $changes['contentformat'] = FORMAT_HTML;
            if ($changes['content'] === '') {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: content must not be empty.');
            }
        }
        if (!$changes) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give title or content.');
        }
        $preview = [
            'action' => 'Change the chapter "' . helper::plain_string($chapter->title, $context) . '" of the book "'
                . helper::plain_string($cm->name, $context) . '".',
            'changes' => array_values(array_diff(array_keys($changes), ['contentformat'])),
            'can_be_undone' => isset($changes['content']) ? 'No: the earlier text is replaced.' : 'Yes, by changing it back.',
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($book, $id, $changes, $cmid, $course, $context) {
            global $DB;
            // The Book module has no function for this; these are the steps of its own chapter editing page.
            $DB->update_record('book_chapters', (object) ($changes + ['id' => $id, 'timemodified' => time()]));
            $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
            $chapter = $DB->get_record('book_chapters', ['id' => $id], '*', MUST_EXIST);
            \mod_book\event\chapter_updated::create_from_chapter($book, $context, $chapter)->trigger();
            return (new tool_result([
                'chapter_id' => $id,
                'title' => helper::plain_string($chapter->title, $context),
                'url' => (new \moodle_url('/mod/book/view.php', ['id' => $cmid, 'chapterid' => $id]))->out(false),
            ]))->with_target($context, (int) $course->id, 'book_chapter', $id);
        });
    }
}
