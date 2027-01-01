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
 * Tool: the text of a file in a file or folder resource.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_file_text extends tool {
    /** @var int Largest file whose text is returned, in bytes. */
    private const MAX_BYTES = 102400;

    /** @var string[] MIME types, besides text/*, that are text. */
    private const TEXT_TYPES = ['application/json', 'application/xml', 'application/csv', 'application/x-csv',
        'application/javascript', 'application/x-yaml'];

    #[\Override]
    public function name(): string {
        return 'moodle_get_file_text';
    }

    #[\Override]
    public function title(): string {
        return 'Read a text file from a course';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the text of one file from a File or Folder resource, identified by the resource\'s cmid and the '
            . 'file name as listed by moodle_list_course_files. It reads plain text formats (text, Markdown, CSV, HTML, '
            . 'JSON, XML) up to 100 KB, and the text of Word (.docx), PowerPoint (.pptx) and OpenDocument (.odt, .odp) '
            . 'files, without their layout, images or tables structure, cut off after 100,000 characters. For anything '
            . 'else, such as PDF, older Office formats and spreadsheets, only the file\'s size and type are reported.';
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
                'cmid' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Course module id of the File or Folder resource.'],
                'file_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500,
                    'description' => 'File name as listed, including its folder path inside a folder resource.'],
            ],
            'required' => ['cmid', 'file_name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'file_name' => ['type' => 'string'],
                'size' => ['type' => 'integer'],
                'type' => ['type' => 'string'],
                'text' => ['type' => ['string', 'null'],
                    'description' => helper::untrusted('The content.') . ' Null when the file is not a readable text file.'],
                'reason' => ['type' => ['string', 'null'], 'description' => 'Why no text is returned, when text is null.'],
            ],
            'required' => ['file_name', 'size', 'type', 'text', 'reason'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['cmid']);
        if (!in_array($cm->modname, ['resource', 'folder'], true)) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: activity ' . (int) $cm->id
                . ' is not a File or Folder resource.');
        }
        engine::require_capability('mod/' . $cm->modname . ':view', $context, 'view this resource');

        // The name is matched against the files of this one resource only; it is never used as a path.
        $wanted = ltrim($arguments['file_name'], '/');
        $found = null;
        $stored = get_file_storage()->get_area_files(
            $context->id,
            'mod_' . $cm->modname,
            'content',
            0,
            'filepath, filename',
            false
        );
        foreach ($stored as $file) {
            if (ltrim($file->get_filepath() . $file->get_filename(), '/') === $wanted) {
                $found = $file;
                break;
            }
        }
        if (!$found) {
            throw new tool_exception('file_not_found', 'This resource has no file with that name. Use moodle_list_course_files '
                . 'to see the exact names.');
        }
        $type = (string) $found->get_mimetype();
        $size = (int) $found->get_filesize();
        $text = null;
        $reason = null;
        $extension = strtolower(pathinfo($found->get_filename(), PATHINFO_EXTENSION));
        if (in_array($extension, \local_aiintegration\tools\documents::EXTENSIONS, true)) {
            if ($size > \local_aiintegration\tools\documents::MAX_FILE_BYTES) {
                $reason = 'Larger than ' . \local_aiintegration\tools\documents::MAX_FILE_BYTES . ' bytes.';
            } else {
                $text = \local_aiintegration\tools\documents::text($found);
                $reason = $text === null ? 'The text of this document could not be read.' : null;
            }
        } else if (strpos($type, 'text/') !== 0 && !in_array($type, self::TEXT_TYPES, true)) {
            $reason = 'Not a format this tool can read.';
        } else if ($size > self::MAX_BYTES) {
            $reason = 'Larger than ' . self::MAX_BYTES . ' bytes.';
        } else {
            $text = \core_text::convert($found->get_content(), mb_detect_encoding(
                $found->get_content(),
                ['UTF-8', 'ISO-8859-1'],
                true
            ) ?: 'UTF-8', 'UTF-8');
            $text = clean_param($text, PARAM_RAW);
        }
        return (new tool_result(['file_name' => $wanted, 'size' => $size, 'type' => $type, 'text' => $text, 'reason' => $reason]))
            ->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
