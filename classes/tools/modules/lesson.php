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
 * Lessons. Pages are added with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lesson extends handler {
    #[\Override]
    public function type(): string {
        return 'lesson';
    }

    #[\Override]
    public function display_name(): string {
        return 'lesson';
    }

    #[\Override]
    public function purpose(): string {
        return 'A lesson leads students through a series of pages, some with content and some with a question that '
            . 'decides where they go next. The new lesson is empty: add its pages in order with moodle_add_lesson_page. '
            . 'Its settings cannot be changed through these tools afterwards, only in Moodle.';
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
            'practice' => ['type' => 'boolean', 'description' => 'True for a practice lesson that is not graded. Default false.'],
            'allow_retakes' => ['type' => 'boolean', 'description' => 'Whether students may take the lesson again. Default false.'],
            'time_limit_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440,
                'description' => 'Time limit in minutes. 0 or omitted for none.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        $config = get_config('mod_lesson');
        // The values Moodle's lesson form submits when nothing is changed.
        return [
            'progressbar' => $config->progressbar ?? 0, 'ongoing' => $config->ongoing ?? 0,
            'displayleft' => $config->displayleftmenu ?? 0, 'displayleftif' => $config->displayleftif ?? 0,
            'slideshow' => $config->slideshow ?? 0, 'maxanswers' => $config->maxanswers ?? 5,
            'feedback' => $config->defaultfeedback ?? 0, 'activitylink' => 0, 'available' => 0, 'deadline' => 0,
            'usepassword' => 0, 'password' => '', 'dependency' => 0, 'timespent' => 0, 'completed' => 0,
            'gradebetterthan' => 0, 'modattempts' => $config->modattempts ?? 0, 'review' => $config->displayreview ?? 0,
            'maxattempts' => $config->maximumnumberofattempts ?? 1, 'nextpagedefault' => $config->defaultnextpage ?? 0,
            'maxpages' => $config->numberofpagestoshow ?? 1, 'custom' => $config->customscoring ?? 1,
            'usemaxgrade' => $config->handlingofretakes ?? 0, 'minquestions' => $config->minimumnumberofquestions ?? 0,
            'grade' => 100, 'timelimit' => 0, 'allowofflineattempts' => 0,
        ];
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [
            'practice' => (int) ($settings['practice'] ?? false),
            'retake' => (int) ($settings['allow_retakes'] ?? false),
            'timelimit' => (int) ($settings['time_limit_minutes'] ?? 0) * MINSECS,
        ];
        return [$data, function (\stdClass $info) {
            global $CFG;
            require_once($CFG->libdir . '/filelib.php');
            // The lesson form always submits a draft area for the optional linked media, here an empty one.
            $info->mediafile = file_get_unused_draft_itemid();
        }];
    }
}
