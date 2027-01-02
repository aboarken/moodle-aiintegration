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
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;

/**
 * Tool: create a learning plan for a user.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_learning_plan extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_create_learning_plan';
    }

    #[\Override]
    public function title(): string {
        return 'Create a learning plan';
    }

    #[\Override]
    public function description(): string {
        return 'Creates a learning plan for the current user, or for another user when user_id is given, and optionally '
            . 'puts competencies into it. A learning plan is a personal list of competencies to achieve by a due date. '
            . 'The plan is created active, so its owner sees it at once. Requires competencies to be enabled, and '
            . 'permission to manage one\'s own learning plans or, for another user, theirs.';
    }

    #[\Override]
    public function toolset(): string {
        return 'competencies';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Name of the plan.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Whose plan. Defaults to the current user.'],
                'description' => ['type' => 'string', 'maxLength' => 5000, 'description' => 'Optional description, Markdown.'],
                'due_date' => ['type' => 'string', 'maxLength' => 40,
                    'description' => 'Optional due date, ISO 8601, in the future.'],
                'competency_ids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1],
                    'description' => 'Competencies to put into the plan.'],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'plan_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'competencies' => ['type' => 'integer'],
            ],
            'required' => ['plan_id', 'user_id', 'competencies'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        global $DB, $USER;

        if (!\core_competency\api::is_enabled()) {
            throw new tool_exception('competencies_disabled', 'Competencies are not enabled on this site.');
        }
        $userid = (int) ($arguments['user_id'] ?? $USER->id);
        $exists = $userid == $USER->id || $DB->record_exists('user', ['id' => $userid, 'deleted' => 0]);
        // One answer for a missing user and for one whose plans the caller may not manage.
        if (!$exists || !\core_competency\plan::can_manage_user($userid)) {
            throw new tool_exception('user_not_accessible', 'User ' . $userid . ' does not exist or you cannot manage their '
                . 'learning plans.', 'denied');
        }
        $name = content::name($arguments['name']);
        $due = content::date($arguments['due_date'] ?? null, 'due_date');
        if ($due && $due <= time()) {
            throw new tool_exception('invalid_arguments', 'Invalid arguments: due_date must be in the future.');
        }
        $competencies = array_values(array_unique(array_map('intval', $arguments['competency_ids'] ?? [])));
        foreach ($competencies as $competencyid) {
            $record = $DB->get_record('competency', ['id' => $competencyid], 'id');
            if (!$record || !(new \core_competency\competency($competencyid))->get_framework()->can_read()) {
                throw new tool_exception('competency_not_found', 'Competency ' . $competencyid . ' does not exist or you do not '
                    . 'have access to it.', 'denied');
            }
        }
        $owner = $userid == $USER->id ? 'yourself' : fullname($DB->get_record('user', ['id' => $userid]));
        $preview = ['action' => 'Create the learning plan "' . $name . '" for ' . $owner . ' with ' . count($competencies)
            . ' competencies.'];
        $description = content::to_html($arguments['description'] ?? '', 'markdown');
        return new plan($preview, function () use ($userid, $name, $description, $due, $competencies) {
            // Moodle's competency API does its own permission checks as well.
            $plan = \core_competency\api::create_plan((object) ['userid' => $userid, 'name' => $name, 'description' => $description,
                'descriptionformat' => FORMAT_HTML, 'duedate' => $due, 'status' => \core_competency\plan::STATUS_ACTIVE]);
            foreach ($competencies as $competencyid) {
                \core_competency\api::add_competency_to_plan($plan->get('id'), $competencyid);
            }
            return (new tool_result(['plan_id' => (int) $plan->get('id'), 'user_id' => $userid,
                'competencies' => count(\core_competency\api::list_plan_competencies($plan))]))
                ->with_target(\context_user::instance($userid), null, 'plan', (int) $plan->get('id'));
        });
    }
}
