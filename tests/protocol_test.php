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

use local_aiintegration\mcp\server;
use local_aiintegration\registry\tool;
use local_aiintegration\token\manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');
require_once(__DIR__ . '/fixtures/fake_tool.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\mcp\server::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\execution\executor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\registry\registry::class)]
/**
 * Tests for the MCP protocol layer.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\mcp\server
 * @covers     \local_aiintegration\execution\executor
 * @covers     \local_aiintegration\registry\registry
 */
final class protocol_test extends mcp_testcase {
    /** @var string Plaintext read-only token of a teacher. */
    private string $token;

    /** @var \stdClass The teacher. */
    private \stdClass $user;

    protected function setUp(): void {
        parent::setUp();
        [$this->user] = $this->create_teacher();
        [, $this->token] = $this->create_token($this->user);
    }

    public function test_malformed_messages(): void {
        $cases = [
            '{not json' => server::PARSE_ERROR,
            '"text"' => server::INVALID_REQUEST,
            '[]' => server::INVALID_REQUEST,
            '[{"jsonrpc":"2.0","id":1,"method":"ping"}]' => server::INVALID_REQUEST,
            '{"jsonrpc":"1.0","id":1,"method":"ping"}' => server::INVALID_REQUEST,
            '{"jsonrpc":"2.0","id":1}' => server::INVALID_REQUEST,
            '{"jsonrpc":"2.0","id":1,"method":7}' => server::INVALID_REQUEST,
            '{"jsonrpc":"2.0","id":1.5,"method":"ping"}' => server::INVALID_REQUEST,
            '{"jsonrpc":"2.0","id":1,"method":"ping","params":[1]}' => server::INVALID_PARAMS,
        ];
        foreach ($cases as $body => $code) {
            $response = $this->post($this->token, $body);
            $this->assertSame(400, $response->status, $body);
            $this->assertSame($code, $response->json['error']['code'], $body);
        }
    }

    public function test_notifications_and_responses_are_accepted_without_a_body(): void {
        foreach (
            [
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'method' => 'notifications/cancelled', 'params' => ['requestId' => 1]],
            ['jsonrpc' => '2.0', 'id' => 5, 'result' => new \stdClass()],
            ] as $message
        ) {
            $response = $this->post($this->token, $message);
            $this->assertSame(202, $response->status);
            $this->assertSame('', $response->body());
        }
    }

    public function test_legacy_initialize_negotiates_the_version(): void {
        global $DB;

        $initialize = fn($version) => $this->post($this->token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => $version, 'capabilities' => new \stdClass(),
                'clientInfo' => ['name' => 'Example <b>Client</b>', 'version' => '3.1']]]);

        foreach (server::LEGACY_VERSIONS as $version) {
            $result = $initialize($version)->json['result'];
            $this->assertSame($version, $result['protocolVersion']);
        }
        foreach (['2024-11-05', '1999-01-01', '2026-07-28'] as $version) {
            $this->assertSame('2025-11-25', $initialize($version)->json['result']['protocolVersion']);
        }
        $result = $initialize('2025-06-18')->json['result'];
        $this->assertSame(['tools' => ['listChanged' => false]], $result['capabilities']);
        $this->assertSame('moodle-local_aiintegration', $result['serverInfo']['name']);
        $this->assertNotEmpty($result['serverInfo']['version']);
        $this->assertNotEmpty($result['instructions']);

        // The self-reported client name is kept as a sanitised label.
        $client = $DB->get_field('local_aiintegration_token', 'lastclient', ['userid' => $this->user->id]);
        $this->assertSame('Example ?b?Client?/b? 3.1', $client);
    }

    public function test_legacy_requests(): void {
        $this->assertSame(200, $this->legacy($this->token, 'ping')->status);
        $this->assertSame('{"jsonrpc":"2.0","id":1,"result":{}}', $this->legacy($this->token, 'ping')->body());

        // Without the version header, as sent by 2025-03-26 clients.
        $response = $this->post($this->token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $this->assertSame(200, $response->status);
        $this->assertArrayNotHasKey('resultType', $response->json['result']);

        $response = $this->post(
            $this->token,
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'],
            ['MCP-Protocol-Version' => '2020-01-01']
        );
        $this->assertSame(400, $response->status);

        $response = $this->legacy($this->token, 'resources/list');
        $this->assertSame(200, $response->status);
        $this->assertSame(server::METHOD_NOT_FOUND, $response->json['error']['code']);
        // Discovery only exists in the per-request-metadata form, so it is held to that form's rules.
        $response = $this->legacy($this->token, 'server/discover');
        $this->assertSame(400, $response->status);
        $this->assertSame(server::HEADER_MISMATCH, $response->json['error']['code']);
    }

    public function test_modern_discover_and_list(): void {
        $response = $this->modern($this->token, 'server/discover');
        $this->assertSame(200, $response->status, $response->body());
        $result = json_decode($response->body(), true)['result'];
        $this->assertSame('complete', $result['resultType']);
        $this->assertSame(['2026-07-28'], $result['supportedVersions']);
        $this->assertSame(['tools' => []], $result['capabilities']);
        $this->assertStringContainsString('"capabilities":{"tools":{}}', $response->body());
        $this->assertSame('moodle-local_aiintegration', $result['_meta']['io.modelcontextprotocol/serverInfo']['name']);
        $this->assertIsInt($result['ttlMs']);
        $this->assertContains($result['cacheScope'], ['public', 'private']);

        $response = $this->modern($this->token, 'tools/list');
        $result = $response->json['result'];
        $this->assertSame('complete', $result['resultType']);
        $this->assertSame(0, $result['ttlMs']);
        $this->assertSame('private', $result['cacheScope']);
        $this->assertNotEmpty($result['tools']);

        // The client name sent with the request reaches the audit log.
        $this->modern($this->token, 'tools/call', ['name' => 'moodle_get_current_user']);
        $rows = $this->audit(['eventtype' => 'tool_call']);
        $this->assertSame('PHPUnit Client 1.2', end($rows)->client);
    }

    public function test_modern_header_validation(): void {
        $call = ['name' => 'moodle_get_current_user', 'arguments' => new \stdClass()];
        $cases = [
            'missing version header' => ['tools/list', [], ['MCP-Protocol-Version' => null], server::HEADER_MISMATCH],
            'version header differs' => ['tools/list', [], ['MCP-Protocol-Version' => '2025-11-25'], server::HEADER_MISMATCH],
            'missing method header' => ['tools/list', [], ['Mcp-Method' => null], server::HEADER_MISMATCH],
            'method header differs' => ['tools/list', [], ['Mcp-Method' => 'tools/call'], server::HEADER_MISMATCH],
            'missing name header' => ['tools/call', $call, ['Mcp-Name' => null], server::HEADER_MISMATCH],
            'name header differs' => ['tools/call', $call, ['Mcp-Name' => 'moodle_list_my_courses'], server::HEADER_MISMATCH],
        ];
        foreach ($cases as $label => [$method, $params, $headers, $code]) {
            $response = $this->modern($this->token, $method, $params, $headers);
            $this->assertSame(400, $response->status, $label);
            $this->assertSame($code, $response->json['error']['code'], $label);
        }
        // Nothing was executed by the rejected calls.
        $this->assertCount(0, $this->audit(['eventtype' => 'tool_call']));

        $encoded = '=?base64?' . base64_encode('moodle_get_current_user') . '?=';
        $response = $this->modern($this->token, 'tools/call', $call, ['Mcp-Name' => $encoded]);
        $this->assertSame(200, $response->status, $response->body());
        $this->assertFalse($response->json['result']['isError']);

        $response = $this->modern($this->token, 'tools/list', [], [], '2030-01-01');
        $this->assertSame(400, $response->status);
        $this->assertSame(server::UNSUPPORTED_PROTOCOL_VERSION, $response->json['error']['code']);
        $this->assertSame('2030-01-01', $response->json['error']['data']['requested']);
        $this->assertContains('2026-07-28', $response->json['error']['data']['supported']);

        $response = $this->modern($this->token, 'resources/list');
        $this->assertSame(404, $response->status);
        $this->assertSame(server::METHOD_NOT_FOUND, $response->json['error']['code']);
    }

    public function test_tool_definitions(): void {
        $response = $this->legacy($this->token, 'tools/list');
        $tools = json_decode($response->body(), true)['result']['tools'];
        $names = array_column($tools, 'name');
        $this->assertSame(['moodle_get_course_contents', 'moodle_get_current_user', 'moodle_list_my_courses'], $names);
        foreach ($tools as $tool) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,63}$/', $tool['name']);
            $this->assertNotEmpty($tool['title']);
            $this->assertGreaterThan(40, strlen($tool['description']));
            $this->assertSame('object', $tool['inputSchema']['type']);
            $this->assertSame('object', $tool['outputSchema']['type']);
            $this->assertTrue($tool['annotations']['readOnlyHint']);
            $this->assertFalse($tool['annotations']['destructiveHint']);
        }
        // An empty set of properties must be a JSON object, not a JSON array.
        $this->assertStringContainsString('"properties":{}', $response->body());
        $this->assertStringNotContainsString('"properties":[]', $response->body());
    }

    public function test_tools_list_pagination(): void {
        $fakes = [];
        for ($i = 0; $i < 60; $i++) {
            $fakes[] = new fake_tool(sprintf('test_tool_%02d', $i));
        }
        registry\registry::set_test_tools($fakes);

        $first = $this->legacy($this->token, 'tools/list')->json['result'];
        $this->assertCount(50, $first['tools']);
        $second = $this->legacy($this->token, 'tools/list', ['cursor' => $first['nextCursor']])->json['result'];
        $this->assertCount(13, $second['tools']);
        $this->assertArrayNotHasKey('nextCursor', $second);
        $names = array_merge(array_column($first['tools'], 'name'), array_column($second['tools'], 'name'));
        $this->assertCount(63, array_unique($names));
        $sorted = $names;
        sort($sorted);
        $this->assertSame($sorted, $names, 'The order must be deterministic.');

        $response = $this->legacy($this->token, 'tools/list', ['cursor' => 'garbage!']);
        $this->assertSame(server::INVALID_PARAMS, $response->json['error']['code']);
    }

    public function test_unknown_tool_and_bad_params(): void {
        $response = $this->legacy($this->token, 'tools/call', ['name' => 'moodle_<script>']);
        $this->assertSame(server::INVALID_PARAMS, $response->json['error']['code']);
        $this->assertSame('Unknown tool: moodle_?script?', $response->json['error']['message']);
        $this->assertSame(server::INVALID_PARAMS, $this->legacy($this->token, 'tools/call')->json['error']['code']);
        $response = $this->legacy($this->token, 'tools/call', ['name' => 'moodle_get_current_user', 'arguments' => [1, 2]]);
        $this->assertSame(server::INVALID_PARAMS, $response->json['error']['code']);
    }

    public function test_invalid_arguments_are_a_tool_error(): void {
        $fake = new fake_tool('test_read');
        registry\registry::set_test_tools([$fake]);

        foreach ([['value' => 5], ['value' => str_repeat('x', 21)], ['other' => 'x']] as $arguments) {
            $result = $this->call_tool($this->token, 'test_read', $arguments);
            $this->assertTrue($result['isError']);
            $this->assertArrayNotHasKey('structuredContent', $result);
            $error = json_decode($result['content'][0]['text'], true);
            $this->assertSame('invalid_arguments', $error['error']);
        }
        $this->assertSame(0, $fake->calls);
        $rows = $this->audit(['eventtype' => 'tool_call']);
        $this->assertCount(3, $rows);
        $this->assertSame('error', $rows[0]->status);
        $this->assertSame('invalid_arguments', $rows[0]->errorcode);

        $result = $this->call_tool($this->token, 'test_read', ['value' => 'fine']);
        $this->assertFalse($result['isError']);
        $this->assertSame(['ok' => true], $result['structuredContent']);
        $this->assertSame('{"ok":true}', $result['content'][0]['text']);
        $this->assertSame(1, $fake->calls);
    }

    public function test_read_only_token_cannot_reach_write_tools(): void {
        $write = new fake_tool('test_write', tool::OP_WRITE);
        $sensitive = new fake_tool('test_sensitive', tool::OP_SENSITIVE);
        registry\registry::set_test_tools([$write, $sensitive]);
        [, $writetoken] = $this->create_token($this->user, manager::SCOPE_WRITE);

        $names = array_column($this->legacy($this->token, 'tools/list')->json['result']['tools'], 'name');
        $this->assertNotContains('test_write', $names);
        $this->assertNotContains('test_sensitive', $names);
        foreach (['test_write', 'test_sensitive'] as $name) {
            $response = $this->legacy($this->token, 'tools/call', ['name' => $name]);
            $this->assertSame('Unknown tool: ' . $name, $response->json['error']['message']);
        }
        $this->assertSame(0, $write->calls + $sensitive->calls);

        // The executor refuses too, should a write tool ever get past the registry.
        $identity = new auth\identity($this->user, manager::find($this->token), self::IP);
        [$success, $data] = execution\executor::run($write, [], $identity);
        $this->assertFalse($success);
        $this->assertSame('read_only_token', $data['error']);
        $this->assertSame(0, $write->calls);

        $tools = array_column($this->legacy($writetoken, 'tools/list')->json['result']['tools'], null, 'name');
        $this->assertFalse($tools['test_write']['annotations']['readOnlyHint']);
        $this->assertFalse($tools['test_write']['annotations']['destructiveHint']);
        $this->assertTrue($tools['test_sensitive']['annotations']['destructiveHint']);
        $this->assertFalse($this->call_tool($writetoken, 'test_write')['isError']);
        $this->assertSame(1, $write->calls);
    }

    public function test_internal_failures_do_not_leak_details(): void {
        global $DB;

        registry\registry::set_test_tools([
            new fake_tool('test_crash', tool::OP_READ, function () {
                throw new \RuntimeException('SELECT secret FROM /var/www/moodle/config.php');
            }),
            new fake_tool('test_dberror', tool::OP_READ, fn() => $DB->get_records('local_aiintegration_nonexistent')),
            new fake_tool('test_denied', tool::OP_READ, function () {
                require_capability('moodle/site:config', \context_system::instance());
            }),
        ]);

        foreach (['test_crash' => 'internal_error', 'test_dberror' => null, 'test_denied' => 'access_denied'] as $name => $code) {
            $result = $this->call_tool($this->token, $name);
            $this->assertTrue($result['isError']);
            $text = $result['content'][0]['text'];
            foreach (['SELECT', '/var/www', 'config.php', 'nonexistent', 'site:config', 'Stack', '#0'] as $leak) {
                $this->assertStringNotContainsString($leak, $text, $name);
            }
            if ($code) {
                $this->assertSame($code, json_decode($text, true)['error']);
            }
        }
        $this->assertDebuggingCalledCount(2);
        $statuses = array_map(fn($row) => $row->status, $this->audit(['eventtype' => 'tool_call']));
        $this->assertSame(['error', 'error', 'denied'], $statuses);
    }

    public function test_tool_call_fires_event_and_can_be_left_unrecorded(): void {
        $sink = $this->redirectEvents();
        $this->call_tool($this->token, 'moodle_get_current_user');
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof event\tool_executed));
        $this->assertCount(1, $events);
        $this->assertEquals($this->user->id, $events[0]->userid);
        $this->assertSame('moodle_get_current_user', $events[0]->other['toolname']);
        $this->assertCount(1, $this->audit(['eventtype' => 'tool_call']));

        set_config('auditenabled', 0, 'local_aiintegration');
        $this->call_tool($this->token, 'moodle_get_current_user');
        $this->assertCount(1, $this->audit(['eventtype' => 'tool_call']));
    }
}
