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
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the course backup files the user can restore from.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_backup_files extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_backup_files';
    }

    #[\Override]
    public function title(): string {
        return 'List course backup files';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the course backup files (.mbz) the current user can restore from: those in their own private backup '
            . 'area, and, when course_id is given, those in the backup area of that course. Each has an id to pass to '
            . 'moodle_restore_course. Backups made with moodle_backup_course appear here as well. Requires permission '
            . 'to restore courses; for a course\'s backup area, in that course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'backup';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/restore:restorecourse'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Also list the backup area of this course.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'files' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'Pass as backup_file_id to moodle_restore_course.'],
                            'name' => ['type' => 'string'],
                            'size' => ['type' => 'integer', 'description' => 'Bytes.'],
                            'created' => helper::date_schema('When the file was made.'),
                            'area' => ['type' => 'string', 'enum' => ['private', 'course']],
                        ],
                        'required' => ['id', 'name', 'size', 'created', 'area'],
                    ],
                ],
            ],
            'required' => ['files'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $USER;

        $fs = get_file_storage();
        $areas = [['private', \context_user::instance($USER->id), 'user', 'backup']];
        $target = \context_user::instance($USER->id);
        $courseid = null;
        if (isset($arguments['course_id'])) {
            [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
            engine::require_capability('moodle/restore:restorecourse', $context, 'restore this course');
            $areas[] = ['course', $context, 'backup', 'course'];
            $target = $context;
            $courseid = (int) $course->id;
        }
        $files = [];
        foreach ($areas as [$area, $context, $component, $filearea]) {
            foreach ($fs->get_area_files($context->id, $component, $filearea, false, 'timecreated DESC', false) as $file) {
                if (strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) !== 'mbz') {
                    continue;
                }
                $files[] = ['id' => (int) $file->get_id(), 'name' => $file->get_filename(), 'size' => (int) $file->get_filesize(),
                    'created' => helper::iso_date($file->get_timecreated()), 'area' => $area];
            }
        }
        return (new tool_result(['files' => array_slice($files, 0, 100)]))->with_target($target, $courseid, 'backup_files', null);
    }
}
