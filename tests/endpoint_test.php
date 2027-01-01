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

use local_aiintegration\mcp\endpoint;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\mcp\endpoint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\auth\authenticator::class)]
/**
 * Tests for the transport layer and per-request authentication.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\mcp\endpoint
 * @covers     \local_aiintegration\auth\authenticator
 */
final class endpoint_test extends mcp_testcase {
    /** @var array A valid ping message. */
    private const PING = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

    public function test_valid_token_is_accepted_and_use_is_recorded(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$record, $token] = $this->create_token($user);

        $response = $this->post($token, self::PING);
        $this->assertSame(200, $response->status);
        $this->assertSame(['jsonrpc' => '2.0', 'id' => 1], array_slice($response->json, 0, 2));

        $stored = $DB->get_record('local_aiintegration_token', ['id' => $record->id]);
        $this->assertEqualsWithDelta(time(), $stored->timelastused, 5);
        $this->assertSame(self::IP, $stored->lastip);
    }

    public function test_disabled_integration_refuses_everything(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        set_config('enabled', 0, 'local_aiintegration');
        $this->assertSame(503, $this->post($token, self::PING)->status);
    }

    public function test_methods(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        foreach (['GET', 'DELETE', 'PUT'] as $method) {
            $response = $this->post($token, '', [], ['method' => $method]);
            $this->assertSame(405, $response->status);
            $this->assertSame('POST, OPTIONS', $response->headers['Allow']);
        }
        $this->assertSame(204, $this->post(null, '', [], ['method' => 'OPTIONS'])->status);
    }

    public function test_https_is_required(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        $this->assertSame(403, $this->post($token, self::PING, [], ['https' => false])->status);
        set_config('requirehttps', 0, 'local_aiintegration');
        $this->assertSame(200, $this->post($token, self::PING, [], ['https' => false])->status);
    }

    public function test_size_and_content_type(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        set_config('maxpayload', 200, 'local_aiintegration');
        $big = self::PING + ['params' => ['padding' => str_repeat('x', 300)]];
        $this->assertSame(413, $this->post($token, $big)->status);
        $this->assertSame(200, $this->post($token, self::PING)->status);
        $this->assertSame(415, $this->post($token, self::PING, ['Content-Type' => 'text/plain'])->status);
        $this->assertSame(200, $this->post($token, self::PING, ['Content-Type' => 'application/json; charset=utf-8'])->status);
    }

    public function test_unusable_credentials_are_rejected_identically(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$expired, $expiredtoken] = $this->create_token($user);
        [$revoked, $revokedtoken] = $this->create_token($user);
        $DB->set_field('local_aiintegration_token', 'timeexpires', time() - 1, ['id' => $expired->id]);
        manager::revoke($revoked->id, $user->id);
        $DB->delete_records('local_aiintegration_audit');

        $attempts = [
            'unknown' => 'mai_' . str_repeat('B', 43),
            'unknown ' => 'something-else',
            'expired' => $expiredtoken,
            'revoked' => $revokedtoken,
        ];
        $bodies = [];
        foreach ($attempts as $reason => $token) {
            $response = $this->post($token, self::PING);
            $this->assertSame(401, $response->status, $reason);
            $this->assertStringStartsWith('Bearer ', $response->headers['WWW-Authenticate']);
            $bodies[] = $response->body() . '|' . $response->headers['WWW-Authenticate'];
            $this->assertArrayNotHasKey('result', $response->json);
        }
        $this->assertCount(1, array_unique($bodies), 'Every failure must look the same to the caller.');

        // The real reason is in the audit log, and the presented token is not.
        $reasons = array_map(fn($row) => $row->errorcode, $this->audit(['eventtype' => 'auth_failure']));
        $this->assertSame(['unknown', 'unknown', 'expired', 'revoked'], $reasons);
        foreach ($this->audit() as $row) {
            $this->assertStringNotContainsString(substr($expiredtoken, 12, 20), json_encode($row));
            $this->assertSame(self::IP, $row->ip);
        }

        // Missing or malformed header.
        $response = $this->post(null, self::PING);
        $this->assertSame(401, $response->status);
        $this->assertSame('Bearer realm="Moodle AI Integration"', $response->headers['WWW-Authenticate']);
        $this->assertSame(401, $this->post(null, self::PING, ['Authorization' => 'Basic abc'])->status);
    }

    public function test_revocation_takes_effect_on_next_request(): void {
        [$user] = $this->create_teacher();
        [$record, $token] = $this->create_token($user);
        $this->assertSame(200, $this->post($token, self::PING)->status);
        manager::revoke($record->id, $user->id);
        $this->assertSame(401, $this->post($token, self::PING)->status);
    }

    public function test_account_state_is_rechecked_on_every_request(): void {
        global $DB;

        $changes = [
            'user_suspended' => fn($user) => $DB->set_field('user', 'suspended', 1, ['id' => $user->id]),
            'nouser' => fn($user) => delete_user($user),
            'user_authdisabled' => fn($user) => $DB->set_field('user', 'auth', 'nologin', ['id' => $user->id]),
            'passwordchange' => fn($user) => set_user_preference('auth_forcepasswordchange', 1, $user),
            'user_nocapability' => function ($user, $course) use ($DB) {
                $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
                role_unassign($role->id, $user->id, \context_course::instance($course->id)->id);
            },
            'maintenance' => fn($user) => set_config('maintenance_enabled', 1),
            'user_disabled' => fn($user) => set_config('enabled', 0, 'local_aiintegration'),
            // Last, because prohibiting the capability for the role affects every teacher created afterwards.
            'user_nocapability ' => function ($user, $course) use ($DB) {
                $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
                role_change_permission($role->id, \context_system::instance(), 'local/aiintegration:use', CAP_PROHIBIT);
            },
        ];
        foreach ($changes as $reason => $change) {
            set_config('maintenance_enabled', 0);
            set_config('enabled', 1, 'local_aiintegration');
            [$user, $course] = $this->create_teacher();
            [, $token] = $this->create_token($user);
            $this->assertSame(200, $this->post($token, self::PING)->status, $reason);

            $change($user, $course);
            $expected = trim($reason) === 'user_disabled' ? 503 : 401;
            $this->assertSame($expected, $this->post($token, self::PING)->status, $reason);
            if ($expected === 401) {
                $rows = $this->audit(['eventtype' => 'auth_failure']);
                $this->assertSame(trim($reason) === 'nouser' ? 'user_deleted' : trim($reason), end($rows)->errorcode);
            }
        }
    }

    public function test_single_sign_on_accounts_can_use_tokens(): void {
        global $CFG, $DB;

        // Accounts that sign in through an identity provider have no Moodle password. OAuth 2 covers OpenID Connect,
        // and Shibboleth is SAML-based; both ship with Moodle.
        foreach (['oauth2', 'shibboleth'] as $auth) {
            set_config('auth', 'oauth2,shibboleth');
            $generator = $this->getDataGenerator();
            $user = $generator->create_user(['auth' => $auth, 'password' => AUTH_PASSWORD_NOT_CACHED]);
            $course = $generator->create_course();
            $generator->enrol_user($user->id, $course->id, 'editingteacher');
            $this->assertSame($auth, $DB->get_field('user', 'auth', ['id' => $user->id]));

            [, $token] = $this->create_token($user);
            $response = $this->post($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => 'moodle_get_current_user']]);
            $this->assertSame(200, $response->status, $auth);
            $this->assertSame((int) $user->id, $response->json['result']['structuredContent']['user']['id']);

            // When the administrator disables that sign-in method, its users' tokens stop working at once.
            set_config('auth', implode(',', array_diff(['oauth2', 'shibboleth'], [$auth])));
            $this->assertSame(401, $this->post($token, self::PING)->status, $auth);
            $rows = $this->audit(['eventtype' => 'auth_failure']);
            $this->assertSame('user_authdisabled', end($rows)->errorcode);
        }
    }

    public function test_site_policy_must_be_accepted(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        set_config('sitepolicy', 'https://example.com/policy');
        $this->assertSame(401, $this->post($token, self::PING)->status);
        $DB->set_field('user', 'policyagreed', 1, ['id' => $user->id]);
        $this->assertSame(200, $this->post($token, self::PING)->status);
    }

    public function test_site_administrator_token_stops_working_when_setting_is_turned_off(): void {
        set_config('allowsiteadmins', 1, 'local_aiintegration');
        [, $token] = $this->create_token(get_admin());
        $this->assertSame(200, $this->post($token, self::PING)->status);
        set_config('allowsiteadmins', 0, 'local_aiintegration');
        $this->assertSame(401, $this->post($token, self::PING)->status);
    }

    public function test_ip_restrictions(): void {
        global $DB;

        [$user] = $this->create_teacher();
        [$record, $token] = $this->create_token($user);

        set_config('ipallowlist', "198.51.100.0/24\n203.0.113.5", 'local_aiintegration');
        $this->assertSame(401, $this->post($token, self::PING)->status);
        $this->assertSame(200, $this->post($token, self::PING, [], ['ip' => '198.51.100.7'])->status);
        $this->assertSame(200, $this->post($token, self::PING, [], ['ip' => '203.0.113.5'])->status);
        set_config('ipallowlist', '', 'local_aiintegration');

        $DB->set_field('local_aiintegration_token', 'iprestriction', '203.0.113.5', ['id' => $record->id]);
        $this->assertSame(401, $this->post($token, self::PING)->status);
        $this->assertSame(200, $this->post($token, self::PING, [], ['ip' => '203.0.113.5'])->status);
        $reasons = array_map(fn($row) => $row->errorcode, $this->audit(['eventtype' => 'auth_failure']));
        $this->assertSame(['ip_site', 'ip_token'], $reasons);
    }

    public function test_origin_validation(): void {
        global $CFG;

        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);

        $response = $this->post($token, self::PING, ['Origin' => 'https://evil.example']);
        $this->assertSame(403, $response->status);
        $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $response->headers);
        $this->assertSame(403, $this->post(null, '', ['Origin' => 'https://evil.example'], ['method' => 'OPTIONS'])->status);

        $site = parse_url($CFG->wwwroot);
        $siteorigin = $site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '');
        $response = $this->post($token, self::PING, ['Origin' => $siteorigin]);
        $this->assertSame(200, $response->status);
        $this->assertSame($siteorigin, $response->headers['Access-Control-Allow-Origin']);

        set_config('allowedorigins', "https://client.example\nhttps://other.example/", 'local_aiintegration');
        $response = $this->post($token, self::PING, ['Origin' => 'https://client.example']);
        $this->assertSame(200, $response->status);
        $this->assertSame('https://client.example', $response->headers['Access-Control-Allow-Origin']);
        $this->assertSame(200, $this->post($token, self::PING, ['Origin' => 'https://other.example'])->status);
        $this->assertSame(403, $this->post($token, self::PING, ['Origin' => 'https://client.example.evil.test'])->status);
    }

    public function test_repeated_authentication_failures_are_throttled(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        set_config('ratelimitauthfail', 3, 'local_aiintegration');

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(401, $this->post('wrong', self::PING)->status);
        }
        // Even a valid token is now refused from this address, but not from another one.
        $response = $this->post($token, self::PING);
        $this->assertSame(429, $response->status);
        $this->assertGreaterThan(0, (int) $response->headers['Retry-After']);
        $this->assertSame(200, $this->post($token, self::PING, [], ['ip' => '192.0.2.99'])->status);
    }

    public function test_request_rate_limits(): void {
        [$user] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        [, $second] = $this->create_token($user);
        [$other] = $this->create_teacher();
        [, $othertoken] = $this->create_token($other);
        set_config('ratelimittoken', 3, 'local_aiintegration');
        set_config('ratelimituser', 5, 'local_aiintegration');

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(200, $this->post($token, self::PING)->status);
        }
        $response = $this->post($token, self::PING);
        $this->assertSame(429, $response->status);
        $this->assertGreaterThan(0, (int) $response->headers['Retry-After']);
        $this->assertLessThanOrEqual(60, (int) $response->headers['Retry-After']);
        $this->assertCount(1, $this->audit(['eventtype' => 'rate_limited', 'userid' => $user->id]));

        // The user limit spans all of the user's tokens: four requests are counted already.
        $this->assertSame(200, $this->post($second, self::PING)->status);
        $this->assertSame(429, $this->post($second, self::PING)->status);
        // Other users are unaffected.
        $this->assertSame(200, $this->post($othertoken, self::PING)->status);
    }
}
