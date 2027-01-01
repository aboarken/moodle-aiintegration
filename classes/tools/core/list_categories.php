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
 * Tool: the course categories of the site.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_categories extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_categories';
    }

    #[\Override]
    public function title(): string {
        return 'List course categories';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the course categories of the Moodle site that the user can see, as a flat list in tree order. '
            . 'Each category has its id, name, parent id (0 for top level), depth, full path of names, number of '
            . 'courses directly in it and visibility. Use it to find a category id or to understand how courses are '
            . 'organised. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'default' => 0,
                    'description' => 'Only list this category\'s descendants. 0 lists all categories.'],
            ] + helper::paging_arguments('categories'),
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'categories' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'parent_id' => ['type' => 'integer', 'description' => '0 for a top-level category.'],
                            'depth' => ['type' => 'integer', 'description' => '1 for a top-level category.'],
                            'path' => ['type' => 'string', 'description' => 'Names from the top level down, joined by " / ".'],
                            'course_count' => ['type' => 'integer', 'description' => 'Courses directly in this category.'],
                            'visible' => ['type' => 'boolean', 'description' => 'False when hidden from students.'],
                        ],
                        'required' => ['id', 'name', 'parent_id', 'depth', 'path', 'course_count', 'visible'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['categories', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $parentid = (int) $arguments['parent_id'];

        // This list contains only the categories the current user may see, keyed by id, in tree order.
        $paths = \core_course_category::make_categories_list('', 0, ' / ');
        if ($parentid > 0) {
            $parent = \core_course_category::get($parentid, IGNORE_MISSING);
            if (!$parent) {
                throw new tool_exception(
                    'category_not_accessible',
                    'Category ' . $parentid . ' does not exist or you do not have access to it.',
                    'denied'
                );
            }
            $below = array_flip($parent->get_all_children_ids());
            $paths = array_intersect_key($paths, $below);
        }
        $categories = [];
        foreach (array_slice($paths, $offset, $limit, true) as $id => $path) {
            $category = \core_course_category::get($id, IGNORE_MISSING);
            if (!$category) {
                continue;
            }
            $categories[] = [
                'id' => (int) $category->id,
                'name' => helper::plain_string($category->name, $category->get_context()),
                'parent_id' => (int) $category->parent,
                'depth' => (int) $category->depth,
                'path' => trim(html_entity_decode(strip_tags($path), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'course_count' => (int) $category->coursecount,
                'visible' => (bool) $category->visible,
            ];
        }
        $data = ['categories' => $categories] + helper::page_info(count($paths), $offset, $limit);
        return (new tool_result($data))->with_target(\context_system::instance());
    }
}
