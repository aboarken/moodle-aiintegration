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
 * Feedback activities (surveys). Questions are added with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends handler {
    #[\Override]
    public function type(): string {
        return 'feedback';
    }

    #[\Override]
    public function display_name(): string {
        return 'feedback survey';
    }

    #[\Override]
    public function purpose(): string {
        return 'A feedback activity is a survey written by the teacher, for example a course evaluation. The new survey '
            . 'is empty: add its questions with moodle_add_feedback_question. Its settings cannot be changed through '
            . 'these tools afterwards, only in Moodle.';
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
        $date = fn(string $what) => ['type' => ['string', 'null'], 'maxLength' => 40,
            'description' => $what . ' ISO 8601. Null or omitted for none.'];
        return [
            'anonymous' => ['type' => 'boolean', 'description' => 'Whether answers are recorded without names. Default true.'],
            'allow_multiple_submissions' => ['type' => 'boolean', 'description' => 'Whether one person may answer more than '
                . 'once. Default false.'],
            'open_date' => $date('When answers start being accepted.'),
            'close_date' => $date('When answers stop being accepted.'),
            'thank_you_message' => ['type' => 'string', 'maxLength' => 2000,
                'description' => 'Plain text shown after someone has answered.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        return ['email_notification' => 0, 'autonumbering' => 1, 'site_after_submit' => '', 'publish_stats' => 0,
            'completionsubmit' => 0];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');

        $open = content::date($settings['open_date'] ?? null, 'open_date');
        $close = content::date($settings['close_date'] ?? null, 'close_date');
        if ($open && $close && $close <= $open) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: close_date must be later than open_date.');
        }
        $message = content::to_html($settings['thank_you_message'] ?? '', 'plain');
        return [[
            'anonymous' => ($settings['anonymous'] ?? true) ? FEEDBACK_ANONYMOUS_YES : FEEDBACK_ANONYMOUS_NO,
            'multiple_submit' => (int) ($settings['allow_multiple_submissions'] ?? false),
            'timeopen' => $open,
            'timeclose' => $close,
            'page_after_submit' => '',
            'page_after_submitformat' => FORMAT_HTML,
        ], function (\stdClass $info) use ($message) {
            global $CFG;
            require_once($CFG->libdir . '/filelib.php');
            // The rich text field of the feedback form, with its (empty) draft file area.
            $info->page_after_submit_editor = ['text' => $message, 'format' => FORMAT_HTML,
                'itemid' => file_get_unused_draft_itemid()];
        }];
    }
}
