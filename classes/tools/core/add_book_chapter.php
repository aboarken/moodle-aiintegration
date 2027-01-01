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
 * Tool: add a chapter to a book.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_book_chapter extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_book_chapter';
    }

    #[\Override]
    public function title(): string {
        return 'Add a chapter to a book';
    }

    #[\Override]
    public function description(): string {
        return 'Adds a chapter with a title and text to the end of a Book resource, optionally as a subchapter of the '
            . 'chapter before it. Use it after moodle_create_book to fill the book, one chapter per call, in reading '
            . 'order. Editing, reordering and removing chapters are done in Moodle. Requires permission to edit the book.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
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
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Chapter title.'],
            ] + content::text_arguments('content', 'The text of the chapter.') + [
                'subchapter' => ['type' => 'boolean', 'default' => false,
                    'description' => 'True to make it a subchapter of the preceding chapter. The first chapter cannot be one.'],
            ],
            'required' => ['book_cmid', 'title', 'content'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'chapter_id' => ['type' => 'integer'],
                'book_cmid' => ['type' => 'integer'],
                'position' => ['type' => 'integer', 'description' => 'Position of the chapter in the book.'],
                'url' => ['type' => 'string'],
            ],
            'required' => ['chapter_id', 'book_cmid', 'position', 'url'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB;

        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['book_cmid']);
        if ($cm->modname !== 'book') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . (int) $cm->id . ' is not a book.');
        }
        engine::require_capability('mod/book:edit', $context, 'edit this book');
        $title = content::name($arguments['title'], 'title');
        $html = content::to_html($arguments['content'], $arguments['content_format']);
        if ($html === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: content must not be empty.');
        }
        $count = $DB->count_records('book_chapters', ['bookid' => $cm->instance]);
        $subchapter = (bool) $arguments['subchapter'];
        if ($subchapter && $count === 0) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: the first chapter of a book cannot be a subchapter.');
        }
        $preview = [
            'action' => 'Add the ' . ($subchapter ? 'subchapter' : 'chapter') . ' "' . $title . '" as number ' . ($count + 1)
                . ' to the book "' . helper::plain_string($cm->name, $context) . '".',
            'book_cmid' => (int) $cm->id,
        ];
        $cmid = (int) $cm->id;
        $bookid = (int) $cm->instance;
        return new plan($preview, function () use ($cmid, $bookid, $course, $context, $title, $html, $subchapter) {
            global $CFG, $DB;
            require_once($CFG->dirroot . '/mod/book/locallib.php');

            // The Book module has no function for adding a chapter; this mirrors what its own editing page does.
            $book = $DB->get_record('book', ['id' => $bookid], '*', MUST_EXIST);
            $chapter = (object) [
                'bookid' => $book->id,
                'pagenum' => (int) $DB->get_field_sql(
                    'SELECT COALESCE(MAX(pagenum), 0) FROM {book_chapters} WHERE bookid = ?',
                    [$book->id]
                ) + 1,
                'subchapter' => (int) $subchapter,
                'title' => $title,
                'content' => $html,
                'contentformat' => FORMAT_HTML,
                'hidden' => 0,
                'timecreated' => time(),
                'timemodified' => time(),
                'importsrc' => '',
            ];
            $chapter->id = $DB->insert_record('book_chapters', $chapter);
            $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
            book_preload_chapters($book);
            $chapter = $DB->get_record('book_chapters', ['id' => $chapter->id], '*', MUST_EXIST);
            \mod_book\event\chapter_created::create_from_chapter($book, $context, $chapter)->trigger();
            return (new tool_result([
                'chapter_id' => (int) $chapter->id,
                'book_cmid' => $cmid,
                'position' => (int) $chapter->pagenum,
                'url' => (new \moodle_url('/mod/book/view.php', ['id' => $cmid, 'chapterid' => $chapter->id]))->out(false),
            ]))->with_target($context, (int) $course->id, 'book_chapter', (int) $chapter->id);
        });
    }
}
