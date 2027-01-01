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

    /**
     * Move an activity to a section, before another activity or to the end.
     *
     * @param \stdClass $course The course.
     * @param int $cmid Course module id of the activity to move.
     * @param int $sectionnumber Number of the target section.
     * @param int $beforecmid Course module id to place it before, or 0 for the end of the section.
     */
    public static function move_module(\stdClass $course, int $cmid, int $sectionnumber, int $beforecmid): void {
        global $CFG, $DB;

        $section = $DB->get_record('course_sections', ['course' => $course->id, 'section' => $sectionnumber], '*', MUST_EXIST);
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'move_before')) {
            // Moodle 5.x.
            if ($beforecmid) {
                $actions->move_before($cmid, $beforecmid);
            } else {
                $actions->move_end_section($cmid, (int) $section->id);
            }
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        // Moodle 4.5 to 5.1. These records carry the module type, which 5.0 and 5.1 read.
        $record = get_coursemodule_from_id('', $cmid, $course->id, false, MUST_EXIST);
        $before = $beforecmid ? get_coursemodule_from_id('', $beforecmid, $course->id, false, MUST_EXIST) : null;
        moveto_module($record, $section, $before);
    }

    /**
     * Delete an activity, through the recycle bin when the site uses it.
     *
     * @param \stdClass $course The course.
     * @param int $cmid Course module id.
     * @param bool $async False to delete at once, bypassing the recycle bin.
     */
    public static function delete_module(\stdClass $course, int $cmid, bool $async = true): void {
        global $CFG;

        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'delete')) {
            // Moodle 5.x.
            $actions->delete($cmid, $async);
            return;
        }
        require_once($CFG->dirroot . '/course/lib.php');
        course_delete_module($cmid, $async);
    }

    /**
     * Move a section to another position in its course.
     *
     * @param \stdClass $course The course.
     * @param int $from Current section number.
     * @param int $to Target section number.
     * @return bool Whether the section was moved.
     */
    public static function move_section(\stdClass $course, int $from, int $to): bool {
        global $CFG;

        $actions = \core_courseformat\formatactions::section($course);
        if (method_exists($actions, 'move_at')) {
            // Moodle 5.x.
            return (bool) $actions->move_at(get_fast_modinfo($course)->get_section_info($from, MUST_EXIST), $to);
        }
        require_once($CFG->dirroot . '/course/lib.php');
        return (bool) move_section_to($course, $from, $to);
    }

    /**
     * The default question category of a quiz, created if the quiz does not have one yet.
     *
     * @param \context_module $context Context of the quiz.
     * @return \stdClass The category record.
     */
    public static function quiz_question_category(\context_module $context): \stdClass {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');

        if ((new \ReflectionFunction('question_get_default_category'))->getNumberOfParameters() > 1) {
            // Moodle 5.x.
            return question_get_default_category($context->id, true);
        }
        return question_make_default_categories([$context]);
    }

    /**
     * Record that a user was awarded a badge by hand.
     *
     * @param int $recipientid Who receives it.
     * @param int $issuerid Who awards it.
     * @param int $roleid The role in which the issuer awards it.
     * @param int $badgeid The badge.
     * @return bool False when it was recorded before.
     */
    public static function badge_manual_award(int $recipientid, int $issuerid, int $roleid, int $badgeid): bool {
        global $CFG;

        if (class_exists('\\core_badges\\award_manager')) {
            // Moodle 5.x.
            return \core_badges\award_manager::process_manual_award($recipientid, $issuerid, $roleid, $badgeid);
        }
        require_once($CFG->dirroot . '/badges/lib/awardlib.php');
        return process_manual_award($recipientid, $issuerid, $roleid, $badgeid);
    }

    /**
     * Update fields of a user account, validating them as Moodle's own pages do.
     *
     * @param \stdClass $user The id and the fields to change.
     */
    public static function update_user(\stdClass $user): void {
        global $CFG;

        if (method_exists('\\core\\user', 'update_user')) {
            // Moodle 5.3.
            \core\user::update_user($user, false, true);
            return;
        }
        require_once($CFG->dirroot . '/user/lib.php');
        user_update_user($user, false, true);
    }
}
