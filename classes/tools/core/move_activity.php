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
use local_aiintegration\execution\schema_validator;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\permission\engine;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\content;
use local_aiintegration\tools\helper;
use local_aiintegration\tools\modules\handler;
use local_aiintegration\tools\modules\handlers;

/**
 * Tool: move an activity or resource within its course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class move_activity extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_move_activity';
    }

    #[\Override]
    public function title(): string {
        return 'Move activity';
    }

    #[\Override]
    public function description(): string {
        return 'Moves an activity or resource to another section of the same course, or to another position in its '
            . 'section. Give the target section number and, optionally, the cmid of the item it should come before; '
            . 'without that it goes to the end of the section. Requires permission to edit activities in the course.';
    }

    #[\Override]
    public function toolset(): string {
        return 'content';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/course:manageactivities'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the item to move.'],
                'section_number' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Number of the target section.'],
                'before_cmid' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Course module id of an item in the target section to place it before.'],
            ],
            'required' => ['cmid', 'section_number'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['activity' => helper::activity_schema()], 'required' => ['activity']];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$cm, $course, $context] = engine::require_activity_access((int) $arguments['cmid']);
        engine::require_capability('moodle/course:manageactivities', $context, 'move activities');
        $coursecontext = \context_course::instance($course->id);
        engine::require_capability('moodle/course:manageactivities', $coursecontext, 'move activities');

        $modinfo = get_fast_modinfo($course);
        $sectionnumber = (int) $arguments['section_number'];
        $section = $modinfo->get_section_info($sectionnumber);
        if (!$section) {
            throw new tool_exception('section_not_found', 'This course has no section number ' . $sectionnumber . '.');
        }
        $beforeid = (int) ($arguments['before_cmid'] ?? 0);
        if ($beforeid) {
            $inside = in_array($beforeid, array_map('intval', $modinfo->sections[$sectionnumber] ?? []), true);
            if (!$inside || $beforeid === (int) $cm->id) {
                throw new tool_exception('invalid_arguments', 'Invalid arguments: before_cmid must be another item that is '
                    . 'in section ' . $sectionnumber . '.');
            }
        }
        $preview = [
            'action' => 'Move the ' . $cm->modname . ' "' . helper::plain_string($cm->name, $context) . '" to section '
                . $sectionnumber . ($beforeid ? ', before item ' . $beforeid : ', at the end') . '.',
            'cmid' => (int) $cm->id,
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($cmid, $course, $context, $sectionnumber, $beforeid) {
            \local_aiintegration\compat::move_module($course, $cmid, $sectionnumber, $beforeid);
            $activity = helper::activity_entry((int) $course->id, $cmid);
            if ($activity['section_number'] !== $sectionnumber) {
                throw new tool_exception('move_failed', 'Moodle did not move the activity.');
            }
            return (new tool_result(['activity' => $activity]))->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
