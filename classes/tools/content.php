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

use local_aiintegration\config;
use local_aiintegration\execution\tool_exception;

/**
 * Handling of content supplied by an AI client: rich text, dates and files.
 *
 * Everything that arrives here may have been influenced by untrusted text the AI model read, so rich text is
 * always cleaned before it is stored and files are validated before they are accepted.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content {
    /** @var string[] Detected content types that are never accepted, whatever the file is called. */
    private const FORBIDDEN_TYPES = ['application/x-dosexec', 'application/x-executable', 'application/x-sharedlib',
        'application/x-mach-binary', 'text/x-php', 'text/x-shellscript', 'application/x-msdownload'];

    /**
     * JSON Schema properties for a rich text argument and its format.
     *
     * @param string $name Name of the text argument.
     * @param string $what What the text is.
     * @return array
     */
    public static function text_arguments(string $name, string $what): array {
        return [
            $name => ['type' => 'string', 'maxLength' => 100000, 'description' => $what],
            $name . '_format' => ['type' => 'string', 'enum' => ['markdown', 'html', 'plain'], 'default' => 'markdown',
                'description' => 'How ' . $name . ' is written. HTML is cleaned: scripts and unsafe markup are removed.'],
        ];
    }

    /**
     * Turn text supplied by a client into clean HTML that is safe to store and to show unfiltered.
     *
     * Moodle shows some teacher-authored content without cleaning it, because teachers are trusted. Content
     * arriving through an AI assistant does not deserve that trust, so it is purified here, once, on the way in.
     *
     * @param string $text The text.
     * @param string $format markdown, html or plain.
     * @return string HTML.
     */
    public static function to_html(string $text, string $format): string {
        if (trim($text) === '') {
            return '';
        }
        if ($format === 'markdown') {
            $html = markdown_to_html($text);
        } else if ($format === 'plain') {
            $html = text_to_html($text, null, false, true);
        } else {
            $html = $text;
        }
        return clean_text($html, FORMAT_HTML);
    }

    /**
     * Clean a short name or title.
     *
     * @param string $name The value.
     * @param string $what Name of the argument, for the error message.
     * @return string
     * @throws tool_exception When nothing is left after cleaning.
     */
    public static function name(string $name, string $what = 'name'): string {
        $name = trim(preg_replace('/\s+/', ' ', clean_param($name, PARAM_TEXT)));
        if ($name === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: ' . $what . ' must not be empty.');
        }
        return \core_text::substr($name, 0, 255);
    }

    /**
     * Parse an ISO 8601 date or date-time. A value without a time zone is read as UTC.
     *
     * @param string|null $value The value; null or empty means "not set".
     * @param string $name Name of the argument, for the error message.
     * @return int Unix timestamp, or 0 when not set.
     * @throws tool_exception When the value is not a date.
     */
    public static function date(?string $value, string $name): int {
        if ($value === null || trim($value) === '') {
            return 0;
        }
        $pattern = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/';
        if (preg_match($pattern, trim($value))) {
            try {
                return (new \DateTimeImmutable(trim($value), new \DateTimeZone('UTC')))->getTimestamp();
            } catch (\Exception $e) {
                // Falls through to the error below.
                unset($e);
            }
        }
        throw new tool_exception('invalid_arguments', 'Invalid arguments: "' . $name
            . '" must be an ISO 8601 date such as 2027-01-15 or 2027-01-15T09:00:00Z.');
    }

    /**
     * JSON Schema of one uploaded file.
     *
     * @return array
     */
    public static function file_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200,
                    'description' => 'File name with extension, for example "Syllabus.pdf". No folders.'],
                'content_base64' => ['type' => 'string', 'minLength' => 1, 'description' => 'The file content, base64 encoded.'],
            ],
            'required' => ['name', 'content_base64'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Validate uploaded files without storing them.
     *
     * @param array $files Files as described by file_schema().
     * @param \context $context Where the files will be used, for the size limit.
     * @return array[] One entry per file: name, content (decoded) and size.
     * @throws tool_exception When a file is not acceptable.
     */
    public static function validate_files(array $files, \context $context): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $allowed = array_filter(array_map('trim', explode(',', strtolower((string) config::get('allowedfileextensions')))));
        $limit = min(max(0, config::get_int('maxuploadbytes')), (int) get_user_max_upload_file_size($context));
        $clean = [];
        $names = [];
        foreach ($files as $file) {
            $name = clean_param($file['name'], PARAM_FILE);
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name === '' || $name !== trim($file['name']) || $extension === '') {
                throw new tool_exception('invalid_file', 'File name "' . s($file['name']) . '" is not acceptable. Use a '
                    . 'simple name with an extension and no folders.');
            }
            if (!in_array($extension, $allowed, true)) {
                throw new tool_exception('invalid_file', 'Files of type .' . $extension . ' are not allowed. Allowed types: '
                    . implode(', ', $allowed) . '.');
            }
            if (isset($names[strtolower($name)])) {
                throw new tool_exception('invalid_file', 'Two files have the same name: ' . $name . '.');
            }
            $names[strtolower($name)] = true;
            $data = base64_decode($file['content_base64'], true);
            if ($data === false || $data === '') {
                throw new tool_exception('invalid_file', 'The content of ' . $name . ' is not valid base64.');
            }
            if (strlen($data) > $limit) {
                throw new tool_exception('invalid_file', $name . ' is too large: ' . strlen($data) . ' bytes. The limit is '
                    . $limit . ' bytes.');
            }
            if (self::looks_like_program($data)) {
                throw new tool_exception('invalid_file', 'The content of ' . $name . ' looks like a program or script and '
                    . 'is not accepted.');
            }
            $clean[] = ['name' => $name, 'content' => $data, 'size' => strlen($data)];
        }
        return $clean;
    }

    /**
     * Whether content is a program or script, whatever its file name says.
     *
     * @param string $data The content.
     * @return bool
     */
    public static function looks_like_program(string $data): bool {
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: '';
        return in_array($detected, self::FORBIDDEN_TYPES, true);
    }

    /**
     * The file extensions an AI assistant may upload, in lower case.
     *
     * @return string[]
     */
    public static function allowed_extensions(): array {
        return array_values(array_filter(array_map('trim', explode(
            ',',
            strtolower((string) config::get('allowedfileextensions'))
        ))));
    }

    /**
     * Store validated files in a new draft area of the current user, scanning each for viruses.
     *
     * @param array[] $files Files as returned by validate_files().
     * @return int Draft item id.
     * @throws tool_exception When the antivirus scanner rejects a file.
     */
    public static function store_draft(array $files): int {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');

        $itemid = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        foreach ($files as $file) {
            try {
                \core\antivirus\manager::scan_data($file['content']);
            } catch (\core\antivirus\scanner_exception $e) {
                throw new tool_exception('invalid_file', 'The antivirus scanner rejected ' . $file['name'] . '.');
            }
            $fs->create_file_from_string([
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => $file['name'],
                // Moodle treats a file without an owner as the site's own, and trusts it accordingly.
                'userid' => $USER->id,
                'author' => fullname($USER),
                'license' => $CFG->sitedefaultlicense ?? 'unknown',
            ], $file['content']);
        }
        return $itemid;
    }
}
