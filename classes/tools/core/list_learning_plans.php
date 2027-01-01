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
 * Tool: the learning plans of a user.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_learning_plans extends tool {
    /** @var string[] Names of the plan statuses. */
    private const STATUSES = [0 => 'draft', 1 => 'active', 2 => 'complete', 3 => 'waiting_for_review', 4 => 'in_review'];

    #[\Override]
    public function name(): string {
        return 'moodle_list_learning_plans';
    }

    #[\Override]
    public function title(): string {
        return 'List learning plans';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the learning plans of the current user, or of another user when user_id is given: name, '
            . 'description, status, due date and, for each competency in the plan, whether the user has been rated '
            . 'proficient. Use it to see what someone is working towards and how far they are. Requires competencies '
            . 'to be enabled on the site; another user\'s plans need permission to view their learning plans.';
    }

    #[\Override]
    public function toolset(): string {
        return 'competencies';
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Whose plans to list. Defaults to the current user.'],
            ],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'plans' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => helper::untrusted('The description.')],
                            'status' => ['type' => 'string', 'enum' => array_values(self::STATUSES)],
                            'due_date' => helper::date_schema('Due date.'),
                            'competencies' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'integer'],
                                        'short_name' => ['type' => 'string'],
                                        'proficient' => ['type' => ['boolean', 'null'],
                                            'description' => 'Null when not rated yet.'],
                                    ],
                                    'required' => ['id', 'short_name', 'proficient'],
                                ],
                            ],
                        ],
                        'required' => ['id', 'name', 'description', 'status', 'due_date', 'competencies'],
                    ],
                ],
            ],
            'required' => ['plans'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        global $DB, $USER;

        if (!\core_competency\api::is_enabled()) {
            throw new tool_exception('competencies_disabled', 'Competencies are not enabled on this site.');
        }
        $userid = (int) ($arguments['user_id'] ?? $USER->id);
        $exists = $userid == $USER->id || $DB->record_exists('user', ['id' => $userid, 'deleted' => 0]);
        // One answer for a missing user and for one whose plans the caller may not see.
        if (!$exists || (!\core_competency\plan::can_read_user($userid) && !\core_competency\plan::can_read_user_draft($userid))) {
            throw new tool_exception('user_not_accessible', 'User ' . $userid . ' does not exist or you cannot view their '
                . 'learning plans.', 'denied');
        }
        $context = \context_user::instance($userid);
        $plans = [];
        // The competency API returns only the plans this user may read, drafts included or not.
        foreach (\core_competency\api::list_user_plans($userid) as $plan) {
            $competencies = [];
            foreach (\core_competency\api::list_plan_competencies($plan) as $entry) {
                $rating = $entry->usercompetencyplan ?? $entry->usercompetency ?? null;
                $proficiency = $rating ? $rating->get('proficiency') : null;
                $competencies[] = [
                    'id' => (int) $entry->competency->get('id'),
                    'short_name' => helper::plain_string($entry->competency->get('shortname'), $context),
                    'proficient' => $proficiency === null ? null : (bool) $proficiency,
                ];
            }
            $plans[] = [
                'id' => (int) $plan->get('id'),
                'name' => helper::plain_string($plan->get('name'), $context),
                'description' => helper::plain_text($plan->get('description'), $plan->get('descriptionformat'), $context),
                'status' => self::STATUSES[(int) $plan->get('status')] ?? 'draft',
                'due_date' => helper::iso_date($plan->get('duedate')),
                'competencies' => $competencies,
            ];
        }
        return (new tool_result(['plans' => $plans]))->with_target($context, null, 'user', $userid);
    }
}
