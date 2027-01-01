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
 * Resolving groupings.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class groupings {
    /**
     * Resolve a grouping of a course in which the current user may manage groups.
     *
     * A grouping that does not exist and one the user may not manage are reported identically.
     *
     * @param int $groupingid Grouping id.
     * @return array [\stdClass grouping, \stdClass course, \context_course context]
     * @throws tool_exception When the grouping is missing or not accessible.
     */
    public static function require_grouping(int $groupingid): array {
        global $DB;

        $denied = new tool_exception('grouping_not_accessible', 'Grouping ' . $groupingid . ' does not exist or you do not have '
            . 'access to it.', 'denied');
        $grouping = $groupingid > 0 ? $DB->get_record('groupings', ['id' => $groupingid]) : false;
        if (!$grouping) {
            throw $denied;
        }
        try {
            [$course, $context] = engine::require_course_access((int) $grouping->courseid);
        } catch (tool_exception $e) {
            throw $denied;
        }
        if (!has_capability('moodle/course:managegroups', $context)) {
            throw $denied;
        }
        return [$grouping, $course, $context];
    }
}
