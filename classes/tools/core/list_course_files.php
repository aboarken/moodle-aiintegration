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
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the files in the file and folder resources of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_files extends tool {
    /** @var int Most files returned. */
    private const MAX_FILES = 200;

    #[\Override]
    public function name(): string {
        return 'moodle_list_course_files';
    }

    #[\Override]
    public function title(): string {
        return 'List course files';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the files that are offered to students in a course through File and Folder resources: for each '
            . 'file its name, size, type, when it was changed, and the resource it belongs to. Optionally filter by part '
            . 'of the file name. Only resources the user can see are included. It does not list files embedded in '
            . 'pages, submitted by students or attached to forum posts. At most 200 files are returned.';
    }

    #[\Override]
    public function toolset(): string {
        return 'content';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'name_contains' => ['type' => 'string', 'maxLength' => 100,
                    'description' => 'Only files whose name contains this.'],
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
                'files' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'cmid' => ['type' => 'integer', 'description' => 'Course module id of the resource holding the file.'],
                            'resource_type' => ['type' => 'string', 'enum' => ['resource', 'folder']],
                            'resource_name' => ['type' => 'string'],
                            'file_name' => ['type' => 'string',
                                'description' => 'Name, with its folder path inside a folder resource.'],
                            'size' => ['type' => 'integer', 'description' => 'Bytes.'],
                            'type' => ['type' => 'string', 'description' => 'MIME type.'],
                            'modified' => helper::date_schema('When the file was last changed.'),
                        ],
                        'required' => ['cmid', 'resource_type', 'resource_name', 'file_name', 'size', 'type', 'modified'],
                    ],
                ],
                'truncated' => ['type' => 'boolean'],
            ],
            'required' => ['files', 'truncated'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        $needle = \core_text::strtolower(trim($arguments['name_contains'] ?? ''));
        $fs = get_file_storage();
        $files = [];
        $truncated = false;
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            if (
                !in_array($cm->modname, ['resource', 'folder'], true) || !$cm->uservisible
                    || !has_capability('mod/' . $cm->modname . ':view', $cm->context)
            ) {
                continue;
            }
            $stored = $fs->get_area_files($cm->context->id, 'mod_' . $cm->modname, 'content', 0, 'filepath, filename', false);
            foreach ($stored as $file) {
                $name = ltrim($file->get_filepath() . $file->get_filename(), '/');
                if ($needle !== '' && strpos(\core_text::strtolower($name), $needle) === false) {
                    continue;
                }
                if (count($files) >= self::MAX_FILES) {
                    $truncated = true;
                    break 2;
                }
                $files[] = [
                    'cmid' => (int) $cm->id,
                    'resource_type' => $cm->modname,
                    'resource_name' => helper::plain_string($cm->name, $cm->context),
                    'file_name' => $name,
                    'size' => (int) $file->get_filesize(),
                    'type' => (string) $file->get_mimetype(),
                    'modified' => helper::iso_date($file->get_timemodified()),
                ];
            }
        }
        return (new tool_result(['files' => $files, 'truncated' => $truncated]))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
