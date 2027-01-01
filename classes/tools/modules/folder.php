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
 * Folder resources.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class folder extends handler {
    #[\Override]
    public function type(): string {
        return 'folder';
    }

    #[\Override]
    public function display_name(): string {
        return 'folder';
    }

    #[\Override]
    public function purpose(): string {
        return 'A folder groups several files under one item in the course. File contents are sent base64 encoded, so '
            . 'this suits small documents; size and file types are limited by the site.';
    }

    #[\Override]
    public function settings_schema(): array {
        return [
            'files' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => content::file_schema(),
                'description' => 'The files to put in the folder. When updating, these replace the current files.'],
        ];
    }

    #[\Override]
    public function required_settings(): array {
        return ['files'];
    }

    #[\Override]
    public function defaults(): array {
        return ['display' => 0, 'showexpanded' => (int) get_config('folder', 'showexpanded'), 'showdownloadfolder' => 1];
    }

    #[\Override]
    public function complete_for_update(\stdClass $info, \context $context): void {
        $info->files = 0;
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        if (!array_key_exists('files', $settings)) {
            return [[], null];
        }
        $files = content::validate_files($settings['files'], $context);
        return [[], function (\stdClass $data) use ($files, $creating, $context) {
            $draftid = content::store_draft($files);
            if ($creating) {
                $data->files = $draftid;
                return;
            }
            // When updating, Moodle's folder code reads the draft area from the submitted form, which does not
            // exist here, so the new files are put in place through the File API directly.
            file_save_draft_area_files($draftid, $context->id, 'mod_folder', 'content', 0, ['subdirs' => true]);
        }];
    }

    #[\Override]
    public function describe(array $settings): array {
        return isset($settings['files']) ? ['files' => array_column($settings['files'], 'name')] : [];
    }
}
