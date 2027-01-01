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
 * Tool: grade an assignment submission.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_assignment_submission extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_grade_assignment_submission';
    }

    #[\Override]
    public function title(): string {
        return 'Grade an assignment submission';
    }

    #[\Override]
    public function description(): string {
        return 'Gives one user a grade and written feedback for an assignment, as a teacher does on the assignment\'s '
            . 'grading page. The grade appears in the gradebook and the student is notified according to the '
            . 'assignment\'s settings. Not available for assignments that use anonymous marking, a marking workflow, a '
            . 'scale, or an advanced grading method such as a rubric: grade those in Moodle. Requires permission to '
            . 'grade the assignment and access to the user\'s group.';
    }

    #[\Override]
    public function toolset(): string {
        return 'assessment';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/assign:grade'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the assignment.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the user to grade.'],
                'grade' => ['type' => 'number', 'minimum' => 0, 'description' => 'The grade, from 0 to the assignment\'s maximum.'],
            ] + content::text_arguments('feedback', 'Optional written feedback for the student.'),
            'required' => ['cmid', 'user_id', 'grade'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'cmid' => ['type' => 'integer'],
                'grade' => ['type' => 'number'],
                'max_grade' => ['type' => 'number'],
            ],
            'required' => ['user_id', 'cmid', 'grade', 'max_grade'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');

        [$assign, $cm, $course, $context] = \local_aiintegration\tools\assignments::require_gradable((int) $arguments['cmid']);
        $user = \local_aiintegration\tools\assignments::require_student($assign, (int) $arguments['user_id'], $course);
        $instance = $assign->get_instance();
        $method = get_grading_manager($context, 'mod_assign', 'submissions')->get_active_method();
        if ($instance->grade <= 0 || !empty($instance->markingworkflow) || !empty($method)) {
            throw new tool_exception('grading_not_supported', 'This assignment is not graded with a simple point grade (it is '
                . 'ungraded, uses a scale, a marking workflow or an advanced grading method). Grade it in Moodle.');
        }
        $grade = (float) $arguments['grade'];
        if ($grade > (float) $instance->grade) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: grade must be between 0 and '
                . (float) $instance->grade . '.');
        }
        $feedback = isset($arguments['feedback']) ? content::to_html($arguments['feedback'], $arguments['feedback_format']) : null;
        $comments = $assign->get_feedback_plugin_by_type('comments');
        if ($feedback !== null && (!$comments || !$comments->is_enabled())) {
            throw new tool_exception('feedback_not_supported', 'This assignment does not have feedback comments enabled. '
                . 'Leave feedback out, or enable feedback comments in the assignment settings.');
        }
        $existing = $assign->get_user_grade($user->id, false);
        $fullname = fullname($user, has_capability('moodle/site:viewfullnames', $context));
        $preview = [
            'action' => 'Grade ' . $fullname . ' with ' . $grade . ' out of ' . (float) $instance->grade . ' for the assignment "'
                . helper::plain_string($cm->name, $context) . '"' . ($feedback !== null ? ', with written feedback' : '') . '.',
            'current_grade' => $existing && $existing->grade !== null && $existing->grade >= 0 ? (float) $existing->grade : null,
            'note' => 'The student can see the grade and may be notified.',
        ];
        return new plan($preview, function () use ($assign, $cm, $course, $context, $user, $grade, $feedback, $instance) {
            $data = (object) [
                'grade' => $grade,
                'attemptnumber' => -1,
                'addattempt' => false,
                'applytoall' => false,
                'sendstudentnotifications' => $instance->sendstudentnotifications,
            ];
            if ($feedback !== null) {
                $data->assignfeedbackcomments_editor = ['text' => $feedback, 'format' => FORMAT_HTML];
            }
            $ok = $assign->save_grade($user->id, $data);
            $saved = $assign->get_user_grade($user->id, false);
            if (!$ok || !$saved || (float) $saved->grade !== $grade) {
                throw new tool_exception('grade_not_saved', 'Moodle did not save the grade.');
            }
            return (new tool_result([
                'user_id' => (int) $user->id,
                'cmid' => (int) $cm->id,
                'grade' => (float) $saved->grade,
                'max_grade' => (float) $instance->grade,
            ]))->with_target($context, (int) $course->id, 'user', (int) $user->id);
        });
    }
}
