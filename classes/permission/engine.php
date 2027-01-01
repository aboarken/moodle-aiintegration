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
use local_aiintegration\execution\tool_exception;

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

        $denied = new tool_exception(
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

    /**
     * Whether a user holds a capability in the system context or in at least one course.
     *
     * Only used to decide which tools to list. It never authorises a call.
     *
     * @param string $capability Capability name.
     * @param \stdClass $user Full user record.
     * @return bool
     */
    public static function has_capability_anywhere(string $capability, \stdClass $user): bool {
        if (has_capability($capability, \context_system::instance(), $user)) {
            return true;
        }
        return (bool) get_user_capability_course($capability, $user->id, false, '', '', 1);
    }

    /**
     * Require that the current user holds a capability in a context.
     *
     * @param string $capability Capability name.
     * @param \context $context The context of the target.
     * @param string $action What the user was trying to do, for the error message, for example "view grades".
     * @throws tool_exception When the capability is missing.
     */
    public static function require_capability(string $capability, \context $context, string $action): void {
        if (!has_capability($capability, $context)) {
            throw new tool_exception('permission_denied', 'You do not have permission to ' . $action . ' here.', 'denied');
        }
    }

    /**
     * Resolve an activity the current user is allowed to see, exactly as the Moodle interface would decide.
     *
     * A missing activity, a hidden one and one in a course the user cannot enter are reported identically.
     *
     * @param int $cmid Course module id.
     * @return array [\cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing or not accessible.
     */
    public static function require_activity_access(int $cmid): array {
        global $DB;

        $denied = new tool_exception(
            'activity_not_accessible',
            'Activity ' . $cmid . ' does not exist or you do not have access to it.',
            'denied'
        );
        $courseid = $cmid > 0 ? $DB->get_field('course_modules', 'course', ['id' => $cmid]) : false;
        if (!$courseid) {
            throw $denied;
        }
        try {
            [$course] = self::require_course_access((int) $courseid);
            $cm = get_fast_modinfo($course)->get_cm($cmid);
        } catch (\Throwable $e) {
            throw $denied;
        }
        if (!$cm->uservisible) {
            throw $denied;
        }
        return [$cm, $course, \context_module::instance($cm->id)];
    }

    /**
     * The groups whose members the current user may see in a course.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context Its context.
     * @return int[]|null Null when the user may see everyone; otherwise the ids of the groups they are limited to,
     *     which is an empty list when they are in no group.
     */
    public static function visible_group_ids(\stdClass $course, \context_course $context): ?array {
        global $USER;

        if (
            groups_get_course_groupmode($course) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return null;
        }
        return array_map('intval', array_keys(groups_get_all_groups($course->id, $USER->id, 0, 'g.id')));
    }

    /**
     * Work out which groups a listing must be restricted to, given an optional group the caller asked for.
     *
     * @param \stdClass $course The course.
     * @param \context_course $context Its context.
     * @param int $groupid The group asked for, or zero for none.
     * @return int[]|null Null for no restriction, otherwise the group ids to restrict to (possibly none).
     * @throws tool_exception When the group does not exist in the course or is not visible to the user.
     */
    public static function resolve_group_filter(\stdClass $course, \context_course $context, int $groupid): ?array {
        $visible = self::visible_group_ids($course, $context);
        if ($groupid === 0) {
            return $visible;
        }
        $exists = array_key_exists($groupid, groups_get_all_groups($course->id, 0, 0, 'g.id'));
        if (!$exists || ($visible !== null && !in_array($groupid, $visible, true))) {
            throw new tool_exception(
                'group_not_accessible',
                'Group ' . $groupid . ' does not exist in this course or you do not have access to it.',
                'denied'
            );
        }
        return [$groupid];
    }

    /**
     * Resolve another user the current user may see as a participant of a course.
     *
     * A user who does not exist, is not enrolled, or is hidden by separate groups is reported identically.
     *
     * @param int $userid The user asked for.
     * @param \stdClass $course The course.
     * @param \context_course $context Its context.
     * @return \stdClass Full user record.
     * @throws tool_exception When the user is not a visible participant.
     */
    public static function require_participant(int $userid, \stdClass $course, \context_course $context): \stdClass {
        global $DB, $USER;

        $denied = new tool_exception(
            'user_not_accessible',
            'User ' . $userid . ' is not a participant of this course or you do not have access to them.',
            'denied'
        );
        $user = $userid > 0 ? $DB->get_record('user', ['id' => $userid, 'deleted' => 0]) : false;
        if (!$user || isguestuser($user) || !is_enrolled($context, $user, '', true)) {
            throw $denied;
        }
        if ($user->id != $USER->id && !groups_user_groups_visible($course, $user->id)) {
            throw $denied;
        }
        return $user;
    }

    /**
     * Resolve a group in a course the current user can enter.
     *
     * A group that does not exist and one in a course the user cannot enter are reported identically.
     *
     * @param int $groupid Group id.
     * @return array [\stdClass group, \stdClass course, \context_course context]
     * @throws tool_exception When the group is missing or not accessible.
     */
    public static function require_group(int $groupid): array {
        global $DB;

        $denied = new tool_exception(
            'group_not_accessible',
            'Group ' . $groupid . ' does not exist or you do not have access to it.',
            'denied'
        );
        $group = $groupid > 0 ? $DB->get_record('groups', ['id' => $groupid]) : false;
        if (!$group) {
            throw $denied;
        }
        try {
            [$course, $context] = self::require_course_access((int) $group->courseid);
        } catch (tool_exception $e) {
            throw $denied;
        }
        $visible = self::visible_group_ids($course, $context);
        if ($visible !== null && !in_array((int) $group->id, $visible, true)) {
            throw $denied;
        }
        return [$group, $course, $context];
    }
}
