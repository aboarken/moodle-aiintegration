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

/**
 * The pieces inside activities that the tools can list and remove: book chapters, lesson pages, feedback
 * questions, database fields and glossary entries.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class items {
    /** @var array What each supported activity type is made of, and what it takes to list and to delete it. */
    public const KINDS = [
        'book' => ['item' => 'chapter', 'list' => 'mod/book:read', 'delete' => 'mod/book:edit'],
        'lesson' => ['item' => 'page', 'list' => 'mod/lesson:edit', 'delete' => 'mod/lesson:edit'],
        'feedback' => ['item' => 'question', 'list' => 'mod/feedback:edititems', 'delete' => 'mod/feedback:edititems'],
        'data' => ['item' => 'field', 'list' => 'mod/data:viewentry', 'delete' => 'mod/data:managetemplates'],
        'glossary' => ['item' => 'entry', 'list' => 'mod/glossary:view', 'delete' => 'mod/glossary:write'],
    ];

    /** @var int Most items listed. */
    public const LIMIT = 200;

    /**
     * Resolve an activity of a supported type in which the current user holds the capability for an operation.
     *
     * @param int $cmid Course module id.
     * @param string $operation list or delete.
     * @return array [\cm_info cm, \stdClass course, \context_module context, array the entry of KINDS]
     * @throws tool_exception When the activity is missing, of an unsupported type, or the capability is missing.
     */
    public static function resolve(int $cmid, string $operation): array {
        [$cm, $course, $context] = engine::require_activity_access($cmid);
        $kind = self::KINDS[$cm->modname] ?? null;
        if (!$kind) {
            throw new tool_exception('activity_type_not_supported', 'Activities of this type have no items this tool handles. '
                . 'It works for: ' . implode(', ', array_keys(self::KINDS)) . '.');
        }
        engine::require_capability($kind[$operation], $context, $operation === 'list' ? 'see the ' . $kind['item']
            . 's of this activity' : 'remove ' . $kind['item'] . 's from this activity');
        return [$cm, $course, $context, $kind];
    }

    /**
     * The items of an activity, in order, as far as the current user may see them.
     *
     * @param \cm_info $cm The activity.
     * @param \stdClass $course Its course.
     * @param \context_module $context Its context.
     * @return array[] Each with id, position, title and details.
     */
    public static function all(\cm_info $cm, \stdClass $course, \context_module $context): array {
        global $CFG, $DB, $USER;

        $plain = fn($text) => helper::plain_string((string) $text, $context);
        $items = [];
        switch ($cm->modname) {
            case 'book':
                $hidden = has_capability('mod/book:viewhiddenchapters', $context);
                foreach ($DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum') as $chapter) {
                    if ($chapter->hidden && !$hidden) {
                        continue;
                    }
                    $items[] = ['id' => (int) $chapter->id, 'position' => (int) $chapter->pagenum,
                        'title' => $plain($chapter->title), 'details' => ($chapter->subchapter ? 'subchapter' : 'chapter')
                        . ($chapter->hidden ? ', hidden' : '')];
                }
                break;
            case 'lesson':
                require_once($CFG->dirroot . '/mod/lesson/locallib.php');
                $lesson = new \lesson(
                    $DB->get_record('lesson', ['id' => $cm->instance], '*', MUST_EXIST),
                    $cm->get_course_module_record(true),
                    $course
                );
                $pages = $lesson->load_all_pages();
                // Pages form a chain; follow it from the first.
                $page = current(array_filter($pages, fn($candidate) => !$candidate->prevpageid)) ?: null;
                $position = 0;
                while ($page && $position < count($pages)) {
                    $items[] = ['id' => (int) $page->id, 'position' => ++$position, 'title' => $plain($page->title),
                        'details' => (string) $page->get_typestring()];
                    $page = $pages[$page->nextpageid] ?? null;
                }
                break;
            case 'feedback':
                foreach ($DB->get_records('feedback_item', ['feedback' => $cm->instance], 'position') as $item) {
                    $items[] = ['id' => (int) $item->id, 'position' => (int) $item->position,
                        'title' => $plain($item->typ === 'label' ? activities::excerpt((string) $item->presentation, 100)
                            : $item->name),
                        'details' => $item->typ . ($item->required ? ', required' : '')];
                }
                break;
            case 'data':
                $position = 0;
                foreach ($DB->get_records('data_fields', ['dataid' => $cm->instance], 'id') as $field) {
                    $options = in_array($field->type, ['menu', 'radiobutton', 'checkbox', 'multimenu'], true)
                        ? ': ' . implode(', ', array_filter(
                            array_map('trim', explode("\n", (string) $field->param1)),
                            'strlen'
                        )) : '';
                    $items[] = ['id' => (int) $field->id, 'position' => ++$position, 'title' => $plain($field->name),
                        'details' => $field->type . ($field->required ? ', required' : '') . $options];
                }
                break;
            case 'glossary':
                // Entries that wait for approval are only for their author and for those who approve.
                $all = has_capability('mod/glossary:approve', $context);
                $position = 0;
                foreach ($DB->get_records('glossary_entries', ['glossaryid' => $cm->instance], 'concept, id') as $entry) {
                    if (!$entry->approved && !$all && $entry->userid != $USER->id) {
                        continue;
                    }
                    $items[] = ['id' => (int) $entry->id, 'position' => ++$position, 'title' => $plain($entry->concept),
                        'details' => $entry->approved ? 'entry' : 'entry, waiting for approval'];
                }
                break;
        }
        return $items;
    }

    /**
     * Find one item of an activity among those the current user may see.
     *
     * @param \cm_info $cm The activity.
     * @param \stdClass $course Its course.
     * @param \context_module $context Its context.
     * @param int $itemid Item id.
     * @return array The item.
     * @throws tool_exception When the activity has no such item the user may see.
     */
    public static function find(\cm_info $cm, \stdClass $course, \context_module $context, int $itemid): array {
        foreach (self::all($cm, $course, $context) as $item) {
            if ($item['id'] === $itemid) {
                return $item;
            }
        }
        throw new tool_exception('item_not_found', 'This activity has no ' . self::KINDS[$cm->modname]['item'] . ' with id '
            . $itemid . ', or you do not have access to it.', 'denied');
    }
}
