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
 * Quizzes. Questions are added with a separate tool.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz extends handler {
    #[\Override]
    public function type(): string {
        return 'quiz';
    }

    #[\Override]
    public function display_name(): string {
        return 'quiz';
    }

    #[\Override]
    public function purpose(): string {
        return 'A quiz is a set of questions that Moodle marks automatically. The new quiz is empty: add questions with '
            . 'moodle_add_quiz_question. Its settings cannot be changed through these tools afterwards, only in Moodle.';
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
            'open_date' => $date('When the quiz opens for attempts.'),
            'close_date' => $date('When the quiz closes.'),
            'time_limit_minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440,
                'description' => 'Time limit for one attempt in minutes. 0 or omitted for no limit.'],
            'attempts_allowed' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10,
                'description' => 'How many attempts each student may make. 0 or omitted for unlimited.'],
            'max_grade' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000, 'description' => 'Maximum grade. Default 100.'],
        ];
    }

    #[\Override]
    public function defaults(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        // The values Moodle's quiz form submits when nothing is changed.
        $defaults = [
            'timeopen' => 0, 'timeclose' => 0, 'preferredbehaviour' => 'deferredfeedback', 'attempts' => 0,
            'attemptonlast' => 0, 'grademethod' => QUIZ_GRADEHIGHEST, 'decimalpoints' => 2, 'questiondecimalpoints' => -1,
            'questionsperpage' => 1, 'shuffleanswers' => 1, 'sumgrades' => 0, 'grade' => 100, 'timelimit' => 0,
            'overduehandling' => 'autosubmit', 'graceperiod' => 0, 'quizpassword' => '', 'subnet' => '',
            'browsersecurity' => '-', 'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0, 'showblocks' => 0,
            'navmethod' => QUIZ_NAVMETHOD_FREE, 'canredoquestions' => 0,
        ];
        foreach (
            ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer',
                'overallfeedback'] as $what
        ) {
            foreach (['during', 'immediately', 'open', 'closed'] as $when) {
                $defaults[$what . $when] = (int) !($what === 'overallfeedback' && $when === 'during');
            }
        }
        return $defaults;
    }

    #[\Override]
    public function prepare(array $settings, bool $creating, \context $context): array {
        $data = [];
        $open = content::date($settings['open_date'] ?? null, 'open_date');
        $close = content::date($settings['close_date'] ?? null, 'close_date');
        if ($open && $close && $close <= $open) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: close_date must be later than open_date.');
        }
        $data['timeopen'] = $open;
        $data['timeclose'] = $close;
        $data['timelimit'] = (int) ($settings['time_limit_minutes'] ?? 0) * MINSECS;
        $data['attempts'] = (int) ($settings['attempts_allowed'] ?? 0);
        $data['grade'] = (float) ($settings['max_grade'] ?? 100);
        return [$data, null];
    }
}
