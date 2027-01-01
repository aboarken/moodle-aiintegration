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

namespace local_aiintegration\adapter;

use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;

/**
 * Helpers for adapter authors. Part of the public adapter API.
 *
 * Using these keeps an adapter on the secure path: targets are resolved the way the Moodle interface would,
 * and a target that does not exist is reported exactly like one the user may not see.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /**
     * Resolve a course the current user can enter.
     *
     * @param int $courseid Course id.
     * @return array [\stdClass course, \context_course context]
     * @throws tool_exception When the course is missing or not accessible.
     */
    public static function require_course(int $courseid): array {
        return engine::require_course_access($courseid);
    }

    /**
     * Resolve an activity the current user can see, optionally requiring a module type.
     *
     * @param int $cmid Course module id.
     * @param string|null $modname Required module type, for example attendance, or null for any.
     * @return array [\cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing, not accessible or of another type.
     */
    public static function require_activity(int $cmid, ?string $modname = null): array {
        $resolved = engine::require_activity_access($cmid);
        if ($modname !== null && $resolved[0]->modname !== $modname) {
            throw new tool_exception(
                'activity_not_accessible',
                'Activity ' . $cmid . ' does not exist or you do not have access to it.',
                'denied'
            );
        }
        return $resolved;
    }

    /**
     * Require that the current user holds a capability in a context.
     *
     * @param string $capability Capability name.
     * @param \context $context Context of the target.
     * @param string $action What the user was trying to do, for the error message, for example "take attendance".
     * @throws tool_exception When the capability is missing.
     */
    public static function require_capability(string $capability, \context $context, string $action): void {
        engine::require_capability($capability, $context, $action);
    }

    /**
     * Resolve another user who is a participant the current user may see in a course.
     *
     * @param int $userid User id.
     * @param \stdClass $course The course.
     * @param \context_course $context Its context.
     * @return \stdClass User record.
     * @throws tool_exception When the user is not a visible participant.
     */
    public static function require_participant(int $userid, \stdClass $course, \context_course $context): \stdClass {
        return engine::require_participant($userid, $course, $context);
    }

    /**
     * The result of a successful tool call.
     *
     * @param array $data Structured data conforming to the tool's output schema.
     * @param \context|null $context Context of the target, for the audit log.
     * @param int|null $courseid Course of the target, for the audit log.
     * @param string|null $objecttype Kind of object, for the audit log.
     * @param int|null $objectid Id of the object, for the audit log.
     * @return tool_result
     */
    public static function result(
        array $data,
        ?\context $context = null,
        ?int $courseid = null,
        ?string $objecttype = null,
        ?int $objectid = null
    ): tool_result {
        return (new tool_result($data))->with_target($context, $courseid, $objecttype, $objectid);
    }

    /**
     * The plan of a change: what will happen, and the function that makes it happen.
     *
     * @param string $action One sentence describing the change, shown to the user before they confirm.
     * @param array $details Further details for the preview. No secrets and no large values.
     * @param \Closure $commit Makes the change and returns api::result().
     * @return plan
     */
    public static function plan(string $action, array $details, \Closure $commit): plan {
        return new plan(['action' => $action] + $details, $commit);
    }

    /**
     * An error to report to the AI client. The message must be safe to show: no internal details.
     *
     * @param string $code Stable machine-readable error code.
     * @param string $message Actionable explanation.
     * @return tool_exception
     */
    public static function error(string $code, string $message): tool_exception {
        return new tool_exception($code, $message, 'error');
    }

    /**
     * A refusal to report to the AI client: the target is missing or the user lacks permission.
     *
     * @param string $code Stable machine-readable error code.
     * @param string $message Explanation that does not reveal whether a hidden target exists.
     * @return tool_exception
     */
    public static function denied(string $code, string $message): tool_exception {
        return new tool_exception($code, $message, 'denied');
    }

    /**
     * Turn text supplied by an AI client into clean HTML that is safe to store.
     *
     * @param string $text The text.
     * @param string $format markdown, html or plain.
     * @return string
     */
    public static function clean_html(string $text, string $format = 'markdown'): string {
        return \local_aiintegration\tools\content::to_html($text, $format);
    }
}
