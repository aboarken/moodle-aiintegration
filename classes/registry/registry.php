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

namespace local_aiintegration\registry;

use local_aiintegration\auth\identity;

/**
 * Knows which tools exist and which of them a given credential may see.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var string[] Classes of the tools built into the plugin. */
    private const CORE_TOOLS = [
        \local_aiintegration\tools\core\get_current_user::class,
        \local_aiintegration\tools\core\list_my_courses::class,
        \local_aiintegration\tools\core\get_course_contents::class,
    ];

    /** @var tool[]|null Extra tools registered for tests. */
    private static ?array $testtools = null;

    /**
     * Every tool the plugin knows, keyed by name, in a deterministic order.
     *
     * @return tool[]
     */
    public static function all(): array {
        $tools = [];
        foreach (self::CORE_TOOLS as $class) {
            $tool = new $class();
            $tools[$tool->name()] = $tool;
        }
        foreach (self::$testtools ?? [] as $tool) {
            $tools[$tool->name()] = $tool;
        }
        ksort($tools);
        return $tools;
    }

    /**
     * The tools a credential may see. Used for both listing and lookup, so a tool that is not listed
     * cannot be called.
     *
     * @param identity $identity Who is asking.
     * @return tool[] Keyed by name.
     */
    public static function available_to(identity $identity): array {
        $tools = [];
        foreach (self::all() as $name => $tool) {
            if ($tool->operation_class() !== tool::OP_READ && !$identity->can_write()) {
                continue;
            }
            if (!$identity->allows_toolset($tool->toolset())) {
                continue;
            }
            if (!$tool->is_listed_for($identity)) {
                continue;
            }
            $tools[$name] = $tool;
        }
        return $tools;
    }

    /**
     * Find one tool a credential may call.
     *
     * @param string $name Tool name.
     * @param identity $identity Who is asking.
     * @return tool|null Null when the tool does not exist or is not available to this credential.
     */
    public static function find(string $name, identity $identity): ?tool {
        return self::available_to($identity)[$name] ?? null;
    }

    /**
     * Register additional tools. For automated tests only.
     *
     * @param tool[]|null $tools Tools to add, or null to remove them again.
     */
    public static function set_test_tools(?array $tools): void {
        if (!PHPUNIT_TEST) {
            throw new \coding_exception('Test tools can only be registered in PHPUnit tests.');
        }
        self::$testtools = $tools;
    }
}
