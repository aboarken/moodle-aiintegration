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
 * Forums.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum extends handler {
    /** @var int[] Subscription modes by name. */
    private const SUBSCRIPTION = ['optional' => 0, 'forced' => 1, 'auto' => 2, 'disabled' => 3];

    #[\Override]
    public function type(): string {
        return 'forum';
    }

    #[\Override]
    public function display_name(): string {
        return 'forum';
    }

    #[\Override]
    public function purpose(): string {
        return 'A forum is a place for discussions among the course participants.';
    }

    #[\Override]
    public function settings_schema(): array {
        return [
            'forum_type' => ['type' => 'string', 'enum' => ['general', 'qanda', 'eachuser', 'blog'],
                'description' => 'general: open discussions (default). qanda: students must post before seeing other '
                    . 'answers. eachuser: each person starts one discussion. blog: discussions shown like a blog. '
                    . 'Can only be set when creating.'],
            'subscription' => ['type' => 'string', 'enum' => ['optional', 'forced', 'auto', 'disabled'],
                'description' => 'Email subscription: optional (default), forced (everyone, cannot unsubscribe), auto '
                    . '(everyone at first, can unsubscribe), disabled.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        return ['type' => 'general', 'assessed' => 0, 'scale' => 0, 'forcesubscribe' => 0, 'grade_forum' => 0,
            'trackingtype' => 1, 'maxbytes' => 0, 'maxattachments' => 9];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        if (array_key_exists('forum_type', $settings)) {
            if (!$creating) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: forum_type can only be set when creating.');
            }
            $data['type'] = $settings['forum_type'];
        }
        if (array_key_exists('subscription', $settings)) {
            $data['forcesubscribe'] = self::SUBSCRIPTION[$settings['subscription']];
        }
        return [$data, null];
    }
}
