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
 * Tool: find users who can be enrolled in a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_users extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_search_users';
    }

    #[\Override]
    public function title(): string {
        return 'Search users to enrol';
    }

    #[\Override]
    public function description(): string {
        return 'Searches the users of the site by name (and by the identity fields the site lets the user see, such as '
            . 'email), in order to enrol someone in a course. It is the same search the "Enrol users" dialog of a course '
            . 'offers, so it requires permission to enrol users manually in the given course. Returns at most the '
            . 'requested number of matches with user id, name and whether they are already enrolled in that course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['enrol/manual:enrol'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Id of the course the user is to be enrolled in.'],
                'query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100,
                    'description' => 'Part of the name or email.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10],
            ],
            'required' => ['course_id', 'query'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'users' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'full_name' => ['type' => 'string'],
                            'email' => ['type' => ['string', 'null'], 'description' => 'Null when the user may not see it.'],
                            'enrolled' => ['type' => 'boolean', 'description' => 'Already enrolled in the course.'],
                        ],
                        'required' => ['id', 'full_name', 'email', 'enrolled'],
                    ],
                ],
                'more' => ['type' => 'boolean', 'description' => 'True when there are more matches; refine the query.'],
            ],
            'required' => ['users', 'more'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('enrol/manual:enrol', $context, 'enrol users');
        $limit = min((int) $arguments['limit'], max(1, \local_aiintegration\config::get_int('maxpagesize')));

        // Only the identity fields Moodle would show this user are searched and returned.
        $identityfields = \core_user\fields::get_identity_fields($context, false);
        // The helper also excludes the guest account and deleted or unconfirmed users.
        [$where, $params] = users_search_sql(
            clean_param($arguments['query'], PARAM_TEXT),
            'u',
            USER_SEARCH_CONTAINS,
            $identityfields
        );
        $sql = "SELECT u.*
                  FROM {user} u
                 WHERE $where AND u.suspended = 0
              ORDER BY u.lastname, u.firstname, u.id";
        $found = $DB->get_records_sql($sql, $params, 0, $limit + 1);
        $showemail = in_array('email', $identityfields, true);
        $fullnames = has_capability('moodle/site:viewfullnames', $context);
        $users = [];
        foreach (array_slice($found, 0, $limit) as $user) {
            $users[] = [
                'id' => (int) $user->id,
                'full_name' => fullname($user, $fullnames),
                'email' => $showemail ? $user->email : null,
                'enrolled' => is_enrolled($context, $user),
            ];
        }
        return (new tool_result(['users' => $users, 'more' => count($found) > $limit]))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
