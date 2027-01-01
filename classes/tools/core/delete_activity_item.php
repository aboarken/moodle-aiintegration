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
use local_aiintegration\tools\helper;

/**
 * Tool: delete a book chapter, lesson page, feedback question, database field or glossary entry.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_activity_item extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_delete_activity_item';
    }

    #[\Override]
    public function title(): string {
        return 'Remove a piece from an activity';
    }

    #[\Override]
    public function description(): string {
        return 'Removes one piece from an activity: a chapter of a Book (with its subchapters), a page of a Lesson, a '
            . 'question of a Feedback survey, a field of a Database, or an entry of a Glossary. Find its id with '
            . 'moodle_list_activity_items. This cannot be undone, and what people entered for it goes too: answers to a '
            . 'removed survey question, the content of a removed database field in every entry, attempts on a removed '
            . 'lesson page. Requires permission to edit that activity; a glossary entry can be removed by its author '
            . 'or by someone who manages the glossary.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the activity.'],
                'item_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the item, from moodle_list_activity_items.'],
            ],
            'required' => ['cmid', 'item_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer'],
                'item_id' => ['type' => 'integer'],
                'deleted' => ['type' => 'boolean'],
                'items_left' => ['type' => 'integer'],
            ],
            'required' => ['cmid', 'item_id', 'deleted', 'items_left'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;

        $items = \local_aiintegration\tools\items::class;
        [$cm, $course, $context, $kind] = $items::resolve((int) $arguments['cmid'], 'delete');
        $item = $items::find($cm, $course, $context, (int) $arguments['item_id']);
        $type = $cm->modname;
        $lost = ['book' => 'The chapter, its subchapters and the files in them.',
            'lesson' => 'The page, its answers, and the attempts students made on it.',
            'feedback' => 'The question and every answer given to it.',
            'data' => 'The field and what every entry holds in it.',
            'glossary' => 'The entry with its comments and ratings.'][$type];
        if ($type === 'glossary') {
            require_once($CFG->dirroot . '/mod/glossary/lib.php');
            $entry = $DB->get_record('glossary_entries', ['id' => $item['id']], '*', MUST_EXIST);
            $glossary = $DB->get_record('glossary', ['id' => $cm->instance], '*', MUST_EXIST);
            // The Glossary module's own rule: the author within the editing time, or someone who manages entries.
            if (!mod_glossary_can_delete_entry($entry, $glossary, $context)) {
                throw new tool_exception(
                    'permission_denied',
                    'You do not have permission to delete this glossary entry.',
                    'denied'
                );
            }
        }
        $preview = [
            'action' => 'Delete the ' . $kind['item'] . ' "' . $item['title'] . '" from the ' . $type . ' "'
                . helper::plain_string($cm->name, $context) . '".',
            'also_deleted' => $lost,
            'can_be_undone' => 'No.',
        ];
        $id = $item['id'];
        $cmid = (int) $cm->id;
        $instance = (int) $cm->instance;
        return new plan($preview, function () use ($type, $id, $cmid, $instance, $course, $context) {
            global $CFG, $DB;

            switch ($type) {
                case 'book':
                    require_once($CFG->dirroot . '/mod/book/locallib.php');
                    // The Book module has no function for this; these are the steps of its own delete page.
                    $book = $DB->get_record('book', ['id' => $instance], '*', MUST_EXIST);
                    $chapter = $DB->get_record('book_chapters', ['id' => $id, 'bookid' => $instance], '*', MUST_EXIST);
                    $doomed = [$chapter];
                    if (!$chapter->subchapter) {
                        $later = $DB->get_records_select(
                            'book_chapters',
                            'bookid = ? AND pagenum > ?',
                            [$instance, $chapter->pagenum],
                            'pagenum'
                        );
                        foreach ($later as $candidate) {
                            if (!$candidate->subchapter) {
                                break;
                            }
                            $doomed[] = $candidate;
                        }
                    }
                    foreach ($doomed as $gone) {
                        \core_tag_tag::remove_all_item_tags('mod_book', 'book_chapters', $gone->id);
                        get_file_storage()->delete_area_files($context->id, 'mod_book', 'chapter', $gone->id);
                        $DB->delete_records('book_chapters', ['id' => $gone->id]);
                        \mod_book\event\chapter_deleted::create_from_chapter($book, $context, $gone)->trigger();
                    }
                    book_preload_chapters($book);
                    $DB->set_field('book', 'revision', $book->revision + 1, ['id' => $book->id]);
                    break;
                case 'lesson':
                    require_once($CFG->dirroot . '/mod/lesson/locallib.php');
                    $lesson = new \lesson(
                        $DB->get_record('lesson', ['id' => $instance], '*', MUST_EXIST),
                        get_coursemodule_from_id('lesson', $cmid, 0, false, MUST_EXIST),
                        $course
                    );
                    $lesson->load_page($id)->delete();
                    break;
                case 'feedback':
                    require_once($CFG->dirroot . '/mod/feedback/lib.php');
                    feedback_delete_item($id);
                    break;
                case 'data':
                    require_once($CFG->dirroot . '/mod/data/lib.php');
                    $data = $DB->get_record('data', ['id' => $instance], '*', MUST_EXIST);
                    data_get_field_from_id($id, $data)->delete_field();
                    break;
                case 'glossary':
                    // The Glossary module's own web service function, which checks the permission once more.
                    \mod_glossary\external\delete_entry::execute($id);
                    break;
            }
            $cm = get_fast_modinfo($course)->get_cm($cmid);
            $left = \local_aiintegration\tools\items::all($cm, $course, $context);
            if (in_array($id, array_column($left, 'id'), true)) {
                throw new tool_exception('item_not_deleted', 'Moodle did not delete the item.');
            }
            return (new tool_result(['cmid' => $cmid, 'item_id' => $id, 'deleted' => true, 'items_left' => count($left)]))
                ->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
