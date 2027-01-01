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

use local_aiintegration\audit\logger;
use local_aiintegration\report\stats;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\report\stats::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\report\audit_table::class)]
/**
 * Tests for the dashboard figures and the audit log filter.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\report\stats
 * @covers     \local_aiintegration\report\audit_table
 */
final class report_test extends mcp_testcase {
    public function test_credential_counts(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$other] = $this->create_teacher();
        [$active] = $this->create_token($user);
        [$expired] = $this->create_token($user);
        [$revoked] = $this->create_token($other);
        $DB->set_field('local_aiintegration_token', 'timeexpires', time() - 5, ['id' => $expired->id]);
        manager::revoke($revoked->id, $other->id);
        set_config('oauthenabled', 1, 'local_aiintegration');
        $client = oauth\client_registry::register(['redirect_uris' => ['https://client.example/cb']], '192.0.2.1');
        [$connection] = manager::issue_oauth($other, $client, 'read');
        // A connection whose access token has expired but can still be renewed counts as active.
        $DB->set_field('local_aiintegration_token', 'timeexpires', time() - 5, ['id' => $connection->id]);

        $this->assertSame(
            ['active_tokens' => 1, 'active_connections' => 1, 'expired' => 1, 'revoked' => 1, 'users' => 2],
            stats::credentials()
        );
        $this->assertNotNull($active);
    }

    public function test_usage_figures(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$other] = $this->create_teacher();
        $log = fn(array $values) => logger::log($values + ['eventtype' => 'tool_call', 'status' => 'success',
            'userid' => $user->id, 'toolname' => 'moodle_list_my_courses', 'client' => 'Client A']);
        $log([]);
        $log([]);
        $log(['toolname' => 'moodle_get_course', 'status' => 'error', 'client' => 'Client B']);
        $log(['toolname' => 'moodle_get_course', 'status' => 'denied', 'userid' => $other->id, 'client' => null]);
        $old = $log([]);
        $DB->set_field('local_aiintegration_audit', 'timecreated', time() - 10 * DAYSECS, ['id' => $old]);
        logger::log(['eventtype' => 'auth_failure', 'status' => 'denied', 'errorcode' => 'expired', 'ip' => '192.0.2.9']);
        logger::log(['eventtype' => 'rate_limited', 'status' => 'denied', 'userid' => $user->id]);
        logger::log(['eventtype' => 'token_created', 'status' => 'success', 'userid' => $user->id]);

        $week = time() - 7 * DAYSECS;
        $this->assertSame(['calls' => 4, 'failed' => 1, 'denied' => 1, 'clients' => 2, 'users' => 2], stats::usage($week));
        $this->assertSame(5, stats::usage(0)['calls']);
        $this->assertSame(['moodle_get_course' => 2, 'moodle_list_my_courses' => 2], stats::top_tools($week));
        $this->assertSame(['moodle_list_my_courses' => 3], stats::top_tools(0, 1));
        $top = stats::top_users($week);
        $this->assertEquals([$user->id, $other->id], array_column($top, 'userid'));
        $this->assertEquals([3, 1], array_column($top, 'calls'));

        $security = stats::security($week);
        $this->assertSame(['auth_failure' => 1, 'rate_limited' => 1], $security['counts']);
        $this->assertCount(2, $security['recent']);

        $daily = stats::daily(14);
        $this->assertCount(14, $daily);
        $today = end($daily);
        $this->assertSame(['calls' => 4, 'problems' => 2], $today);
        $this->assertSame(5, array_sum(array_column($daily, 'calls')));
    }

    public function test_audit_filter(): void {
        global $DB;

        [$user, $course] = $this->create_teacher();
        logger::log(['eventtype' => 'tool_call', 'status' => 'success', 'userid' => $user->id, 'courseid' => $course->id,
            'toolname' => 'moodle_get_course', 'opclass' => 'read', 'client' => 'Example Client 1.0']);
        logger::log(['eventtype' => 'tool_call', 'status' => 'denied', 'userid' => $user->id,
            'toolname' => 'mod_attendance_add_session', 'opclass' => 'sensitive']);
        logger::log(['eventtype' => 'tool_call', 'status' => 'success', 'toolname' => 'moodle_create_page', 'opclass' => 'write']);
        $old = logger::log(['eventtype' => 'auth_failure', 'status' => 'denied']);
        $DB->set_field('local_aiintegration_audit', 'timecreated', time() - 5 * DAYSECS, ['id' => $old]);

        $count = function (array $filters) use ($DB): int {
            [$where, $params] = stats::audit_filter($filters);
            return $DB->count_records_sql("SELECT COUNT(1) FROM {local_aiintegration_audit} a WHERE $where", $params);
        };
        $this->assertSame(4, $count([]));
        $this->assertSame(2, $count(['userid' => $user->id]));
        $this->assertSame(1, $count(['courseid' => $course->id]));
        $this->assertSame(2, $count(['tool' => 'moodle_']));
        $this->assertSame(1, $count(['tool' => 'MOD_ATTENDANCE']));
        $this->assertSame(1, $count(['client' => 'example client']));
        $this->assertSame(2, $count(['status' => 'denied']));
        $this->assertSame(1, $count(['opclass' => 'sensitive']));
        $this->assertSame(1, $count(['security' => 1]));
        $this->assertSame(3, $count(['from' => time() - DAYSECS]));
        $this->assertSame(1, $count(['to' => time() - DAYSECS]));
        $this->assertSame(1, $count(['userid' => $user->id, 'status' => 'success', 'tool' => 'course']));
        // Filter values are data, never SQL.
        $this->assertSame(0, $count(['tool' => "x' OR '1'='1", 'status' => "success' OR 1=1 --"]));
        $this->assertSame(4, $count(['tool' => '%']) + 4);

        // The table renders with a filter and produces a download.
        $this->setAdminUser();
        $table = new report\audit_table(['status' => 'denied'], new \moodle_url('/local/aiintegration/admin/audit.php'));
        ob_start();
        $table->out(10, false);
        $html = ob_get_clean();
        $this->assertStringContainsString('mod_attendance_add_session', $html);
        $this->assertStringNotContainsString('moodle_create_page', $html);
    }

    public function test_provider_counts(): void {
        $this->setAdminUser();
        $before = stats::providers();
        provider\manager::approve('mod_forum', provider\manager::ROUTE_BRIDGE, ['mod_forum_get_forums_by_courses']);
        $after = stats::providers();
        $this->assertSame($before['approved'] + 1, $after['approved']);
        $this->assertSame($before['failing'], $after['failing']);
        $this->assertSame($before['addons'], $after['addons']);
    }

    public function test_administrator_can_revoke_all_tokens_of_a_user(): void {
        [$user] = $this->create_teacher();
        [, $first] = $this->create_token($user);
        [, $second] = $this->create_token($user);
        $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

        // Someone without the capability cannot.
        [$other] = $this->create_teacher();
        try {
            manager::revoke_all($user->id, $other->id);
            $this->fail('Revocation should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:tokennotfound', $e->errorcode);
        }
        $this->assertSame(200, $this->post($first, $ping)->status);

        $this->assertSame(2, manager::revoke_all($user->id, get_admin()->id));
        $this->assertSame(401, $this->post($first, $ping)->status);
        $this->assertSame(401, $this->post($second, $ping)->status);
    }
}
