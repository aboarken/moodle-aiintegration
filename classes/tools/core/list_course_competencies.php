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
 * Tool: the competencies linked to a course.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_course_competencies extends tool {
    #[\Override]
    public function name(): string {
        return 'moodle_list_course_competencies';
    }

    #[\Override]
    public function title(): string {
        return 'List course competencies';
    }

    #[\Override]
    public function description(): string {
        return 'Lists the competencies linked to a course: id, short name, id number and description. With user_id it '
            . 'also says for each competency whether that user has been rated proficient in this course. Use it to see '
            . 'what a course is meant to teach and how a student is doing against it. Requires competencies to be '
            . 'enabled on the site and permission to view the course\'s competencies; another user\'s ratings also '
            . 'need permission to view them.';
    }

    #[\Override]
    public function toolset(): string {
        return 'competencies';
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['moodle/competency:coursecompetencyview'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'course_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the course.'],
                'user_id' => ['type' => 'integer', 'minimum' => 1,
                    'description' => 'Also report this user\'s rating for each competency.'],
            ],
            'required' => ['course_id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'competencies' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'short_name' => ['type' => 'string'],
                            'id_number' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => helper::untrusted('The description.')],
                            'proficient' => ['type' => ['boolean', 'null'],
                                'description' => 'Only with user_id: the rating, null when not rated yet.'],
                        ],
                        'required' => ['id', 'short_name', 'id_number', 'description', 'proficient'],
                    ],
                ],
            ],
            'required' => ['competencies'],
        ];
    }

    #[\Override]
    public function execute(array $arguments, identity $identity): tool_result {
        [$course, $context] = engine::require_course_access((int) $arguments['course_id']);
        if (!\core_competency\api::is_enabled()) {
            throw new tool_exception('competencies_disabled', 'Competencies are not enabled on this site.');
        }
        if (!has_any_capability(['moodle/competency:coursecompetencyview', 'moodle/competency:coursecompetencymanage'], $context)) {
            throw new tool_exception(
                'permission_denied',
                'You do not have permission to view the competencies of this course.',
                'denied'
            );
        }
        $ratings = null;
        if (isset($arguments['user_id'])) {
            $user = engine::require_participant((int) $arguments['user_id'], $course, $context);
            if (!\core_competency\user_competency::can_read_user_in_course($user->id, $course->id)) {
                throw new tool_exception('user_not_accessible', 'User ' . (int) $user->id . ' is not a participant of this '
                    . 'course or you do not have access to them.', 'denied');
            }
            $ratings = [];
            // Moodle's competency API does its own permission checks as well.
            foreach (\core_competency\api::list_user_competencies_in_course($course->id, $user->id) as $rating) {
                $ratings[(int) $rating->get('competencyid')] = $rating->get('proficiency');
            }
        }
        $competencies = [];
        foreach (\core_competency\api::list_course_competencies($course->id) as $entry) {
            $competency = $entry['competency'];
            $id = (int) $competency->get('id');
            $rating = $ratings[$id] ?? null;
            $competencies[] = [
                'id' => $id,
                'short_name' => helper::plain_string($competency->get('shortname'), $context),
                'id_number' => (string) $competency->get('idnumber'),
                'description' => helper::plain_text(
                    $competency->get('description'),
                    $competency->get('descriptionformat'),
                    $context
                ),
                'proficient' => $rating === null ? null : (bool) $rating,
            ];
        }
        return (new tool_result(['competencies' => $competencies]))
            ->with_target($context, (int) $course->id, 'course', (int) $course->id);
    }
}
