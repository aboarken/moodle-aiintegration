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
use local_aiintegration\config;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the courses the current user is enrolled in.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_my_courses extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_my_courses';
    }

    #[\Override]
    public function title(): string {
        return 'List my courses';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the Moodle courses the current user is enrolled in (as teacher, student or any other role), '
            . 'sorted by course name. Use it to find a course id before calling tools that need one. Returns id, '
            . 'names, category, visibility, dates and URL for each course. Results are paginated: when next_offset '
            . 'is not null, call again with offset set to that value to get more. Courses the user can manage '
            . 'without being enrolled in them are not included.';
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
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25,
                    'description' => 'Maximum number of courses to return. The site may enforce a lower maximum.'],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0,
                    'description' => 'Number of courses to skip, for pagination.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'courses' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'short_name' => ['type' => 'string'],
                            'category_id' => ['type' => 'integer'],
                            'category_name' => ['type' => ['string', 'null'],
                                'description' => 'Null when the user may not see the category.'],
                            'visible' => ['type' => 'boolean', 'description' => 'False when hidden from students.'],
                            'start_date' => helper::date_schema('Course start.'),
                            'end_date' => helper::date_schema('Course end.'),
                            'url' => ['type' => 'string'],
                        ],
                        'required' => ['id', 'full_name', 'short_name', 'category_id', 'category_name', 'visible',
                            'start_date', 'end_date', 'url'],
                    ],
                ],
                'total' => ['type' => 'integer', 'description' => 'Total number of courses across all pages.'],
                'offset' => ['type' => 'integer'],
                'next_offset' => ['type' => ['integer', 'null'], 'description' => 'Null when there are no more pages.'],
            ],
            'required' => ['courses', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        $limit = min((int) $arguments['limit'], max(1, config::get_int('maxpagesize')));
        $offset = (int) $arguments['offset'];

        // The enrolment API applies course visibility for the current user.
        $all = enrol_get_my_courses(
            ['id', 'fullname', 'shortname', 'category', 'visible', 'startdate', 'enddate'],
            'fullname ASC, id ASC'
        );
        // The enrolment API lists hidden courses last; give callers one predictable order instead.
        \core_collator::asort_objects_by_property($all, 'fullname', \core_collator::SORT_NATURAL);
        $total = count($all);
        $courses = [];
        foreach (array_slice($all, $offset, $limit) as $course) {
            $context = \context_course::instance($course->id);
            $category = \core_course_category::get($course->category, IGNORE_MISSING);
            $courses[] = [
                'id' => (int) $course->id,
                'full_name' => helper::plain_string($course->fullname, $context),
                'short_name' => helper::plain_string($course->shortname, $context),
                'category_id' => (int) $course->category,
                'category_name' => $category ? helper::plain_string($category->name, $category->get_context()) : null,
                'visible' => (bool) $course->visible,
                'start_date' => helper::iso_date($course->startdate),
                'end_date' => helper::iso_date($course->enddate),
                'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            ];
        }
        $data = [
            'courses' => $courses,
            'total' => $total,
            'offset' => $offset,
            'next_offset' => $offset + $limit < $total ? $offset + $limit : null,
        ];
        return (new tool_result($data))->with_target(\context_system::instance());
    }
}
