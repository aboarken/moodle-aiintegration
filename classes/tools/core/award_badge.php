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
use local_aiintegration\tools\helper;

/**
 * Tool: award a course badge by hand.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class award_badge extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_award_badge';
    }

    #[\Override]
    public function title(): string {
        return 'Award a badge';
    }

    #[\Override]
    public function description(): string {
        return 'Awards a course badge to one participant by hand, in the current user\'s name. It works for active badges '
            . 'whose criteria include "manual issue by role" and only when the current user holds one of the roles that '
            . 'may issue it. If that is the badge\'s only criterion the participant receives the badge at once and is '
            . 'notified; otherwise the manual criterion is marked as met. An issued badge cannot be taken back here. '
            . 'Requires permission to award badges in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'courseadmin';
    }

    #[\Override]
    public function operation_class(): string {
        return self::OP_SENSITIVE;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/badges:awardbadge'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'badge_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the badge, from moodle_list_badges.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the participant.'],
            ],
            'required' => ['badge_id', 'user_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'badge_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'issued' => ['type' => 'boolean', 'description' => 'True when the participant now holds the badge.'],
            ],
            'required' => ['badge_id', 'user_id', 'issued'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/badgeslib.php');

        $badgeid = (int) $arguments['badge_id'];
        $denied = new tool_exception('badge_not_accessible', 'Badge ' . $badgeid . ' does not exist or you do not have access '
            . 'to it.', 'denied');
        $record = $DB->get_record('badge', ['id' => $badgeid, 'type' => BADGE_TYPE_COURSE]);
        if (!$record || empty($CFG->enablebadges) || empty($CFG->badges_allowcoursebadges)) {
            throw $denied;
        }
        try {
            [$course, $context] = engine::require_course_access((int) $record->courseid);
        } catch (tool_exception $e) {
            throw $denied;
        }
        engine::require_capability('moodle/badges:awardbadge', $context, 'award badges in this course');
        $badge = new \core_badges\badge($badgeid);
        if (!$badge->is_active()) {
            throw new tool_exception('badge_not_active', 'This badge is not active, so it cannot be awarded.');
        }
        if (!isset($badge->criteria[BADGE_CRITERIA_TYPE_MANUAL])) {
            throw new tool_exception('badge_not_manual', 'This badge is not awarded by hand; people earn it by meeting its '
                . 'criteria.');
        }
        // As on Moodle's award page: the awarder must hold one of the roles the badge names.
        $role = 0;
        foreach (array_keys($badge->criteria[BADGE_CRITERIA_TYPE_MANUAL]->params) as $roleid) {
            if (array_key_exists($USER->id, get_role_users($roleid, $context, true, 'u.id', 'u.id ASC'))) {
                $role = (int) $roleid;
                break;
            }
        }
        if (!$role) {
            throw new tool_exception('permission_denied', 'You do not hold a role that may award this badge.', 'denied');
        }
        $user = engine::require_participant((int) $arguments['user_id'], $course, $context);
        if ($badge->is_issued($user->id)) {
            throw new tool_exception('already_awarded', 'This participant already holds the badge.');
        }
        $preview = [
            'action' => 'Award the badge "' . helper::plain_string($badge->name, $context) . '" to '
                . fullname($user, has_capability('moodle/site:viewfullnames', $context)) . ', in your name.',
            'can_be_undone' => 'Not here. The participant is notified when the badge is issued.',
        ];
        return new plan($preview, function () use ($badge, $user, $role, $course, $context) {
            global $USER;
            if (!\local_aiintegration\compat::badge_manual_award((int) $user->id, (int) $USER->id, $role, (int) $badge->id)) {
                throw new tool_exception('badge_not_awarded', 'Moodle did not record the award.');
            }
            // Have Moodle review the badge's criteria for this user, which issues the badge when all are met.
            badges_award_handle_manual_criteria_review((object) ['crit' => $badge->criteria[BADGE_CRITERIA_TYPE_MANUAL],
                'userid' => $user->id]);
            return (new tool_result([
                'badge_id' => (int) $badge->id,
                'user_id' => (int) $user->id,
                'issued' => (bool) (new \core_badges\badge($badge->id))->is_issued($user->id),
            ]))->with_target($context, (int) $course->id, 'badge', (int) $badge->id);
        });
    }
}
