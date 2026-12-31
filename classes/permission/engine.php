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

namespace local_aiintegration\permission;

use local_aiintegration\config;

/**
 * The single place where access decisions for the integration are made.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engine {
    /** @var string The capability needed to use the integration at all. */
    public const CAP_USE = 'local/aiintegration:use';

    /**
     * Explain why a user may not use the integration, or return null when they may.
     *
     * The capability is usually granted through course-level roles, so it is satisfied by holding it
     * in the system context or in at least one course.
     *
     * @param \stdClass $user Full user record.
     * @return string|null A reason code, or null when the user may use the integration.
     */
    public static function reason_user_cannot_use(\stdClass $user): ?string {
        if (!config::is_on('enabled')) {
            return 'disabled';
        }
        if (empty($user->id) || isguestuser($user)) {
            return 'guest';
        }
        if (!empty($user->deleted)) {
            return 'deleted';
        }
        if (!empty($user->suspended)) {
            return 'suspended';
        }
        if (empty($user->confirmed)) {
            return 'unconfirmed';
        }
        if ($user->auth === 'nologin' || !is_enabled_auth($user->auth)) {
            return 'authdisabled';
        }
        if (is_siteadmin($user)) {
            return config::is_on('allowsiteadmins') ? null : 'siteadmin';
        }
        if (has_capability(self::CAP_USE, \context_system::instance(), $user, false)) {
            return null;
        }
        $courses = get_user_capability_course(self::CAP_USE, $user->id, false, '', '', 1);
        return $courses ? null : 'nocapability';
    }

    /**
     * Whether a user may use the integration.
     *
     * @param \stdClass $user Full user record.
     * @return bool
     */
    public static function can_use(\stdClass $user): bool {
        return self::reason_user_cannot_use($user) === null;
    }

    /**
     * Resolve a course the current user is allowed to enter, exactly as the Moodle interface would decide.
     *
     * A course that does not exist and a course the user may not enter are reported identically, so that
     * the existence of hidden courses cannot be inferred.
     *
     * @param int $courseid Course id.
     * @return array [\stdClass course, \context_course context]
     * @throws \local_aiintegration\execution\tool_exception When the course is missing or not accessible.
     */
    public static function require_course_access(int $courseid): array {
        global $DB;

        $denied = new \local_aiintegration\execution\tool_exception(
            'course_not_accessible',
            'Course ' . $courseid . ' does not exist or you do not have access to it.',
            'denied'
        );
        if ($courseid <= 0 || $courseid == SITEID) {
            throw $denied;
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            throw $denied;
        }
        $context = \context_course::instance($course->id);
        try {
            \core_external\external_api::validate_context($context);
        } catch (\Throwable $e) {
            throw $denied;
        }
        return [$course, $context];
    }
}
