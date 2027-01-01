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

namespace local_aiintegration\tools\modules;

use local_aiintegration\execution\tool_exception;
use local_aiintegration\tools\content;

/**
 * Page resources.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page extends handler {
    #[\Override]
    public function type(): string {
        return 'page';
    }

    #[\Override]
    public function display_name(): string {
        return 'page';
    }

    #[\Override]
    public function purpose(): string {
        return 'A page shows text, written here, on its own screen in the course: instructions, reading notes, a syllabus.';
    }

    #[\Override]
    public function settings_schema(): array {
        return content::text_arguments('content', 'The text of the page.');
    }

    #[\Override]
    public function required_settings(): array {
        return ['content'];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        return ['display' => RESOURCELIB_DISPLAY_AUTO, 'printintro' => 0, 'printlastmodified' => 1];
    }

    #[\Override]
    public function complete_for_update(\stdClass $info, \context $context): void {
        self::restore_display_options($info);
        // With no draft area, Moodle keeps the files already embedded in the page.
        $info->page = ['text' => $info->content, 'format' => $info->contentformat, 'itemid' => 0];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        if (array_key_exists('content', $settings)) {
            $html = content::to_html($settings['content'], $settings['content_format'] ?? 'markdown');
            if ($html === '') {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: content must not be empty.');
            }
            $data['content'] = $html;
            $data['contentformat'] = FORMAT_HTML;
        }
        return [$data, null];
    }
}
