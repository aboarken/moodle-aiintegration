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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: remove a user's manual enrolment from a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unenrol_user extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_unenrol_user';
    }

    #[\Override]
    public function title(): string {
        return 'Unenrol user';
    }

    #[\Override]
    public function description(): string {
        return 'Removes a user\'s manual enrolment from a course. The user loses access to the course, and depending on '
            . 'the site settings their grades, group memberships and other data in that course may be removed with it. '
            . 'To keep the data and only block access, use moodle_enrol_user with suspended true instead. Only enrolments '
            . 'made with the manual method can be removed here; the current user cannot unenrol themselves. Requires '
            . 'permission to unenrol users manually in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'users';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['enrol/manual:unenrol'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user to unenrol.'],
            ],
            'required' => ['course_id', 'user_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'full_name' => ['type' => 'string'],
                'course_id' => ['type' => 'integer'],
                'still_enrolled_by_other_methods' => ['type' => 'boolean'],
            ],
            'required' => ['user_id', 'full_name', 'course_id', 'still_enrolled_by_other_methods'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB, $USER;

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('enrol/manual:unenrol', $context, 'unenrol users');
        [$plugin, $instance] = enrol_user::manual_instance($course);
        $userid = (int) $arguments['user_id'];
        if ($userid == $USER->id) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: you cannot unenrol yourself through this tool.');
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        $enrolment = $user ? $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]) : false;
        if (!$enrolment) {
            throw new tool_exception(
                'not_manually_enrolled',
                'User ' . $userid . ' has no manual enrolment in this course.',
                'denied'
            );
        }
        $name = fullname($user, has_capability('moodle/site:viewfullnames', $context));
        $preview = [
            'action' => 'Unenrol ' . $name . ' from the course "' . helper::plain_string($course->fullname, $context) . '".',
            'user_id' => $userid,
            'course_id' => (int) $course->id,
            'consequences' => 'The user loses access. Their grades and other data in the course may be removed, depending on '
                . 'the site settings.',
        ];
        return new plan($preview, function () use ($plugin, $instance, $userid, $name, $course, $context) {
            global $DB;

            $plugin->unenrol_user($instance, $userid);
            if ($DB->record_exists('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid])) {
                throw new tool_exception('unenrol_failed', 'Moodle did not remove the enrolment.');
            }
            return (new tool_result([
                'user_id' => $userid,
                'full_name' => $name,
                'course_id' => (int) $course->id,
                'still_enrolled_by_other_methods' => is_enrolled($context, $userid),
            ]))->with_target($context, (int) $course->id, 'user', $userid);
        });
    }
}
