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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/assign/locallib.php');

/**
 * What the assignment tools share: resolving an assignment the user may grade.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignments {
    /**
     * Resolve an assignment the current user can see and may grade.
     *
     * @param int $cmid Course module id.
     * @return array [\assign assignment, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing, not an assignment, or the user may not grade it.
     */
    public static function require_gradable(int $cmid): array {
        [$cm, $course, $context] = engine::require_activity_access($cmid);
        if ($cm->modname !== 'assign') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . $cmid . ' is not an assignment.');
        }
        engine::require_capability('mod/assign:grade', $context, 'grade this assignment');
        return [new \assign($context, $cm, $course), $cm, $course, $context];
    }

    /**
     * Resolve a participant of an assignment whose work the current user may see by name.
     *
     * @param \assign $assign The assignment.
     * @param int $userid The user.
     * @param \stdClass $course The course.
     * @return \stdClass The user record.
     * @throws tool_exception When identities are hidden, or the user is not a participant the caller may see.
     */
    public static function require_student(\assign $assign, int $userid, \stdClass $course): \stdClass {
        if ($assign->is_blind_marking()) {
            throw new tool_exception('blind_marking', 'This assignment uses anonymous marking, so submissions cannot be '
                . 'looked up or graded by user here. Grade it in Moodle.');
        }
        $user = engine::require_participant($userid, $course, \context_course::instance($course->id));
        if (!$assign->can_view_submission($userid) || !array_key_exists($userid, $assign->list_participants(0, true))) {
            throw new tool_exception(
                'user_not_accessible',
                'User ' . $userid . ' is not a participant of this course or you do not have access to them.',
                'denied'
            );
        }
        return $user;
    }
}
