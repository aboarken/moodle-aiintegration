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

/**
 * Moodle callbacks for local_aiintegration.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the AI Integrations page to the user's preferences.
 *
 * @param navigation_node $navigation The user settings node.
 * @param stdClass $user The user whose settings are shown.
 * @param context_user $usercontext Context of that user.
 * @param stdClass $course The current course.
 * @param context_course $coursecontext Context of the current course.
 */
function local_aiintegration_extend_navigation_user_settings(
    navigation_node $navigation,
    stdClass $user,
    context_user $usercontext,
    stdClass $course,
    context_course $coursecontext
) {
    global $USER;

    // Tokens are personal: the page only ever shows the viewer's own.
    if ($user->id != $USER->id || !\local_aiintegration\permission\engine::can_use($USER)) {
        return;
    }
    $navigation->add(
        get_string('aiintegrations', 'local_aiintegration'),
        new moodle_url('/local/aiintegration/index.php'),
        navigation_node::TYPE_SETTING,
        null,
        'local_aiintegration'
    );
}
