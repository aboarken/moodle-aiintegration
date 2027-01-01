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
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\tool;
use local_aiintegration\tools\helper;

/**
 * Tool: the details of one activity or resource.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_activity extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_get_activity';
    }

    #[\Override]
    public function title(): string {
        return 'Get activity details';
    }

    #[\Override]
    public function description(): string {
        return 'Returns the details of one activity or resource in a course, identified by its course module id (cmid, '
            . 'as returned by moodle_get_course_contents): type, name, description, section, visibility, important '
            . 'dates such as opening and due dates, group mode, completion tracking and whether access is restricted. '
            . 'Works for every activity type. It does not return submissions, attempts, posts or other content inside '
            . 'the activity. Fails if the activity does not exist or the user cannot see it.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courses';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the activity.'],
            ],
            'required' => ['cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'activity' => [
                    'type' => 'object',
                    'properties' => [
                        'cmid' => ['type' => 'integer'],
                        'type' => ['type' => 'string', 'description' => 'Module type, for example assign, quiz, page.'],
                        'name' => ['type' => 'string'],
                        'description' => ['type' => 'string', 'description' => helper::untrusted('Activity description.')],
                        'course_id' => ['type' => 'integer'],
                        'section_number' => ['type' => 'integer'],
                        'visible' => ['type' => 'boolean', 'description' => 'False when hidden from students.'],
                        'url' => ['type' => ['string', 'null']],
                        'dates' => [
                            'type' => 'array',
                            'description' => 'Dates that apply to the current user, such as when the activity opens, '
                                . 'closes or is due, including any personal override.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'label' => ['type' => 'string'],
                                    'date' => ['type' => 'string', 'description' => 'ISO 8601 in UTC.'],
                                ],
                                'required' => ['label', 'date'],
                            ],
                        ],
                        'group_mode' => ['type' => 'string', 'enum' => ['none', 'separate', 'visible']],
                        'completion_tracking' => ['type' => 'string', 'enum' => ['none', 'manual', 'automatic']],
                        'completion_expected' => helper::date_schema('Date students are expected to complete it by.'),
                        'access_restricted' => ['type' => 'boolean',
                            'description' => 'True when access restrictions (dates, groups, grades and so on) are set.'],
                        'access_restrictions' => ['type' => ['string', 'null'],
                            'description' => 'The restrictions in words. Null unless the user can edit activities.'],
                    ],
                    'required' => ['cmid', 'type', 'name', 'description', 'course_id', 'section_number', 'visible', 'url',
                        'dates', 'group_mode', 'completion_tracking', 'completion_expected', 'access_restricted',
                        'access_restrictions'],
                ],
            ],
            'required' => ['activity'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/completionlib.php');

        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['cmid']);

        $description = '';
        if (plugin_supports('mod', $cm->modname, FEATURE_MOD_INTRO, true)) {
            $intro = $DB->get_record($cm->modname, ['id' => $cm->instance], 'id, intro, introformat');
            if ($intro) {
                $description = helper::plain_text($intro->intro, $intro->introformat, $context);
            }
        }
        $dates = [];
        foreach (\core\activity_dates::get_dates_for_module($cm, (int) $USER->id) as $date) {
            if (!empty($date['timestamp'])) {
                $dates[] = [
                    'label' => trim(rtrim(html_entity_decode(strip_tags((string) $date['label'])), ':')),
                    'date' => helper::iso_date($date['timestamp']),
                ];
            }
        }
        $restrictions = null;
        if (has_capability('moodle/course:manageactivities', $context)) {
            $restrictions = '';
            if (!empty($cm->availability)) {
                $info = new \core_availability\info_module($cm);
                $text = \core_availability\info::format_info($info->get_full_information(), $course);
                $restrictions = helper::plain_text($text, FORMAT_HTML, $context);
            }
        }
        $tracking = [COMPLETION_TRACKING_NONE => 'none', COMPLETION_TRACKING_MANUAL => 'manual',
            COMPLETION_TRACKING_AUTOMATIC => 'automatic'];
        $activity = [
            'cmid' => (int) $cm->id,
            'type' => $cm->modname,
            'name' => helper::plain_string($cm->name, $context),
            'description' => $description,
            'course_id' => (int) $course->id,
            'section_number' => (int) $cm->sectionnum,
            'visible' => (bool) $cm->visible,
            'url' => $cm->url ? $cm->url->out(false) : null,
            'dates' => $dates,
            'group_mode' => helper::group_mode_name((int) groups_get_activity_groupmode($cm, $course)),
            'completion_tracking' => $tracking[(int) $cm->completion] ?? 'none',
            'completion_expected' => helper::iso_date($cm->completionexpected),
            'access_restricted' => !empty($cm->availability),
            'access_restrictions' => $restrictions,
        ];
        return (new tool_result(['activity' => $activity]))
            ->with_target($context, (int) $course->id, 'course_module', (int) $cm->id);
    }
}
