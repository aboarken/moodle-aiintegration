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

require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * What the quiz tools share.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizzes {
    /**
     * Resolve a quiz the current user can see and holds a capability in.
     *
     * @param int $cmid Course module id.
     * @param string $capability Capability required in the quiz.
     * @param string $action What the user is trying to do, for the error message.
     * @return array [\stdClass quiz record, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing, not a quiz, or the capability is missing.
     */
    public static function resolve(int $cmid, string $capability, string $action): array {
        global $DB;

        [$cm, $course, $context] = engine::require_activity_access($cmid);
        if ($cm->modname !== 'quiz') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . $cmid . ' is not a quiz.');
        }
        engine::require_capability($capability, $context, $action);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        // Some quiz functions expect the course module id on the record.
        $quiz->cmid = $cm->id;
        return [$quiz, $cm, $course, $context];
    }
}
