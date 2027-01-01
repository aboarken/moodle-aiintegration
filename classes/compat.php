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

namespace local_aiintegration;

/**
 * Small wrappers around Moodle APIs that differ between the supported Moodle versions.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compat {
    /**
     * The profile fields of a user that the current user is allowed to see in a course.
     *
     * Moodle applies its own rules here: identity fields, hidden fields and the capabilities to view profiles.
     *
     * @param \stdClass $user Full record of the user to describe.
     * @param \stdClass $course The course the user is viewed in.
     * @param string[] $fields The fields wanted.
     * @return array|null The permitted fields, or null when the current user may not view this user at all.
     */
    public static function user_details(\stdClass $user, \stdClass $course, array $fields): ?array {
        global $CFG;

        if (method_exists(\core_user::class, 'get_user_details')) {
            // Moodle 5.3 and later.
            return \core_user::get_user_details($user, $course, $fields);
        }
        require_once($CFG->dirroot . '/user/lib.php');
        return user_get_user_details($user, $course, $fields);
    }
}
