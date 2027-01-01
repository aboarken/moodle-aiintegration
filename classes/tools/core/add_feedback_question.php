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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;

/**
 * Tool: add a question to a feedback survey.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_feedback_question extends write_tool {
    /** @var string[] Feedback item types, by the name used in this tool. */
    private const TYPES = ['multichoice' => 'multichoice', 'text' => 'textfield', 'longtext' => 'textarea',
        'number' => 'numeric', 'label' => 'label'];

    #[\Override]
    public function name(): string {
        return 'moodle_add_feedback_question';
    }

    #[\Override]
    public function title(): string {
        return 'Add a question to a feedback survey';
    }

    #[\Override]
    public function description(): string {
        return 'Adds one item to the end of a Feedback activity (a survey): multichoice (give "options"; one answer '
            . 'unless allow_multiple), text (a short answer), longtext (a paragraph), number (optionally within a '
            . 'range), or label (text shown between questions, not a question). Add the items in order, one per call. '
            . 'Other item types, page breaks, dependencies, and editing or removing items are done in Moodle. Requires '
            . 'permission to edit the survey\'s questions.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/feedback:edititems'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'feedback_cmid' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Course module id of the feedback activity.'],
                'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES)],
                'question' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255,
                    'description' => 'The question, plain text. For a label: the text to show (up to 255 characters).'],
                'required' => ['type' => 'boolean', 'default' => false, 'description' => 'Whether an answer is required.'],
                'options' => ['type' => 'array', 'minItems' => 2, 'maxItems' => 30,
                    'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'description' => 'For multichoice: the options.'],
                'allow_multiple' => ['type' => 'boolean', 'default' => false,
                    'description' => 'For multichoice: whether several options may be ticked.'],
                'minimum' => ['type' => 'number', 'description' => 'For number: smallest accepted value.'],
                'maximum' => ['type' => 'number', 'description' => 'For number: largest accepted value.'],
            ],
            'required' => ['feedback_cmid', 'type', 'question'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'item_id' => ['type' => 'integer'],
                'feedback_cmid' => ['type' => 'integer'],
                'position' => ['type' => 'integer', 'description' => 'Position of the item in the survey.'],
            ],
            'required' => ['item_id', 'feedback_cmid', 'position'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG;
        require_once($CFG->dirroot . '/mod/feedback/lib.php');

        [$feedback, $cm, $course, $context] = \local_aiintegration\tools\activities::resolve(
            (int) $arguments['feedback_cmid'],
            'feedback',
            'a feedback activity',
            'mod/feedback:edititems',
            'edit the questions of this survey'
        );
        $type = $arguments['type'];
        $question = trim(clean_param($arguments['question'], PARAM_TEXT));
        if ($question === '') {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: question must not be empty.');
        }

        // The values Moodle's own item editing form submits; "presentation" is how each item type stores its options.
        $item = ['id' => 0, 'feedback' => $feedback->id, 'template' => 0, 'name' => $question, 'label' => '',
            'presentation' => '', 'typ' => self::TYPES[$type], 'hasvalue' => 0, 'required' => (int) $arguments['required'],
            'dependitem' => 0, 'dependvalue' => '', 'options' => ''];
        $details = [];
        if ($type === 'multichoice') {
            $options = [];
            foreach ($arguments['options'] ?? [] as $option) {
                $option = trim(clean_param($option, PARAM_TEXT));
                // The separators of the storage format cannot be part of an option.
                if (
                    $option === '' || strpbrk($option, "|\n") !== false || str_contains($option, '>>>>>')
                        || str_contains($option, '<<<<<') || in_array($option, $options, true)
                ) {
                    throw new tool_exception('invalid_arguments', 'Invalid arguments: options must be different, not empty, '
                        . 'and must not contain "|".');
                }
                $options[] = $option;
            }
            if (count($options) < 2) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: a multichoice question needs "options".');
            }
            $subtype = $arguments['allow_multiple'] ? 'c' : 'r';
            $item += ['subtype' => $subtype, 'horizontal' => 0, 'hidenoselect' => 1, 'ignoreempty' => 0,
                'values' => implode("\n", $options)];
            // The storage format of the multichoice item: type, a separator, then the options separated by bars.
            $item['presentation'] = $subtype . '>>>>>' . implode('|', $options);
            $details = ['options' => $options, 'allow_multiple' => (bool) $arguments['allow_multiple']];
        } else if ($type === 'text') {
            $item += ['itemsize' => 40, 'itemmaxlength' => 255];
            $item['presentation'] = '40|255';
        } else if ($type === 'longtext') {
            $item += ['itemwidth' => 60, 'itemheight' => 5];
            $item['presentation'] = '60|5';
        } else if ($type === 'number') {
            $from = $arguments['minimum'] ?? '-';
            $to = $arguments['maximum'] ?? '-';
            if ($from !== '-' && $to !== '-' && $from > $to) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: minimum must not be larger than maximum.');
            }
            $item += ['rangefrom' => $from, 'rangeto' => $to];
            $item['presentation'] = $from . '|' . $to;
            $details = ['range' => [$from === '-' ? null : $from, $to === '-' ? null : $to]];
        } else {
            $item['name'] = '';
            $item['required'] = 0;
            $item['presentation_editor'] = ['text' => content::to_html($question, 'plain'), 'format' => FORMAT_HTML, 'itemid' => 0];
        }

        $preview = [
            'action' => 'Add a ' . $type . ($type === 'label' ? '' : ' question') . ' to the end of the feedback survey "'
                . helper::plain_string($cm->name, $context) . '".',
            'question' => $question,
        ] + $details;
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($item, $cmid, $course, $context) {
            global $DB;

            $item['position'] = $DB->count_records('feedback_item', ['feedback' => $item['feedback']]) + 1;
            // The item type class saves the item, as it does for Moodle's own editing form.
            $class = feedback_get_item_class($item['typ']);
            $class->set_data((object) $item);
            $saved = $class->save_item();
            if (!$saved || empty($saved->id)) {
                throw new tool_exception('item_not_added', 'Moodle did not add the item to the survey.');
            }
            return (new tool_result([
                'item_id' => (int) $saved->id,
                'feedback_cmid' => $cmid,
                'position' => (int) $item['position'],
            ]))->with_target($context, (int) $course->id, 'feedback_item', (int) $saved->id);
        });
    }
}
