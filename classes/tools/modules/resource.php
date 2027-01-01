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
 * File resources.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resource extends handler {
    #[\Override]
    public function type(): string {
        return 'resource';
    }

    #[\Override]
    public function display_name(): string {
        return 'file';
    }

    #[\Override]
    public function purpose(): string {
        return 'A file resource puts one file in the course for students to open or download. The file content is sent '
            . 'base64 encoded, so this suits small documents; size and file types are limited by the site.';
    }

    #[\Override]
    public function settings_schema(): array {
        return ['file' => content::file_schema()];
    }

    #[\Override]
    public function required_settings(): array {
        return ['file'];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        return ['display' => RESOURCELIB_DISPLAY_AUTO, 'printintro' => 0, 'showsize' => 0, 'showtype' => 0];
    }

    #[\Override]
    public function complete_for_update(\stdClass $info, \context $context): void {
        self::restore_display_options($info);
        // No draft area means: keep the current file.
        $info->files = 0;
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        if (!array_key_exists('file', $settings)) {
            return [[], null];
        }
        $files = content::validate_files([$settings['file']], $context);
        return [[], function (\stdClass $data) use ($files) {
            $data->files = content::store_draft($files);
        }];
    }

    #[\Override]
    public function describe(array $settings): array {
        return isset($settings['file']) ? ['file' => $settings['file']['name']] : [];
    }
}
