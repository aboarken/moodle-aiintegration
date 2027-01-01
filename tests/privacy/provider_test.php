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

namespace local_aiintegration\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_aiintegration\audit\logger;
use local_aiintegration\token\manager;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\privacy\provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Create a teacher with one token and one audit record of a tool call.
     *
     * @return \stdClass The user.
     */
    private function create_user_with_data(): \stdClass {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $generator->create_course()->id, 'editingteacher');
        $this->setUser($user);
        manager::create($user, 'My token', 8, manager::SCOPE_READ);
        logger::log(['eventtype' => 'tool_call', 'status' => 'success', 'userid' => $user->id,
            'toolname' => 'moodle_list_my_courses', 'ip' => '192.0.2.1']);
        return $user;
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_aiintegration');
    }

    public function test_contexts_and_users(): void {
        $user = $this->create_user_with_data();
        $bystander = $this->getDataGenerator()->create_user();
        $context = \context_user::instance($user->id);

        $this->assertEquals([$context->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        $this->assertEmpty(provider::get_contexts_for_userid($bystander->id)->get_contextids());

        $userlist = new userlist($context, 'local_aiintegration');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());
        $userlist = new userlist(\context_system::instance(), 'local_aiintegration');
        provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }

    public function test_export(): void {
        global $DB;

        $user = $this->create_user_with_data();
        $context = \context_user::instance($user->id);
        $this->export_context_data_for_user($user->id, $context, 'local_aiintegration');

        $writer = writer::with_context($context);
        $plugin = get_string('pluginname', 'local_aiintegration');
        $tokens = $writer->get_data([$plugin, get_string('privacy:path:tokens', 'local_aiintegration')]);
        $this->assertCount(1, $tokens->tokens);
        $this->assertSame('My token', $tokens->tokens[0]['name']);
        // Not even the hash is exported.
        $hash = $DB->get_field('local_aiintegration_token', 'tokenhash', ['userid' => $user->id]);
        $this->assertStringNotContainsString($hash, json_encode($tokens));

        $audit = $writer->get_data([$plugin, get_string('privacy:path:audit', 'local_aiintegration')]);
        $this->assertSame(['token_created', 'tool_call'], array_column($audit->records, 'eventtype'));
    }

    public function test_delete(): void {
        global $DB;

        $first = $this->create_user_with_data();
        $second = $this->create_user_with_data();
        $third = $this->create_user_with_data();
        $count = fn($user) => $DB->count_records('local_aiintegration_token', ['userid' => $user->id])
            + $DB->count_records('local_aiintegration_audit', ['userid' => $user->id]);
        $this->assertSame(3, $count($first));

        $context = \context_user::instance($first->id);
        provider::delete_data_for_user(new approved_contextlist($first, 'local_aiintegration', [$context->id]));
        $this->assertSame(0, $count($first));
        $this->assertSame(3, $count($second));

        provider::delete_data_for_all_users_in_context(\context_user::instance($second->id));
        $this->assertSame(0, $count($second));
        $this->assertSame(3, $count($third));

        $context = \context_user::instance($third->id);
        provider::delete_data_for_users(new approved_userlist($context, 'local_aiintegration', [$third->id]));
        $this->assertSame(0, $count($third));
    }
}
