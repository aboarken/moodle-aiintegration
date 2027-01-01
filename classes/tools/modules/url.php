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
 * URL resources.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url extends handler {
    #[\Override]
    public function type(): string {
        return 'url';
    }

    #[\Override]
    public function display_name(): string {
        return 'URL';
    }

    #[\Override]
    public function purpose(): string {
        return 'A URL resource is a link in the course to a web page elsewhere.';
    }

    #[\Override]
    public function settings_schema(): array {
        return [
            'url' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 1333,
                'description' => 'The web address to link to, starting with https:// or http://.'],
        ];
    }

    #[\Override]
    public function required_settings(): array {
        return ['url'];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        return ['display' => RESOURCELIB_DISPLAY_AUTO];
    }

    #[\Override]
    public function complete_for_update(\stdClass $info, \context $context): void {
        self::restore_display_options($info);
        $index = 0;
        foreach (empty($info->parameters) ? [] : (array) unserialize_array($info->parameters) as $parameter => $variable) {
            $info->{'parameter_' . $index} = $parameter;
            $info->{'variable_' . $index} = $variable;
            $index++;
        }
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        if (array_key_exists('url', $settings)) {
            $url = trim($settings['url']);
            if (!preg_match('#^https?://#i', $url) || clean_param($url, PARAM_URL) !== $url) {
                throw new tool_exception(
                    'invalid_arguments',
                    'Invalid arguments: url must be a valid web address starting with https:// or http://.'
                );
            }
            $data['externalurl'] = $url;
        }
        return [$data, null];
    }
}
