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
 * Choices: a single question with a few options.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class choice extends handler {
    #[\Override]
    public function type(): string {
        return 'choice';
    }

    #[\Override]
    public function display_name(): string {
        return 'choice';
    }

    #[\Override]
    public function purpose(): string {
        return 'A choice asks the participants one question with a few options to pick from: a quick poll, or choosing '
            . 'a topic or a time. Put the question in the description. Its options cannot be changed through these '
            . 'tools afterwards, only in Moodle.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function supports_update(): bool {
        return false;
    }

    #[\Override]
    public function settings_schema(): array {
        return [
            'options' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 20,
                'items' => ['type' => 'string', 'minLength' => 1,
                    'maxLength' => 255], 'description' => 'The options to choose from.'],
            'allow_multiple' => ['type' => 'boolean',
                'description' => 'Participants may pick more than one option. Default false.'],
            'allow_change' => ['type' => 'boolean', 'description' => 'Participants may change their choice. Default true.'],
            'close_date' => ['type' => ['string', 'null'], 'maxLength' => 40,
                'description' => 'When responses stop being accepted, ISO 8601. Null or omitted for never.'],
        ];
    }

    #[\Override]
    public function required_settings(): array {
        return ['options'];
    }

    #[\Override]
    public function defaults(): array {
        return ['display' => 0, 'showresults' => 1, 'publish' => 0, 'showunanswered' => 0, 'limitanswers' => 0,
            'includeinactive' => 1, 'showpreview' => 0, 'timeopen' => 0, 'showavailable' => 0];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $options = [];
        foreach ($settings['options'] ?? [] as $option) {
            $option = content::name($option, 'option');
            if (in_array($option, $options, true)) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: the options must be different from each other.');
            }
            $options[] = $option;
        }
        return [[
            'option' => $options,
            'allowmultiple' => (int) ($settings['allow_multiple'] ?? false),
            'allowupdate' => (int) ($settings['allow_change'] ?? true),
            'timeclose' => content::date($settings['close_date'] ?? null, 'close_date'),
        ], null];
    }
}
