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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/workshop/locallib.php');

/**
 * What the workshop tools share.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workshops {
    /** @var int[] Workshop phases, by the name used in the tools. */
    public const PHASES = ['setup' => \workshop::PHASE_SETUP, 'submission' => \workshop::PHASE_SUBMISSION,
        'assessment' => \workshop::PHASE_ASSESSMENT, 'evaluation' => \workshop::PHASE_EVALUATION,
        'closed' => \workshop::PHASE_CLOSED];

    /**
     * Resolve a workshop in which the current user holds a capability.
     *
     * @param int $cmid Course module id.
     * @param string $capability Capability required in the workshop.
     * @param string $action What the user is trying to do, for the error message.
     * @return array [\workshop workshop, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing, not a workshop, or the capability is missing.
     */
    public static function resolve(int $cmid, string $capability, string $action): array {
        [$record, $cm, $course, $context] = activities::resolve($cmid, 'workshop', 'a workshop', $capability, $action);
        return [new \workshop($record, $cm->get_course_module_record(true), $course, $context), $cm, $course, $context];
    }

    /**
     * The name of a phase.
     *
     * @param int $phase Phase number.
     * @return string
     */
    public static function phase_name(int $phase): string {
        return (string) (array_search($phase, self::PHASES, true) ?: 'setup');
    }
}
