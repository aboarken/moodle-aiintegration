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
 * Tool: start a course backup in the background.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_course extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_backup_course';
    }

    #[\Override]
    public function title(): string {
        return 'Back up course';
    }

    #[\Override]
    public function description(): string {
        return 'Starts a backup of a whole course. The backup runs in the background and can take minutes; this tool '
            . 'returns a job id at once, and moodle_get_job_status reports when it is finished. The backup file is kept '
            . 'in Moodle (the course\'s backup area, or the user\'s private backup area when it holds no user data), '
            . 'where the user can download or restore it; it is not returned here. What the backup contains follows '
            . 'the site\'s backup settings and the user\'s permissions. Requires permission to back up the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'backup';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/backup:backupcourse'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course to back up.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'job_id' => ['type' => 'integer', 'description' => 'Pass to moodle_get_job_status.'],
                'job_status' => ['type' => 'string', 'enum' => ['queued']],
                'note' => ['type' => 'string'],
            ],
            'required' => ['job_id', 'job_status', 'note'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!\local_aiintegration\job\backup_course::is_allowed($context)) {
            throw new tool_exception('permission_denied', 'You do not have permission to back up this course.', 'denied');
        }
        $preview = [
            'action' => 'Start a backup of the course "' . helper::plain_string($course->fullname, $context)
                . '" in the background. The file is kept in a backup area in Moodle.',
            'course_id' => (int) $course->id,
        ];
        $courseid = (int) $course->id;
        return new plan($preview, function () use ($courseid, $context, $identity) {
            $job = \local_aiintegration\job\manager::queue('backup_course', ['course_id' => $courseid], $identity, $courseid);
            return (new tool_result([
                'job_id' => (int) $job->id,
                'job_status' => 'queued',
                'note' => 'The backup has been queued, not made yet. Check it with moodle_get_job_status.',
            ]))->with_target($context, $courseid, 'job', (int) $job->id);
        });
    }
}
