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
use local_aiintegration\tools\helper;

/**
 * Tool: synchronise a cohort into a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_cohort_enrolment extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_add_cohort_enrolment';
    }

    #[\Override]
    public function title(): string {
        return 'Enrol a cohort in a course';
    }

    #[\Override]
    public function description(): string {
        return 'Enrols all members of a cohort in a course and keeps it that way: people added to the cohort later are '
            . 'enrolled automatically, and people removed from it lose this enrolment. Members get the given role, '
            . 'Student unless another is named. Find the cohort with moodle_list_cohorts. Requires permission to '
            . 'configure enrolment and cohort sync in the course, and cohort sync to be enabled on the site.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:enrolconfig', 'enrol/cohort:config'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'cohort_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the cohort.'],
                'role' => ['type' => 'string', 'maxLength' => 100, 'default' => 'student',
                    'description' => 'Short name of the role the members get.'],
            ],
            'required' => ['course_id', 'cohort_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'method_id' => ['type' => 'integer'],
                'cohort' => ['type' => 'string'],
                'enrolled_users' => ['type' => 'integer', 'description' => 'Users enrolled through this cohort now.'],
            ],
            'required' => ['method_id', 'cohort', 'enrolled_users'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        engine::require_capability('moodle/course:enrolconfig', $context, 'configure enrolment in this course');
        $plugin = enrol_is_enabled('cohort') ? enrol_get_plugin('cohort') : null;
        if (!$plugin) {
            throw new tool_exception('cohort_sync_unavailable', 'Cohort sync is not enabled on this site.');
        }
        // The plugin's own rule for who may add an instance.
        if (!$plugin->can_add_instance($course->id)) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to add cohort sync to this course.',
                'denied'
            );
        }
        $id = (int) $arguments['cohort_id'];
        $cohort = $DB->get_record('cohort', ['id' => $id]);
        // A cohort this user may not see from this course is reported like one that does not exist.
        if (!$cohort || !cohort_can_view_cohort($cohort, $context)) {
            throw new tool_exception('cohort_not_accessible', 'Cohort ' . $id . ' does not exist or cannot be used in this '
                . 'course.', 'denied');
        }
        if ($DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => 'cohort', 'customint1' => $id])) {
            throw new tool_exception('already_synchronised', 'This course already enrols the members of that cohort.');
        }
        $assignable = get_assignable_roles($context, ROLENAME_SHORT);
        $roleid = array_search(trim($arguments['role']), $assignable, true);
        if ($roleid === false) {
            throw new tool_exception('role_not_assignable', 'You cannot give that role in this course. The roles you can '
                . 'assign are: ' . implode(', ', $assignable) . '.', 'denied');
        }
        $members = $DB->count_records('cohort_members', ['cohortid' => $id]);
        $name = helper::plain_string($cohort->name, $context);
        $preview = [
            'action' => 'Enrol the ' . $members . ' members of the cohort "' . $name . '" in the course "'
                . helper::plain_string($course->fullname, $context) . '" as ' . trim($arguments['role']) . '.',
            'ongoing' => 'Later changes to the cohort change who is enrolled.',
        ];
        return new plan($preview, function () use ($plugin, $course, $context, $id, $roleid, $name) {
            global $DB;
            $instance = $plugin->add_instance($course, ['customint1' => $id, 'roleid' => $roleid, 'customint2' => 0,
                'status' => ENROL_INSTANCE_ENABLED, 'name' => '']);
            if (!$instance) {
                throw new tool_exception('method_not_added', 'Moodle did not add the cohort sync.');
            }
            return (new tool_result(['method_id' => (int) $instance, 'cohort' => $name,
                'enrolled_users' => $DB->count_records('user_enrolments', ['enrolid' => $instance])]))
                ->with_target($context, (int) $course->id, 'enrol', (int) $instance);
        });
    }
}
