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
 * Tool: the participants of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_participants extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_course_participants';
    }

    #[\Override]
    public function title(): string {
        return 'List course participants';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the users with an active enrolment in a course, sorted by last name, with their roles and groups '
            . 'in that course and when they last accessed it. Use it to find a user id, to see who is in a course or '
            . 'group, or who has not visited recently. Optionally filter by group. Email and other identity fields are '
            . 'only included when the site lets the current user see them. In courses with separate groups, users '
            . 'without access to all groups only see members of their own groups. Results are paginated.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:viewparticipants'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'group_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Only list members of this group, as returned by moodle_list_course_groups.'],
            ] + helper::paging_arguments('participants'),
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'participants' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'User id.'],
                            'full_name' => ['type' => 'string'],
                            'email' => ['type' => ['string', 'null'],
                                'description' => 'Null when the current user may not see it.'],
                            'roles' => ['type' => 'array', 'items' => ['type' => 'string'],
                                'description' => 'Role short names in this course, for example editingteacher, student.'],
                            'groups' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
                                    'required' => ['id', 'name'],
                                ],
                            ],
                            'last_course_access' => helper::date_schema('Last time the user opened this course.'),
                        ],
                        'required' => ['id', 'full_name', 'email', 'roles', 'groups', 'last_course_access'],
                    ],
                ],
            ] + helper::paging_results(),
            'required' => ['participants', 'total', 'offset', 'next_offset'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:viewparticipants', $context, 'view the participants');
        $limit = helper::page_size($arguments);
        $offset = (int) $arguments['offset'];
        $groups = engine::resolve_group_filter($course, $context, (int) ($arguments['group_id'] ?? 0));

        $participants = [];
        $total = 0;
        if ($groups !== []) {
            // An empty list would mean "no restriction" to the enrolment API, hence the check above.
            $total = count_enrolled_users($context, '', $groups ?? 0, true);
            $users = get_enrolled_users(
                $context,
                '',
                $groups ?? 0,
                'u.*',
                'u.lastname, u.firstname, u.id',
                $offset,
                $limit,
                true
            );
            foreach ($users as $user) {
                // Moodle decides which fields of this user the current user may see.
                $details = \local_aiintegration\compat::user_details(
                    $user,
                    $course,
                    ['id', 'fullname', 'email', 'roles', 'groups', 'lastcourseaccess']
                ) ?? [];
                $participants[] = [
                    'id' => (int) $user->id,
                    'full_name' => fullname($user, has_capability('moodle/site:viewfullnames', $context)),
                    'email' => $details['email'] ?? null,
                    'roles' => array_values(array_map(fn($role) => $role['shortname'], $details['roles'] ?? [])),
                    'groups' => array_values(array_map(fn($group) => [
                        'id' => (int) $group['id'],
                        'name' => helper::plain_string($group['name'], $context),
                    ], $details['groups'] ?? [])),
                    'last_course_access' => helper::iso_date($details['lastcourseaccess'] ?? 0),
                ];
            }
        }
        $data = ['participants' => $participants] + helper::page_info($total, $offset, $limit);
        return (new tool_result($data))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
