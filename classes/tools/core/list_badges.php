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
 * Tool: the badges of a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_badges extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_badges';
    }

    #[\Override]
    public function title(): string {
        return 'List course badges';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the badges of a course: id, name, description, whether the badge is active (can be earned), whether '
            . 'it can be awarded by hand, and how many people hold it. Use it to find a badge before awarding it with '
            . 'moodle_award_badge. Requires permission to view badges in the course, and badges to be enabled on the '
            . 'site.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/badges:viewbadges'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => ['course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.']],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'badges' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => helper::untrusted('The description.')],
                            'active' => ['type' => 'boolean'],
                            'awarded_by_hand' => ['type' => 'boolean'],
                            'holders' => ['type' => 'integer'],
                        ],
                        'required' => ['id', 'name', 'description', 'active', 'awarded_by_hand', 'holders'],
                    ],
                ],
            ],
            'required' => ['badges'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');

        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (empty($CFG->enablebadges) || empty($CFG->badges_allowcoursebadges)) {
            throw new tool_exception('badges_disabled', 'Course badges are not enabled on this site.');
        }
        engine::require_capability('moodle/badges:viewbadges', $context, 'view the badges of this course');
        $manage = has_any_capability(['moodle/badges:configuredetails', 'moodle/badges:awardbadge'], $context);
        $badges = [];
        foreach (badges_get_badges(BADGE_TYPE_COURSE, $course->id, 'name', 'ASC', 0, 100) as $badge) {
            // People who only view badges see the ones that can be earned.
            if (!$badge->is_active() && !$badge->is_locked() && !$manage) {
                continue;
            }
            $badges[] = [
                'id' => (int) $badge->id,
                'name' => helper::plain_string($badge->name, $context),
                'description' => helper::plain_text($badge->description, FORMAT_PLAIN, $context),
                'active' => (bool) $badge->is_active(),
                'awarded_by_hand' => isset($badge->criteria[BADGE_CRITERIA_TYPE_MANUAL]),
                'holders' => $DB->count_records('badge_issued', ['badgeid' => $badge->id]),
            ];
        }
        return (new tool_result(['badges' => $badges]))->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
