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
use local_aiintegration\mcp\http_request;
use local_aiintegration\mcp\http_response;
use local_aiintegration\token\manager;

/**
 * Base class for tests that talk to the MCP endpoint.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class mcp_testcase extends \advanced_testcase {
    /** @var string Address test requests come from. */
    protected const IP = '192.0.2.10';

    /**
     * Enable the integration.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_aiintegration');
        // The toolsets a fresh installation starts with, whatever this test site had saved before.
        set_config('enabledtoolsets', config::DEFAULTS['enabledtoolsets'], 'local_aiintegration');
        \local_aiintegration\provider\manager::reset();
    }

    /**
     * Remove test tools.
     */
    protected function tearDown(): void {
        \local_aiintegration\registry\registry::set_test_tools(null);
        \local_aiintegration\provider\manager::set_test_adapters(null);
        parent::tearDown();
    }

    /**
     * Create a user who teaches a new course.
     *
     * @param array $courserecord Properties of the course.
     * @return array [\stdClass user, \stdClass course]
     */
    protected function create_teacher(array $courserecord = []): array {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course($courserecord);
        $generator->enrol_user($user->id, $course->id, 'editingteacher');
        return [$user, $course];
    }

    /**
     * Create a token for a user.
     *
     * @param \stdClass $user The owner.
     * @param string $scope read or write.
     * @param int $hours Validity.
     * @return array [\stdClass record, string plaintext]
     */
    protected function create_token(\stdClass $user, string $scope = manager::SCOPE_READ, int $hours = 8): array {
        $this->setUser($user);
        $result = manager::create($user, 'Test token', $hours, $scope);
        $this->setUser(null);
        return $result;
    }

    /**
     * Send a POST request to the endpoint.
     *
     * @param string|null $token Plaintext token, or null for no Authorization header.
     * @param array|string $message JSON-RPC message, or a raw body.
     * @param array $headers Extra headers.
     * @param array $options ip, https or method overrides.
     * @return http_response
     */
    protected function post(?string $token, $message, array $headers = [], array $options = []): http_response {
        $headers += ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'];
        if ($token !== null) {
            $headers += ['Authorization' => 'Bearer ' . $token];
        }
        $body = is_string($message) ? $message : json_encode($message);
        $request = new http_request(
            $options['method'] ?? 'POST',
            $headers,
            $body,
            $options['ip'] ?? self::IP,
            $options['https'] ?? true
        );
        $response = endpoint::handle($request);
        $this->setUser(null);
        return $response;
    }

    /**
     * Send a request in the handshake-based (legacy) form.
     *
     * @param string $token Plaintext token.
     * @param string $method JSON-RPC method.
     * @param array $params JSON-RPC params.
     * @return http_response
     */
    protected function legacy(string $token, string $method, array $params = []): http_response {
        return $this->post(
            $token,
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
            ['MCP-Protocol-Version' => '2025-06-18']
        );
    }

    /**
     * Send a request in the per-request-metadata (modern) form.
     *
     * @param string $token Plaintext token.
     * @param string $method JSON-RPC method.
     * @param array $params JSON-RPC params.
     * @param array $headers Header overrides; a null value removes a header.
     * @param string $version Protocol version to declare in the body.
     * @return http_response
     */
    protected function modern(
        string $token,
        string $method,
        array $params = [],
        array $headers = [],
        string $version = '2026-07-28'
    ): http_response {
        $params['_meta'] = [
            'io.modelcontextprotocol/protocolVersion' => $version,
            'io.modelcontextprotocol/clientInfo' => ['name' => 'PHPUnit Client', 'version' => '1.2'],
            'io.modelcontextprotocol/clientCapabilities' => new \stdClass(),
        ];
        $defaults = ['MCP-Protocol-Version' => $version, 'Mcp-Method' => $method];
        if ($method === 'tools/call') {
            $defaults['Mcp-Name'] = $params['name'] ?? '';
        }
        $headers = array_filter($headers + $defaults, fn($value) => $value !== null);
        return $this->post($token, ['jsonrpc' => '2.0', 'id' => 'a', 'method' => $method, 'params' => $params], $headers);
    }

    /**
     * Call a tool and return the decoded result member.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The tools/call result.
     */
    protected function call_tool(string $token, string $name, array $arguments = []): array {
        $response = $this->legacy($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        $this->assertSame(200, $response->status, $response->body());
        $this->assertArrayHasKey('result', $response->json, $response->body());
        return json_decode(json_encode($response->json['result']), true);
    }

    /**
     * The audit records, oldest first.
     *
     * @param array $conditions Field conditions.
     * @return \stdClass[]
     */
    protected function audit(array $conditions = []): array {
        global $DB;
        return array_values($DB->get_records('local_aiintegration_audit', $conditions, 'id'));
    }

    /**
     * Call a tool that changes Moodle and expect the change to be made at once.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The tool's own result.
     */
    protected function write(string $token, string $name, array $arguments = []): array {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertFalse($result['isError'], $name . ': ' . $result['content'][0]['text']);
        $this->assertSame('done', $result['structuredContent']['status'], json_encode($result['structuredContent']));
        return $result['structuredContent']['result'];
    }

    /**
     * Call a tool that needs confirmation: preview first, then confirm.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array [array preview, array the tool's own result]
     */
    protected function write_confirmed(string $token, string $name, array $arguments = []): array {
        $confirmation = $this->preview($token, $name, $arguments);
        $result = $this->write($token, $name, $arguments + ['confirmation_id' => $confirmation['confirmation_id']]);
        return [$confirmation['preview'], $result];
    }

    /**
     * Call a tool that needs confirmation and return the confirmation it asks for.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The confirmation member of the response.
     */
    protected function preview(string $token, string $name, array $arguments = []): array {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertFalse($result['isError'], $name . ': ' . $result['content'][0]['text']);
        $this->assertSame('confirmation_required', $result['structuredContent']['status']);
        $this->assertNotEmpty($result['structuredContent']['confirmation']['preview']['action']);
        return $result['structuredContent']['confirmation'];
    }

    /**
     * Call a tool and expect it to fail with an error code.
     *
     * @param string $code Expected error code.
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return string The error message.
     */
    protected function refused(string $code, string $token, string $name, array $arguments = []): string {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertTrue($result['isError'], $name . ' should have failed: ' . $result['content'][0]['text']);
        $error = json_decode($result['content'][0]['text'], true);
        $this->assertSame($code, $error['error'], $error['message']);
        return $error['message'];
    }
}
