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
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: site-wide figures.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_site_summary extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_site_summary';
    }

    #[\Override]
    public function title(): string {
        return 'Get a summary of the site';
    }

    #[\Override]
    public function description(): string {
        return 'Returns figures about the whole Moodle site: numbers of user accounts (all, suspended, active in the last '
            . '30 days), courses (all, visible), categories and enrolments, and the number of courses in each top-level '
            . 'category. Use it for an overview of how much the site holds and how much it is used. It contains no '
            . 'information about individual people. Requires permission to view site reports.';
    }

    #[\Override]
    public function toolset(): string {
        return 'reports';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/site:viewreports'];
    }

    #[\Override]
    public function input_schema(): array {
        return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'users' => [
                    'type' => 'object',
                    'properties' => ['total' => ['type' => 'integer'], 'suspended' => ['type' => 'integer'],
                        'active_last_30_days' => ['type' => 'integer']],
                    'required' => ['total', 'suspended', 'active_last_30_days'],
                ],
                'courses' => [
                    'type' => 'object',
                    'properties' => ['total' => ['type' => 'integer'], 'visible' => ['type' => 'integer']],
                    'required' => ['total', 'visible'],
                ],
                'categories' => ['type' => 'integer'],
                'enrolments' => ['type' => 'integer', 'description' => 'Active enrolments of users in courses.'],
                'top_level_categories' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'],
                            'courses' => ['type' => 'integer', 'description' => 'Courses in it and its subcategories.']],
                        'required' => ['id', 'name', 'courses'],
                    ],
                ],
            ],
            'required' => ['users', 'courses', 'categories', 'enrolments', 'top_level_categories'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $DB;

        $system = \context_system::instance();
        engine::require_capability('moodle/site:viewreports', $system, 'view site reports');
        $real = 'deleted = 0 AND id <> :guest AND mnethostid = :host';
        $params = ['guest' => $CFG->siteguest, 'host' => $CFG->mnet_localhost_id];
        $categories = [];
        foreach (\core_course_category::top()->get_children() as $category) {
            // Only categories this user can see, counting the courses they can see.
            $categories[] = ['id' => (int) $category->id, 'name' => helper::plain_string($category->name, $category->get_context()),
                'courses' => (int) $category->get_courses_count(['recursive' => true])];
            if (count($categories) >= 50) {
                break;
            }
        }
        return (new tool_result([
            'users' => [
                'total' => $DB->count_records_select('user', $real, $params),
                'suspended' => $DB->count_records_select('user', $real . ' AND suspended = 1', $params),
                'active_last_30_days' => $DB->count_records_select(
                    'user',
                    $real . ' AND lastaccess > :since',
                    $params + ['since' => time() - 30 * DAYSECS]
                ),
            ],
            'courses' => [
                'total' => $DB->count_records_select('course', 'id <> ?', [SITEID]),
                'visible' => $DB->count_records_select('course', 'id <> ? AND visible = 1', [SITEID]),
            ],
            'categories' => $DB->count_records('course_categories'),
            'enrolments' => $DB->count_records('user_enrolments', ['status' => ENROL_USER_ACTIVE]),
            'top_level_categories' => $categories,
        ]))->with_target($system, null, 'site', null);
    }
}
