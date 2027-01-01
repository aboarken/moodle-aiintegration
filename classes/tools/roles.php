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
 * What the role tools share.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class roles {
    /**
     * Resolve the course, participant and role of a role tool call, for the current user.
     *
     * @param array $arguments course_id, user_id and role (short name).
     * @return array [\stdClass course, \context_course context, \stdClass user, int role id]
     * @throws tool_exception When something is missing or the user may not assign that role there.
     */
    public static function resolve(array $arguments): array {
        global $DB;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/role:assign', $context, 'assign roles in this course');
        $user = engine::require_participant((int) $arguments['user_id'], $course, $context);
        // The roles Moodle lets this user assign here. Anything else is reported the same way as an unknown role.
        $assignable = get_assignable_roles($context, ROLENAME_SHORT);
        $roleid = array_search(trim($arguments['role']), $assignable, true);
        if ($roleid === false) {
            throw new tool_exception('role_not_assignable', 'You cannot assign that role in this course. The roles you can '
                . 'assign are: ' . implode(', ', $assignable) . '.', 'denied');
        }
        return [$course, $context, $user, (int) $roleid];
    }

    /**
     * Short names of the roles a user holds in a context itself.
     *
     * @param int $userid The user.
     * @param \context $context The context.
     * @return string[]
     */
    public static function names(int $userid, \context $context): array {
        $names = [];
        foreach (get_user_roles($context, $userid, false) as $assignment) {
            $names[] = (string) $assignment->shortname;
        }
        return array_values(array_unique($names));
    }
}
