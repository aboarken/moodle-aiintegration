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
 * Text and media areas (labels).
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class label extends handler {
    #[\Override]
    public function type(): string {
        return 'label';
    }

    #[\Override]
    public function display_name(): string {
        return 'text and media area';
    }

    #[\Override]
    public function purpose(): string {
        return 'A text and media area (formerly "label") shows text directly on the course page, between other items: '
            . 'a heading, a short note, a reminder.';
    }

    #[\Override]
    public function has_name(): bool {
        return false;
    }

    #[\Override]
    public function settings_schema(): array {
        return content::text_arguments('text', 'The text to show on the course page.');
    }

    #[\Override]
    public function required_settings(): array {
        return ['text'];
    }

    #[\Override]
    public function defaults(): array {
        return ['showdescription' => 1, 'name' => ''];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        if (array_key_exists('text', $settings)) {
            $html = content::to_html($settings['text'], $settings['text_format'] ?? 'markdown');
            if ($html === '') {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: text must not be empty.');
            }
            $data['intro'] = $html;
            $data['introformat'] = FORMAT_HTML;
        }
        return [$data, null];
    }
}
