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

/**
 * Adapters used by the provider tests.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_aiintegration\fixtures;

use local_aiintegration\adapter\adapter;
use local_aiintegration\adapter\api;
use local_aiintegration\adapter\tool;
use local_aiintegration\adapter\write_tool;
use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_result;

defined('MOODLE_INTERNAL') || die();

// phpcs:disable moodle.Commenting.MissingDocblock, moodle.Commenting.VariableComment.Missing
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses, moodle.Files.MoodleInternal.MoodleInternalGlobalState

/**
 * Read tool of the well-behaved test adapter: counts the forums of a course.
 */
class forum_count_tool extends tool {
    public static string $description = 'Counts the forums in a course the user can access. Test tool.';

    public function name(): string {
        return 'mod_forum_count_forums';
    }

    public function title(): string {
        return 'Count forums';
    }

    public function description(): string {
        return self::$description;
    }

    public function toolset(): string {
        return 'mod_forum';
    }

    public function input_schema(): array {
        return ['type' => 'object', 'properties' => ['course_id' => ['type' => 'integer', 'minimum' => 1]],
            'required' => ['course_id'], 'additionalProperties' => false];
    }

    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['count' => ['type' => 'integer']], 'required' => ['count']];
    }

    public function execute(array $arguments, identity $identity): tool_result {
        [$course, $context] = api::require_course((int) $arguments['course_id']);
        return api::result(['count' => count(get_fast_modinfo($course)->get_instances_of('forum'))], $context, (int) $course->id);
    }
}

/**
 * Write tool of the well-behaved test adapter: renames a forum.
 */
class forum_rename_tool extends write_tool {
    public function name(): string {
        return 'mod_forum_rename_forum';
    }

    public function title(): string {
        return 'Rename forum';
    }

    public function description(): string {
        return 'Renames a forum. Requires permission to manage activities in its course. Test tool.';
    }

    public function toolset(): string {
        return 'mod_forum';
    }

    public function input_schema(): array {
        return ['type' => 'object', 'properties' => ['cmid' => ['type' => 'integer', 'minimum' => 1],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100]], 'required' => ['cmid', 'name'],
            'additionalProperties' => false];
    }

    public function output_schema(): array {
        return ['type' => 'object', 'properties' => ['name' => ['type' => 'string']], 'required' => ['name']];
    }

    public function plan(array $arguments, identity $identity): plan {
        [$cm, $course, $context] = api::require_activity((int) $arguments['cmid'], 'forum');
        api::require_capability('moodle/course:manageactivities', $context, 'rename forums');
        $name = clean_param($arguments['name'], PARAM_TEXT);
        return api::plan(
            'Rename the forum "' . $cm->name . '" to "' . $name . '".',
            ['cmid' => (int) $cm->id],
            function () use ($cm, $course, $context, $name) {
                \core_courseformat\formatactions::cm($course)->rename($cm->id, $name);
                return api::result(['name' => $name], $context, (int) $course->id, 'course_module', (int) $cm->id);
            }
        );
    }
}

/**
 * A well-behaved adapter for mod_forum.
 */
class good_adapter extends adapter {
    public static bool $broken = false;

    public function component(): string {
        return 'mod_forum';
    }

    public function supported_versions(): array {
        return [2020010100, null];
    }

    public function tools(): array {
        if (self::$broken) {
            throw new \RuntimeException('The adapter code is broken.');
        }
        return [new forum_count_tool(), new forum_rename_tool()];
    }
}

/**
 * An adapter written for an older version of the plugin it integrates.
 */
class outdated_adapter extends adapter {
    public static ?int $highest = 2001010100;

    public function component(): string {
        return 'mod_url';
    }

    public function supported_versions(): array {
        return [2000010100, self::$highest];
    }

    public function tools(): array {
        $tool = new class extends forum_count_tool {
            public function name(): string {
                return 'mod_url_count';
            }

            public function toolset(): string {
                return 'mod_url';
            }
        };
        return [$tool];
    }

    public function self_test(): array {
        return self::$highest === null ? [] : ['Needs a newer adapter.'];
    }
}

/**
 * An adapter whose tool is named outside its own plugin's namespace.
 */
class misnamed_adapter extends adapter {
    public function component(): string {
        return 'mod_label';
    }

    public function supported_versions(): array {
        return [0, null];
    }

    public function tools(): array {
        return [new forum_count_tool()];
    }
}
