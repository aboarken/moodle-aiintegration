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

use local_aiintegration\oauth\authorization;
use local_aiintegration\oauth\client_registry;
use local_aiintegration\oauth\metadata;
use local_aiintegration\oauth\oauth_exception;
use local_aiintegration\oauth\redirect_exception;
use local_aiintegration\oauth\token_service;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\oauth\authorization::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\oauth\client_registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\oauth\metadata::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\oauth\token_service::class)]
/**
 * Tests for the OAuth authorization server.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\oauth\authorization
 * @covers     \local_aiintegration\oauth\client_registry
 * @covers     \local_aiintegration\oauth\metadata
 * @covers     \local_aiintegration\oauth\token_service
 */
final class oauth_test extends mcp_testcase {
    /** @var string A PKCE code verifier. */
    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    /** @var string Redirect URI of the test client. */
    private const REDIRECT = 'https://client.example/callback';

    /** @var array A ping request. */
    private const PING = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

    protected function setUp(): void {
        parent::setUp();
        set_config('oauthenabled', 1, 'local_aiintegration');
    }

    /**
     * The PKCE challenge for the test verifier.
     *
     * @return string
     */
    private static function challenge(): string {
        return rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');
    }

    /**
     * Register a client.
     *
     * @param array $metadata Overrides of the client metadata.
     * @return \stdClass
     */
    private function client(array $metadata = []): \stdClass {
        return client_registry::register($metadata + ['client_name' => 'Example Assistant',
            'redirect_uris' => [self::REDIRECT, 'http://127.0.0.1:3000/cb']], '192.0.2.1');
    }

    /**
     * Authorization request parameters.
     *
     * @param \stdClass $client The client.
     * @param array $overrides Parameter overrides; a null value removes a parameter.
     * @return array
     */
    private function request_params(\stdClass $client, array $overrides = []): array {
        return array_filter($overrides + [
            'response_type' => 'code',
            'client_id' => $client->clientid,
            'redirect_uri' => self::REDIRECT,
            'state' => 'xyz123',
            'code_challenge' => self::challenge(),
            'code_challenge_method' => 'S256',
            'scope' => 'moodle:read',
            'resource' => config::endpoint_url()->out(false),
        ], fn($value) => $value !== null);
    }

    /**
     * Run the flow up to the authorization code.
     *
     * @param \stdClass $client The client.
     * @param \stdClass $user The approving user.
     * @param string $requested Requested scope parameter.
     * @param string $granted Access the user grants.
     * @return string The authorization code.
     */
    private function authorize(
        \stdClass $client,
        \stdClass $user,
        string $requested = 'moodle:read',
        string $granted = 'read'
    ): string {
        $this->setUser($user);
        $request = authorization::parse_request($this->request_params($client, ['scope' => $requested]));
        $url = authorization::approve($request, $user, $granted);
        $this->setUser(null);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith(self::REDIRECT . '?', $url);
        $this->assertSame('xyz123', $query['state']);
        $this->assertSame(config::oauth_issuer(), $query['iss']);
        return $query['code'];
    }

    /**
     * Exchange an authorization code.
     *
     * @param \stdClass $client The client.
     * @param string $code The code.
     * @param array $overrides Parameter overrides.
     * @return array The token response.
     */
    private function exchange(\stdClass $client, string $code, array $overrides = []): array {
        return token_service::handle($overrides + [
            'grant_type' => 'authorization_code',
            'client_id' => $client->clientid,
            'code' => $code,
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => self::VERIFIER,
            'resource' => config::endpoint_url()->out(false),
        ]);
    }

    /**
     * Assert that a callable is refused with an OAuth error.
     *
     * @param string $error Expected error code.
     * @param callable $callable The call.
     */
    private function assert_oauth_error(string $error, callable $callable): void {
        try {
            $callable();
            $this->fail("Expected OAuth error $error.");
        } catch (oauth_exception $e) {
            $this->assertSame($error, $e->error, $e->getMessage());
        }
    }

    public function test_discovery_documents(): void {
        global $CFG;

        $server = metadata::authorization_server();
        $this->assertSame($CFG->wwwroot . '/local/aiintegration/oauth.php', $server['issuer']);
        $this->assertSame(['S256'], $server['code_challenge_methods_supported']);
        $this->assertSame(['code'], $server['response_types_supported']);
        $this->assertSame(['none'], $server['token_endpoint_auth_methods_supported']);
        $this->assertTrue($server['authorization_response_iss_parameter_supported']);
        $this->assertTrue($server['client_id_metadata_document_supported']);
        foreach (['authorization_endpoint', 'token_endpoint', 'registration_endpoint', 'revocation_endpoint'] as $endpoint) {
            $this->assertStringStartsWith($CFG->wwwroot . '/local/aiintegration/oauth/', $server[$endpoint]);
        }
        set_config('oauthdcr', 0, 'local_aiintegration');
        set_config('oauthcimd', 0, 'local_aiintegration');
        $server = metadata::authorization_server();
        $this->assertArrayNotHasKey('registration_endpoint', $server);
        $this->assertFalse($server['client_id_metadata_document_supported']);

        $resource = metadata::protected_resource();
        $this->assertSame($CFG->wwwroot . '/local/aiintegration/mcp.php', $resource['resource']);
        $this->assertSame([$server['issuer']], $resource['authorization_servers']);
        $this->assertNotContains('offline_access', $resource['scopes_supported']);

        $this->assertTrue(metadata::is_our_resource($resource['resource']));
        $mixedcase = strtoupper(substr($resource['resource'], 0, 5)) . substr($resource['resource'], 5) . '/';
        $this->assertTrue(metadata::is_our_resource($mixedcase));
        foreach (['', 'https://other.example/mcp', $CFG->wwwroot, $resource['resource'] . '#x', 'mcp.php'] as $other) {
            $this->assertFalse(metadata::is_our_resource($other), $other);
        }
    }

    public function test_unauthorized_response_points_to_the_authorization_server(): void {
        $response = $this->post(null, self::PING);
        $this->assertSame(401, $response->status);
        $this->assertStringContainsString(
            'resource_metadata="' . config::oauth_url('resource') . '"',
            $response->headers['WWW-Authenticate']
        );
        $this->assertStringContainsString('scope="moodle:read moodle:write"', $response->headers['WWW-Authenticate']);
        set_config('oauthenabled', 0, 'local_aiintegration');
        $this->assertStringNotContainsString('resource_metadata', $this->post(null, self::PING)->headers['WWW-Authenticate']);
    }

    public function test_dynamic_registration(): void {
        global $DB;

        $client = $this->client(['client_name' => "Nice\n<b>Bot</b>  9000"]);
        $this->assertMatchesRegularExpression('/^mac_[A-Za-z0-9_-]{32}$/', $client->clientid);
        $this->assertSame('Nice Bot 9000', $client->name);
        $this->assertSame('dcr', $client->source);
        $this->assertEquals($client->id, client_registry::find($client->clientid)->id);
        $this->assertNull(client_registry::find('mac_unknown'));
        $this->assertNull(client_registry::find(''));

        $bad = [
            ['redirect_uris' => []],
            ['redirect_uris' => 'https://client.example/cb'],
            ['redirect_uris' => ['javascript:alert(1)']],
            ['redirect_uris' => ['data:text/html,x']],
            ['redirect_uris' => ['http://client.example/cb']],
            ['redirect_uris' => ['https://client.example/cb#frag']],
            ['redirect_uris' => ['https://user:pw@client.example/cb']],
            ['redirect_uris' => ['/relative']],
            ['redirect_uris' => ["https://client.example/a b"]],
        ];
        foreach ($bad as $metadata) {
            $this->assert_oauth_error('invalid_redirect_uri', fn() => client_registry::register($metadata, '192.0.2.1'));
        }
        foreach (
            [['token_endpoint_auth_method' => 'client_secret_post'], ['grant_types' => ['implicit']],
                ['grant_types' => ['client_credentials', 'authorization_code']], ['response_types' => ['token']]] as $extra
        ) {
            $this->assert_oauth_error('invalid_client_metadata', fn() => $this->client($extra));
        }
        // Native application schemes and loopback addresses are fine.
        $native = client_registry::register(
            ['redirect_uris' => ['cursor://callback', 'http://localhost/cb', 'http://[::1]:8/cb']],
            '192.0.2.1'
        );
        $this->assertSame('Unnamed application', $native->name);
        $this->assertSame(2, $DB->count_records('local_aiintegration_oaclient'));

        set_config('oauthdcr', 0, 'local_aiintegration');
        $this->assert_oauth_error('access_denied', fn() => $this->client());
    }

    public function test_redirect_uri_matching(): void {
        $client = $this->client();
        $this->assertTrue(client_registry::redirect_uri_matches($client, self::REDIRECT));
        // The port of a loopback address may differ; nothing else may.
        $this->assertTrue(client_registry::redirect_uri_matches($client, 'http://127.0.0.1:51234/cb'));
        $this->assertTrue(client_registry::redirect_uri_matches($client, 'http://127.0.0.1/cb'));
        foreach (
            ['https://client.example/callback/', 'https://client.example/callback?x=1', 'https://client.example/other',
                'https://client.example.evil.test/callback', 'https://CLIENT.example/callback', 'http://127.0.0.1:3000/other',
                'http://localhost:3000/cb', 'https://127.0.0.1:3000/cb', ''] as $uri
        ) {
            $this->assertFalse(client_registry::redirect_uri_matches($client, $uri), $uri);
        }
    }

    public function test_client_metadata_documents(): void {
        global $DB;

        $url = 'https://assistant.example/oauth/client.json';
        $document = ['client_id' => $url, 'client_name' => 'Hosted Assistant', 'redirect_uris' => [self::REDIRECT]];
        \curl::mock_response(json_encode($document));
        $client = client_registry::find($url);
        $this->assertSame('cimd', $client->source);
        $this->assertSame('Hosted Assistant', $client->name);
        $this->assertTrue(client_registry::redirect_uri_matches($client, self::REDIRECT));
        // The cached copy is used until it is an hour old, then the document is fetched again.
        $this->assertEquals($client->id, client_registry::find($url)->id);
        $DB->set_field('local_aiintegration_oaclient', 'timemodified', time() - 2 * HOURSECS, ['id' => $client->id]);
        \curl::mock_response(json_encode(['client_name' => 'Renamed'] + $document));
        $this->assertSame('Renamed', client_registry::find($url)->name);
        $this->assertSame(1, $DB->count_records('local_aiintegration_oaclient'));

        // Documents that do not describe the requested client, or are unusable, are rejected.
        $other = 'https://assistant.example/other.json';
        foreach (
            [json_encode($document), 'not json', json_encode(['client_id' => $other]),
                json_encode(['client_id' => $other, 'client_name' => 'X', 'redirect_uris' => ['javascript:1']])] as $body
        ) {
            \curl::mock_response($body);
            $this->assertNull(client_registry::find($other), $body);
        }
        // Only https addresses with a path are treated as documents; nothing is fetched for anything else.
        foreach (
            ['http://assistant.example/client.json', 'https://assistant.example', 'https://assistant.example/',
                'https://u:p@assistant.example/c.json', 'https://assistant.example/c.json#f'] as $notdocument
        ) {
            $this->assertFalse(client_registry::is_metadata_document_url($notdocument), $notdocument);
            $this->assertNull(client_registry::find($notdocument));
        }

        set_config('oauthcimd', 0, 'local_aiintegration');
        $this->assertNull(client_registry::find($url));
    }

    public function test_authorization_request_validation(): void {
        $client = $this->client();

        // Problems with the client or the return address are shown to the user, never redirected.
        $this->assert_oauth_error(
            'invalid_client',
            fn() => authorization::parse_request($this->request_params($client, ['client_id' => 'mac_nobody']))
        );
        foreach (['https://evil.example/callback', null, 'javascript:alert(1)'] as $redirect) {
            $this->assert_oauth_error(
                'invalid_redirect_uri',
                fn() => authorization::parse_request($this->request_params($client, ['redirect_uri' => $redirect]))
            );
        }

        // Other problems are reported to the client through its registered return address.
        $cases = [
            'unsupported_response_type' => ['response_type' => 'token'],
            'invalid_request' => ['code_challenge' => null],
            'invalid_request ' => ['code_challenge_method' => 'plain'],
            'invalid_request  ' => ['code_challenge' => 'short'],
            'invalid_target' => ['resource' => 'https://other.example/mcp'],
        ];
        foreach ($cases as $error => $overrides) {
            try {
                authorization::parse_request($this->request_params($client, $overrides));
                $this->fail('Expected ' . $error);
            } catch (redirect_exception $e) {
                parse_str(parse_url($e->url(), PHP_URL_QUERY), $query);
                $this->assertStringStartsWith(self::REDIRECT . '?', $e->url());
                $this->assertSame(trim($error), $query['error']);
                $this->assertSame('xyz123', $query['state']);
                $this->assertSame(config::oauth_issuer(), $query['iss']);
                $this->assertArrayNotHasKey('code', $query);
            }
        }

        $request = authorization::parse_request($this->request_params($client));
        $this->assertSame('read', $request->scope);
        $request = authorization::parse_request($this->request_params($client, ['scope' => 'openid moodle:write extra']));
        $this->assertSame('write', $request->scope);
        $request = authorization::parse_request($this->request_params($client, ['scope' => null, 'resource' => null]));
        $this->assertSame('read', $request->scope);

        set_config('oauthenabled', 0, 'local_aiintegration');
        $this->assert_oauth_error(
            'temporarily_unavailable',
            fn() => authorization::parse_request($this->request_params($client))
        );
    }

    public function test_full_flow_issues_a_working_token(): void {
        global $DB;

        [$user] = $this->create_teacher();
        $client = $this->client();
        $code = $this->authorize($client, $user);
        // Only a hash of the code is stored.
        $this->assertFalse($DB->record_exists('local_aiintegration_oacode', ['codehash' => $code]));

        $tokens = $this->exchange($client, $code);
        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertSame('moodle:read', $tokens['scope']);
        $this->assertEqualsWithDelta(3600, $tokens['expires_in'], 5);
        $this->assertMatchesRegularExpression('/^mai_[A-Za-z0-9_-]{43}$/', $tokens['access_token']);
        $this->assertMatchesRegularExpression('/^mar_[A-Za-z0-9_-]{43}$/', $tokens['refresh_token']);

        // The access token works at the MCP endpoint, as the approving user.
        $result = $this->call_tool($tokens['access_token'], 'moodle_get_current_user');
        $this->assertSame((int) $user->id, $result['structuredContent']['user']['id']);
        $this->assertSame('read', $result['structuredContent']['access_token']['scope']);
        $this->assertSame('Example Assistant', $result['structuredContent']['access_token']['name']);

        // Neither token is stored in clear, and the connection shows up in the user's list.
        $record = $DB->get_record('local_aiintegration_token', ['userid' => $user->id], '*', MUST_EXIST);
        foreach ((array) $record as $value) {
            $this->assertStringNotContainsString(substr($tokens['access_token'], 12, 20), (string) $value);
            $this->assertStringNotContainsString(substr($tokens['refresh_token'], 12, 20), (string) $value);
        }
        $this->assertEquals($client->id, $record->oauthclientid);
        $this->assertEqualsWithDelta(time() + 30 * DAYSECS, $record->refreshexpires, 5);
        $this->assertSame('active', manager::connection_status($record));
        $this->assertCount(1, manager::get_user_tokens($user->id));
        // Connections are not counted against the limit on personal tokens.
        $this->assertCount(0, manager::get_active_tokens($user->id));

        // The owner can end the connection, which stops the access token and the refresh token.
        manager::revoke($record->id, $user->id);
        $this->assertSame(401, $this->post($tokens['access_token'], self::PING)->status);
        $this->assert_oauth_error('invalid_grant', fn() => token_service::handle(['grant_type' => 'refresh_token',
            'client_id' => $client->clientid, 'refresh_token' => $tokens['refresh_token']]));
    }

    public function test_user_decides_the_access_but_never_more_than_requested(): void {
        [$user] = $this->create_teacher();
        $client = $this->client();

        $tokens = $this->exchange($client, $this->authorize($client, $user, 'moodle:read moodle:write', 'write'));
        $this->assertSame('moodle:read moodle:write', $tokens['scope']);
        $tokens = $this->exchange($client, $this->authorize($client, $user, 'moodle:read moodle:write', 'read'));
        $this->assertSame('moodle:read', $tokens['scope']);
        // A forged form value cannot widen a read-only request.
        $tokens = $this->exchange($client, $this->authorize($client, $user, 'moodle:read', 'write'));
        $this->assertSame('moodle:read', $tokens['scope']);
    }

    public function test_who_may_approve(): void {
        $generator = $this->getDataGenerator();
        $client = $this->client();
        $student = $generator->create_and_enrol($generator->create_course(), 'student');
        foreach ([$student, get_admin()] as $user) {
            $this->setUser($user);
            $request = authorization::parse_request($this->request_params($client));
            $this->assert_oauth_error('access_denied', fn() => authorization::approve($request, $user, 'read'));
        }
        [$teacher] = $this->create_teacher();
        $this->setAdminUser();
        \core\session\manager::loginas($teacher->id, \context_system::instance());
        $request = authorization::parse_request($this->request_params($client));
        $this->assert_oauth_error('access_denied', fn() => authorization::approve($request, $teacher, 'read'));
    }

    public function test_code_exchange_is_strict(): void {
        global $DB;

        [$user] = $this->create_teacher();
        $client = $this->client();
        $other = $this->client();

        $attempts = [
            ['code_verifier' => str_repeat('a', 43)],
            ['code_verifier' => ''],
            ['redirect_uri' => 'http://127.0.0.1:3000/cb'],
            ['client_id' => $other->clientid],
            ['code' => 'mao_' . str_repeat('A', 43)],
        ];
        foreach ($attempts as $overrides) {
            $code = $this->authorize($client, $user);
            $exchanger = isset($overrides['client_id']) ? $other : $client;
            $this->assert_oauth_error('invalid_grant', fn() => $this->exchange($exchanger, $code, $overrides));
            if (!isset($overrides['code']) && !isset($overrides['client_id'])) {
                // A failed attempt burns the code: the right values no longer work either.
                $this->assert_oauth_error('invalid_grant', fn() => $this->exchange($client, $code));
            }
        }
        $this->assertSame(0, $DB->count_records('local_aiintegration_token'));

        $code = $this->authorize($client, $user);
        $this->assert_oauth_error(
            'invalid_target',
            fn() => $this->exchange($client, $code, ['resource' => 'https://other.example/mcp'])
        );
        $this->assert_oauth_error('invalid_client', fn() => $this->exchange($client, $code, ['client_id' => 'mac_none']));
        $this->assert_oauth_error(
            'unsupported_grant_type',
            fn() => $this->exchange($client, $code, ['grant_type' => 'password'])
        );

        // Expired code.
        $code = $this->authorize($client, $user);
        $DB->set_field('local_aiintegration_oacode', 'timeexpires', time() - 1, ['codehash' => hash('sha256', $code)]);
        $this->assert_oauth_error('invalid_grant', fn() => $this->exchange($client, $code));

        // The user lost access between approving and the exchange.
        $code = $this->authorize($client, $user);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assert_oauth_error('access_denied', fn() => $this->exchange($client, $code));
    }

    public function test_replayed_code_withdraws_the_token(): void {
        [$user] = $this->create_teacher();
        $client = $this->client();
        $code = $this->authorize($client, $user);
        $tokens = $this->exchange($client, $code);
        $this->assertSame(200, $this->post($tokens['access_token'], self::PING)->status);

        $this->assert_oauth_error('invalid_grant', fn() => $this->exchange($client, $code));
        $this->assertSame(401, $this->post($tokens['access_token'], self::PING)->status);
        $this->assertCount(1, $this->audit(['eventtype' => 'oauth_code_replay']));
    }

    public function test_refresh_rotates_and_detects_reuse(): void {
        global $DB;

        [$user] = $this->create_teacher();
        $client = $this->client();
        $first = $this->exchange($client, $this->authorize($client, $user, 'moodle:read moodle:write', 'write'));
        $refresh = fn(string $token, ?\stdClass $with = null) => token_service::handle(['grant_type' => 'refresh_token',
            'client_id' => ($with ?? $client)->clientid, 'refresh_token' => $token]);

        $second = $refresh($first['refresh_token']);
        $this->assertNotSame($first['access_token'], $second['access_token']);
        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->assertSame('moodle:read moodle:write', $second['scope']);
        // One row per connection; the old access token stops working, the new one works.
        $this->assertSame(1, $DB->count_records('local_aiintegration_token'));
        $this->assertSame(401, $this->post($first['access_token'], self::PING)->status);
        $this->assertSame(200, $this->post($second['access_token'], self::PING)->status);

        // Another client cannot use the refresh token.
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($second['refresh_token'], $this->client()));
        $this->assert_oauth_error('invalid_grant', fn() => $refresh('mar_' . str_repeat('x', 43)));
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($second['access_token']));

        // Presenting the replaced refresh token ends the whole connection.
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($first['refresh_token']));
        $this->assertSame(401, $this->post($second['access_token'], self::PING)->status);
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($second['refresh_token']));
        $this->assertCount(1, $this->audit(['eventtype' => 'oauth_refresh_reuse']));
    }

    public function test_refresh_respects_lifetimes_and_account_state(): void {
        global $DB;

        [$user, $course] = $this->create_teacher();
        $client = $this->client();
        set_config('oauthaccesslifetime', 10, 'local_aiintegration');
        set_config('oauthgrantlifetime', 2, 'local_aiintegration');
        $tokens = $this->exchange($client, $this->authorize($client, $user));
        $this->assertEqualsWithDelta(600, $tokens['expires_in'], 5);
        $record = $DB->get_record('local_aiintegration_token', ['userid' => $user->id]);
        $this->assertEqualsWithDelta(time() + 2 * DAYSECS, $record->refreshexpires, 5);
        $refresh = fn(string $token) => token_service::handle(['grant_type' => 'refresh_token',
            'client_id' => $client->clientid, 'refresh_token' => $token]);

        // The access token never outlives the connection.
        $DB->set_field('local_aiintegration_token', 'refreshexpires', time() + 60, ['id' => $record->id]);
        $tokens = $refresh($tokens['refresh_token']);
        $this->assertLessThanOrEqual(60, $tokens['expires_in']);

        // An expired access token is refused, and the connection still counts as active while it can be refreshed.
        $DB->set_field('local_aiintegration_token', 'timeexpires', time() - 1, ['id' => $record->id]);
        $this->assertSame(401, $this->post($tokens['access_token'], self::PING)->status);
        $this->assertSame('active', manager::connection_status(
            $DB->get_record('local_aiintegration_token', ['id' => $record->id])
        ));

        // Losing the capability stops refreshing.
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_unassign($role->id, $user->id, \context_course::instance($course->id)->id);
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($tokens['refresh_token']));
        role_assign($role->id, $user->id, \context_course::instance($course->id)->id);
        $tokens = $refresh($tokens['refresh_token']);

        // The end of the connection.
        $DB->set_field('local_aiintegration_token', 'refreshexpires', time() - 1, ['id' => $record->id]);
        $this->assert_oauth_error('invalid_grant', fn() => $refresh($tokens['refresh_token']));
        $DB->set_field('local_aiintegration_token', 'timeexpires', time() - 1, ['id' => $record->id]);
        $this->assertSame('expired', manager::connection_status(
            $DB->get_record('local_aiintegration_token', ['id' => $record->id])
        ));
    }

    public function test_revocation_endpoint(): void {
        [$user] = $this->create_teacher();
        $client = $this->client();
        [, $personal] = $this->create_token($user);

        foreach (['access_token', 'refresh_token'] as $kind) {
            $tokens = $this->exchange($client, $this->authorize($client, $user));
            token_service::revoke(['token' => $tokens[$kind]]);
            $this->assertSame(401, $this->post($tokens['access_token'], self::PING)->status);
        }
        // Unknown tokens are ignored, and personal tokens cannot be revoked through this endpoint.
        token_service::revoke(['token' => 'whatever']);
        token_service::revoke(['token' => $personal]);
        $this->assertSame(200, $this->post($personal, self::PING)->status);
        $this->assert_oauth_error('invalid_request', fn() => token_service::revoke([]));
    }

    public function test_cleanup(): void {
        global $DB;

        [$user] = $this->create_teacher();
        $used = $this->client();
        $this->exchange($used, $this->authorize($used, $user));
        $stale = $this->client();
        $fresh = $this->client();
        $old = time() - 40 * DAYSECS;
        $DB->set_field('local_aiintegration_oaclient', 'timecreated', $old, ['id' => $stale->id]);
        $DB->set_field('local_aiintegration_oaclient', 'timecreated', $old, ['id' => $used->id]);
        $DB->set_field('local_aiintegration_oaclient', 'timelastused', $old, ['id' => $used->id]);
        $DB->set_field('local_aiintegration_oacode', 'timeexpires', time() - 2 * DAYSECS, []);

        $this->assertSame(1, client_registry::cleanup());
        $remaining = $DB->get_fieldset_select('local_aiintegration_oaclient', 'id', '1 = 1');
        $this->assertEqualsCanonicalizing([$used->id, $fresh->id], $remaining);
        $this->assertSame(0, $DB->count_records('local_aiintegration_oacode'));

        // An expired connection is kept for the retention period, then removed together with its refresh token.
        $DB->set_field('local_aiintegration_token', 'timeexpires', $old, []);
        $this->assertSame(0, manager::cleanup());
        $DB->set_field('local_aiintegration_token', 'refreshexpires', $old, []);
        $this->assertSame(1, manager::cleanup());
    }
}
