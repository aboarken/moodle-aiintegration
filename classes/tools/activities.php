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
 * Resolving an activity of a given type in which the user holds a capability.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activities {
    /**
     * Resolve an activity the current user can see, require its type and a capability in it, and load its record.
     *
     * @param int $cmid Course module id.
     * @param string $type Module name, for example lesson.
     * @param string $label What the type is called in messages, for example "a lesson".
     * @param string $capability Capability required in the activity.
     * @param string $action What the user is trying to do, for the error message.
     * @return array [\stdClass module record, \cm_info cm, \stdClass course, \context_module context]
     * @throws tool_exception When the activity is missing, of another type, or the capability is missing.
     */
    public static function resolve(int $cmid, string $type, string $label, string $capability, string $action): array {
        global $DB;

        [$cm, $course, $context] = engine::require_activity_access($cmid);
        if ($cm->modname !== $type) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . $cmid . ' is not ' . $label . '.');
        }
        engine::require_capability($capability, $context, $action);
        $record = $DB->get_record($type, ['id' => $cm->instance], '*', MUST_EXIST);
        return [$record, $cm, $course, $context];
    }

    /**
     * Shorten rich text to one plain line for a preview.
     *
     * @param string $html HTML.
     * @param int $length Longest result.
     * @return string
     */
    public static function excerpt(string $html, int $length = 300): string {
        $text = html_entity_decode(strip_tags(str_replace('>', '> ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return \core_text::substr(trim(preg_replace('/\s+/', ' ', $text)), 0, $length);
    }
}
