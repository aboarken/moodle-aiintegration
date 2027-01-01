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

namespace local_aiintegration;

use local_aiintegration\registry\registry;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\registry\registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\registry\tool::class)]
/**
 * Tests for which tools a credential is offered.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\registry\registry
 * @covers     \local_aiintegration\registry\tool
 */
final class registry_test extends mcp_testcase {
    /**
     * The names of the tools a token is offered.
     *
     * @param string $token Plaintext token.
     * @return string[]
     */
    private function tool_names(string $token): array {
        return array_column($this->legacy($token, 'tools/list')->json['result']['tools'], 'name');
    }

    public function test_every_tool_is_well_defined(): void {
        $tools = registry::all();
        $this->assertCount(113, $tools);
        // What a new site exposes before an administrator switches on more toolsets.
        $default = array_merge([registry::TOOLSET_CORE], explode(',', \local_aiintegration\config::DEFAULTS['enabledtoolsets']));
        $enabled = array_filter($tools, fn($tool) => in_array($tool->toolset(), $default, true));
        $this->assertLessThanOrEqual(50, count($enabled), "Keep the default tool list small enough for AI clients.");
        $toolsets = array_merge([registry::TOOLSET_CORE], registry::OPTIONAL_TOOLSETS);
        foreach ($tools as $name => $tool) {
            $this->assertSame($name, $tool->name());
            $this->assertMatchesRegularExpression('/^moodle_[a-z]+(_[a-z0-9]+)+$/', $name);
            $this->assertContains($tool->toolset(), $toolsets, $name);
            $this->assertSame('object', $tool->input_schema()['type'], $name);
            $this->assertFalse($tool->input_schema()['additionalProperties'], "$name must reject unknown arguments.");
            $this->assertSame('object', $tool->output_schema()['type'], $name);
            $this->assertGreaterThan(120, strlen($tool->description()), "$name needs a fuller description.");
            foreach ($tool->required_capabilities() as $capability) {
                $this->assertNotNull(get_capability_info($capability), "$name lists unknown capability $capability.");
            }
            $this->assertTrue(get_string_manager()->string_exists('toolset_' . $tool->toolset(), 'local_aiintegration')
                || $tool->toolset() === registry::TOOLSET_CORE);
        }
    }

    public function test_tools_follow_the_users_capabilities(): void {
        global $DB;

        // A teacher is offered the teacher tools.
        [$teacher, $course] = $this->create_teacher();
        [, $teachertoken] = $this->create_token($teacher);
        $names = $this->tool_names($teachertoken);
        foreach (
            ['moodle_list_grade_items', 'moodle_list_item_grades', 'moodle_list_course_completion',
                'moodle_list_course_participants', 'moodle_get_user_grades'] as $name
        ) {
            $this->assertContains($name, $names);
        }

        // Someone whose only role anywhere is a role without those capabilities is not.
        $roleid = $this->getDataGenerator()->create_role(['shortname' => 'observer']);
        assign_capability('local/aiintegration:use', CAP_ALLOW, $roleid, \context_system::instance());
        $observer = $this->getDataGenerator()->create_user();
        role_assign($roleid, $observer->id, \context_system::instance());
        [, $observertoken] = $this->create_token($observer);
        $names = $this->tool_names($observertoken);
        $this->assertContains('moodle_get_current_user', $names);
        $this->assertContains('moodle_list_my_courses', $names);
        foreach (
            ['moodle_list_grade_items', 'moodle_list_item_grades', 'moodle_list_course_completion',
                'moodle_list_course_participants', 'moodle_get_user_grades'] as $name
        ) {
            $this->assertNotContains($name, $names);
            // A tool that is not listed cannot be called either.
            $response = $this->legacy(
                $observertoken,
                'tools/call',
                ['name' => $name, 'arguments' => ['course_id' => (int) $course->id]]
            );
            $this->assertSame('Unknown tool: ' . $name, $response->json['error']['message']);
        }

        // A change of permissions shows on the very next request.
        assign_capability('moodle/grade:viewall', CAP_ALLOW, $roleid, \context_system::instance());
        $this->assertContains('moodle_list_grade_items', $this->tool_names($observertoken));
        $teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($teacherrole->id, \context_system::instance(), 'moodle/grade:viewall', CAP_PROHIBIT);
        $this->assertNotContains('moodle_list_grade_items', $this->tool_names($teachertoken));
        $this->assertContains('moodle_get_user_grades', $this->tool_names($teachertoken));
    }

    public function test_administrator_controls_toolsets(): void {
        [$teacher, $course] = $this->create_teacher();
        [, $token] = $this->create_token($teacher);
        $this->assertContains('moodle_list_grade_items', $this->tool_names($token));
        $this->assertContains('moodle_list_calendar_events', $this->tool_names($token));

        // Switching a toolset off removes its tools for existing tokens on the next request.
        set_config('enabledtoolsets', 'courses,users', 'local_aiintegration');
        $names = $this->tool_names($token);
        $this->assertContains('moodle_get_course_contents', $names);
        $this->assertContains('moodle_list_course_participants', $names);
        foreach (
            ['moodle_list_grade_items', 'moodle_get_user_grades', 'moodle_list_calendar_events',
                'moodle_get_activity_completion'] as $name
        ) {
            $this->assertNotContains($name, $names);
        }
        $response = $this->legacy(
            $token,
            'tools/call',
            ['name' => 'moodle_list_grade_items', 'arguments' => ['course_id' => (int) $course->id]]
        );
        $this->assertSame('Unknown tool: moodle_list_grade_items', $response->json['error']['message']);

        // The core toolset cannot be switched off.
        set_config('enabledtoolsets', '', 'local_aiintegration');
        $this->assertSame(['moodle_get_current_user'], $this->tool_names($token));

        set_config('enabledtoolsets', 'grades,nonsense', 'local_aiintegration');
        $this->assertSame(['grades'], registry::enabled_toolsets());
    }

    public function test_token_can_be_limited_to_toolsets(): void {
        [$teacher, $course] = $this->create_teacher();
        $this->setUser($teacher);
        [$record, $limited] = manager::create($teacher, 'Limited', 8, manager::SCOPE_READ, null, ['grades', 'courses']);
        [, $full] = manager::create($teacher, 'Full', 8, manager::SCOPE_READ);
        $this->setUser(null);
        $this->assertSame('courses,grades', $record->toolsets);

        $names = $this->tool_names($limited);
        $this->assertContains('moodle_get_current_user', $names);
        $this->assertContains('moodle_list_grade_items', $names);
        $this->assertContains('moodle_get_course', $names);
        $this->assertNotContains('moodle_list_course_participants', $names);
        $this->assertNotContains('moodle_list_calendar_events', $names);
        $response = $this->legacy(
            $limited,
            'tools/call',
            ['name' => 'moodle_list_course_participants', 'arguments' => ['course_id' => (int) $course->id]]
        );
        $this->assertSame('Unknown tool: moodle_list_course_participants', $response->json['error']['message']);
        $this->assertContains('moodle_list_course_participants', $this->tool_names($full));

        // The administrator's switch still wins over the token's own list.
        set_config('enabledtoolsets', 'courses,users', 'local_aiintegration');
        $this->assertNotContains('moodle_list_grade_items', $this->tool_names($limited));

        $this->setUser($teacher);
        $this->expectException(\moodle_exception::class);
        manager::create($teacher, 'Bad', 8, manager::SCOPE_READ, null, ['grades', 'everything']);
    }
}
