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
 * Tool: search the courses of the site.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_courses extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_search_courses';
    }

    #[\Override]
    public function title(): string {
        return 'Search courses';
    }

    #[\Override]
    public function description(): string {
        return 'Searches all courses on the Moodle site by words in their name, short name or summary, the same way the '
            . 'Moodle course search does. Use it to find a course the user is not enrolled in, or when there are too '
            . 'many courses to list. Only courses the user is allowed to see are returned; finding a course here does '
            . 'not mean the user can open it. Returns id, names, category and visibility. Results are paginated.';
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
                'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100,
                    'description' => 'Words to search for. Prefix a word with - to exclude it.'],
            ] + helper::paging_arguments('courses'),
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'courses' => ['type' => 'array', 'items' => helper::course_schema()],
            ] + helper::paging_results(),
            'required' => ['courses', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $criteria = ['search' => clean_param($arguments['query'], PARAM_TEXT)];

        // The category API only returns courses whose details the current user may see.
        $found = \core_course_category::search_courses(
            $criteria,
            ['offset' => $offset, 'limit' => $limit, 'sort' => ['fullname' => 1, 'id' => 1]]
        );
        $total = \core_course_category::search_courses_count($criteria);
        $courses = [];
        foreach ($found as $course) {
            $courses[] = helper::course_entry($course);
        }
        $data = ['courses' => $courses] + helper::page_info($total, $offset, $limit);
        return (new tool_result($data))->with_target(\context_system::instance());
    }
}
