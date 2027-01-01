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
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: restore a backup made with moodle_backup_course into a new course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_course extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_restore_course';
    }

    #[\Override]
    public function title(): string {
        return 'Restore a course backup into a new course';
    }

    #[\Override]
    public function description(): string {
        return 'Restores a course backup into a new, hidden course. The backup is either one the current user made with '
            . 'moodle_backup_course (give the id of that finished job), or a backup file that is already in Moodle, in the '
            . 'user\'s private backup area or the backup area of a course they may restore (give its id from '
            . 'moodle_list_backup_files). The restore runs in the background and can take minutes; this tool returns a '
            . 'job id, and moodle_get_job_status reports the new course when it is done. Sections, activities and '
            . 'settings are restored, without students or their work. To reuse a course that still exists, '
            . 'moodle_copy_course is simpler. Requires permission to restore and to create courses in the target '
            . 'category.';
    }

    #[\Override]
    public function toolset(): string {
        return 'backup';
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
        return ['moodle/restore:restorecourse', 'moodle/course:create'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'backup_job_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Job id of a finished backup made with moodle_backup_course. Give this or backup_file_id.'],
                'backup_file_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Instead: id of a backup file from moodle_list_backup_files.'],
                'full_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 254,
                    'description' => 'Full name of the new course.'],
                'short_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100,
                    'description' => 'Short name of the new course. Must not be used by another course.'],
                'category_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Category for the new course.'],
            ],
            'required' => ['full_name', 'short_name', 'category_id'],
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
        if (isset($arguments['backup_job_id']) === isset($arguments['backup_file_id'])) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: give exactly one of backup_job_id and '
                . 'backup_file_id.');
        }
        $params = [
            'backup_job_id' => (int) ($arguments['backup_job_id'] ?? 0),
            'backup_file_id' => (int) ($arguments['backup_file_id'] ?? 0),
            'full_name' => content::name($arguments['full_name'], 'full_name'),
            'short_name' => content::name($arguments['short_name'], 'short_name'),
            'category_id' => (int) $arguments['category_id'],
        ];
        [$file, $category] = \local_aiintegration\job\restore_course::check($params);
        $preview = [
            'action' => 'Restore the backup "' . $file->get_filename() . '" into a new, hidden course "' . $params['full_name']
                . '" (' . $params['short_name'] . ') in the category "'
                . helper::plain_string($category->name, $category->get_context()) . '".',
            'includes' => 'Sections, activities, resources and settings. No students, enrolments, grades or submissions.',
        ];
        return new plan($preview, function () use ($params, $identity, $category) {
            $job = \local_aiintegration\job\manager::queue('restore_course', $params, $identity, null);
            return (new tool_result([
                'job_id' => (int) $job->id,
                'job_status' => 'queued',
                'note' => 'The restore has been queued, not made yet. Check it with moodle_get_job_status.',
            ]))->with_target($category->get_context(), null, 'job', (int) $job->id);
        });
    }
}
