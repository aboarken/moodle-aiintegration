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

use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\token\manager::class)]
/**
 * Tests for the token manager.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\token\manager
 */
final class token_manager_test extends mcp_testcase {
    public function test_create_stores_only_a_hash(): void {
        global $DB;

        [$user] = $this->create_teacher();
        $before = time();
        [$record, $plaintext] = $this->create_token($user);

        $this->assertMatchesRegularExpression('/^mai_[A-Za-z0-9_-]{43}$/', $plaintext);
        $stored = $DB->get_record('local_aiintegration_token', ['id' => $record->id], '*', MUST_EXIST);
        $this->assertSame(hash('sha256', $plaintext), $stored->tokenhash);
        $this->assertEquals($user->id, $stored->userid);
        $this->assertSame('read', $stored->scope);
        $this->assertGreaterThanOrEqual($before + 8 * HOURSECS, $stored->timeexpires);
        $this->assertLessThanOrEqual(time() + 8 * HOURSECS, $stored->timeexpires);
        foreach ((array) $stored as $value) {
            $this->assertStringNotContainsString(substr($plaintext, 12, 20), (string) $value);
        }
        // The plaintext does not reach the audit log either.
        foreach ($this->audit() as $row) {
            $this->assertStringNotContainsString(substr($plaintext, 12, 20), json_encode($row));
        }
        $this->assertCount(1, $this->audit(['eventtype' => 'token_created', 'userid' => $user->id]));
    }

    public function test_tokens_are_unique_and_findable(): void {
        [$user] = $this->create_teacher();
        [$first, $plain1] = $this->create_token($user);
        [$second, $plain2] = $this->create_token($user);

        $this->assertNotSame($plain1, $plain2);
        $this->assertEquals($first->id, manager::find($plain1)->id);
        $this->assertEquals($second->id, manager::find($plain2)->id);
        $this->assertNull(manager::find('mai_' . str_repeat('A', 43)));
        $this->assertNull(manager::find('not-a-token'));
        $this->assertNull(manager::find(''));
        $this->assertNull(manager::find($plain1 . 'x'));
    }

    public function test_create_fires_event(): void {
        [$user] = $this->create_teacher();
        $sink = $this->redirectEvents();
        [$record] = $this->create_token($user, manager::SCOPE_WRITE);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\token_created);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertEquals($record->id, $event->objectid);
        $this->assertEquals($user->id, $event->relateduserid);
        $this->assertSame('write', $event->other['scope']);
    }

    public function test_validity_policy(): void {
        [$user] = $this->create_teacher();
        set_config('validityoptions', '1,8', 'local_aiintegration');

        [$record] = $this->create_token($user, manager::SCOPE_READ, 1);
        $this->assertEqualsWithDelta(time() + HOURSECS, $record->timeexpires, 5);

        foreach ([0, -1, 2, 100] as $hours) {
            try {
                $this->create_token($user, manager::SCOPE_READ, $hours);
                $this->fail("Validity of $hours hours should have been refused.");
            } catch (\moodle_exception $e) {
                $this->assertSame('error:invalidvalidity', $e->errorcode);
            }
        }

        set_config('allowcustomvalidity', 1, 'local_aiintegration');
        set_config('maxvalidity', 30, 'local_aiintegration');
        [$record] = $this->create_token($user, manager::SCOPE_READ, 30);
        $this->assertEqualsWithDelta(time() + 30 * HOURSECS, $record->timeexpires, 5);
        $this->expectException(\moodle_exception::class);
        $this->create_token($user, manager::SCOPE_READ, 31);
    }

    public function test_token_limit_refuses(): void {
        [$user] = $this->create_teacher();
        set_config('maxtokens', 2, 'local_aiintegration');
        $this->create_token($user);
        $this->create_token($user);
        try {
            $this->create_token($user);
            $this->fail('A third token should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:toomanytokens', $e->errorcode);
        }
        $this->assertCount(2, manager::get_active_tokens($user->id));
    }

    public function test_token_limit_revokes_oldest(): void {
        global $DB;

        [$user] = $this->create_teacher();
        set_config('maxtokens', 2, 'local_aiintegration');
        set_config('limitpolicy', 'revokeoldest', 'local_aiintegration');
        [$first] = $this->create_token($user);
        $DB->set_field('local_aiintegration_token', 'timecreated', time() - 100, ['id' => $first->id]);
        [$second] = $this->create_token($user);
        [$third] = $this->create_token($user);

        $active = array_map(fn($t) => (int) $t->id, manager::get_active_tokens($user->id));
        sort($active);
        $this->assertSame([(int) $second->id, (int) $third->id], $active);
        $this->assertSame('revoked', manager::status($DB->get_record('local_aiintegration_token', ['id' => $first->id])));
    }

    public function test_who_may_have_a_token(): void {
        global $CFG;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $nobody = $generator->create_user();
        $suspended = $generator->create_and_enrol($course, 'editingteacher');
        $suspended->suspended = 1;
        $admin = get_admin();
        $guest = guest_user();
        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id);

        $refused = ['nocapability' => $student, 'nocapability ' => $nobody, 'suspended' => $suspended,
            'siteadmin' => $admin, 'guest' => $guest];
        foreach ($refused as $reason => $user) {
            try {
                $this->create_token($user);
                $this->fail('User should not get a token: ' . $reason);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:cannotuse_' . trim($reason), $e->errorcode);
            }
        }
        $this->assertNotEmpty($this->create_token($manager));

        set_config('allowsiteadmins', 1, 'local_aiintegration');
        $this->assertNotEmpty($this->create_token($admin));

        set_config('enabled', 0, 'local_aiintegration');
        $this->expectException(\moodle_exception::class);
        $this->create_token($manager);
    }

    public function test_no_token_while_logged_in_as(): void {
        [$user] = $this->create_teacher();
        $this->setAdminUser();
        \core\session\manager::loginas($user->id, \context_system::instance());
        try {
            manager::create($user, 'Sneaky', 8, manager::SCOPE_READ);
            $this->fail('Token creation during login-as should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:loginas', $e->errorcode);
        }
        $this->assertCount(0, manager::get_user_tokens($user->id));
    }

    public function test_revoke(): void {
        global $DB;

        [$owner] = $this->create_teacher();
        [$other] = $this->create_teacher();
        [$record, $plaintext] = $this->create_token($owner);

        // Someone else cannot revoke it, and gets the same error as for a token that does not exist.
        foreach ([$record->id, $record->id + 1000] as $id) {
            try {
                manager::revoke($id, $other->id);
                $this->fail('Revocation should have been refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('error:tokennotfound', $e->errorcode);
            }
        }
        $this->assertSame('active', manager::status(manager::find($plaintext)));

        $sink = $this->redirectEvents();
        $this->assertTrue(manager::revoke($record->id, $owner->id));
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\token_revoked));
        $this->assertSame('revoked', manager::status(manager::find($plaintext)));
        $this->assertFalse(manager::revoke($record->id, $owner->id));
        $this->assertCount(0, manager::get_active_tokens($owner->id));

        // A user with the dedicated capability can revoke other people's tokens.
        [$record2] = $this->create_token($owner);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/aiintegration:managealltokens', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $other->id, \context_system::instance());
        $this->assertTrue(manager::revoke($record2->id, $other->id));
        $this->assertGreaterThan(0, $DB->get_field('local_aiintegration_token', 'timerevoked', ['id' => $record2->id]));
    }

    public function test_status_and_cleanup(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$active] = $this->create_token($user);
        [$expired] = $this->create_token($user);
        [$old] = $this->create_token($user);
        [$oldrevoked] = $this->create_token($user);
        $table = 'local_aiintegration_token';
        $DB->set_field($table, 'timeexpires', time() - 10, ['id' => $expired->id]);
        $DB->set_field($table, 'timeexpires', time() - 40 * DAYSECS, ['id' => $old->id]);
        $DB->set_field($table, 'timerevoked', time() - 40 * DAYSECS, ['id' => $oldrevoked->id]);

        $this->assertSame('expired', manager::status($DB->get_record($table, ['id' => $expired->id])));
        $this->assertSame('active', manager::status($DB->get_record($table, ['id' => $active->id])));
        $this->assertCount(1, manager::get_active_tokens($user->id));

        $this->expectOutputRegex('/deleted 2 old tokens/');
        (new task\cleanup())->execute();
        $remaining = $DB->get_fieldset_select($table, 'id', '1 = 1');
        sort($remaining);
        $this->assertEquals([$active->id, $expired->id], $remaining);
    }

    public function test_ip_list_validation(): void {
        $this->assertNull(manager::normalise_ip_list(''));
        $this->assertNull(manager::normalise_ip_list(null));
        $this->assertSame('192.0.2.1,198.51.100.0/24', manager::normalise_ip_list(" 192.0.2.1,\n198.51.100.0/24 "));
        $this->expectException(\moodle_exception::class);
        manager::normalise_ip_list('192.0.2.1, example.com');
    }
}
