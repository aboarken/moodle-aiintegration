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

namespace local_aiexample;

use local_aiintegration\mcp\endpoint;
use local_aiintegration\mcp\http_request;
use local_aiintegration\provider\manager as providers;
use local_aiintegration\token\manager as tokens;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiexample\aiintegration\adapter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiexample\aiintegration\list_notes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiexample\aiintegration\add_note::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiexample\aiintegration\delete_note::class)]
/**
 * End-to-end test of the example adapter: discovery, approval and use through the MCP endpoint.
 *
 * An adapter author can copy this test as a starting point.
 *
 * @package    local_aiexample
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiexample\aiintegration\adapter
 * @covers     \local_aiexample\aiintegration\list_notes
 * @covers     \local_aiexample\aiintegration\add_note
 * @covers     \local_aiexample\aiintegration\delete_note
 */
final class adapter_test extends \advanced_testcase {
    /** @var \stdClass A course. */
    private \stdClass $course;

    /** @var string Read and write token of the course's teacher. */
    private string $teacher;

    /** @var string Read and write token of a student of the course. */
    private string $student;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_aiintegration');
        providers::reset();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Biology']);
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $student = $generator->create_and_enrol($this->course, 'student');
        // Let students use the integration, to show that the adapter's own checks still hold them back.
        $role = $DB->get_record('role', ['shortname' => 'student']);
        assign_capability('local/aiintegration:use', CAP_ALLOW, $role->id, \context_system::instance());
        foreach (['teacher' => $teacher, 'student' => $student] as $property => $user) {
            $this->setUser($user);
            [, $this->$property] = tokens::create($user, 'Test', 8, tokens::SCOPE_WRITE);
        }
        $this->setAdminUser();
    }

    /**
     * Send a JSON-RPC request to the MCP endpoint.
     *
     * @param string $token Access token.
     * @param string $method JSON-RPC method.
     * @param array $params JSON-RPC params.
     * @return array The decoded response body.
     */
    private function request(string $token, string $method, array $params = []): array {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
        $request = new http_request('POST', ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json',
            'MCP-Protocol-Version' => '2025-06-18'], $body, '192.0.2.1', true);
        $response = json_decode(endpoint::handle($request)->body(), true);
        $this->setAdminUser();
        return $response;
    }

    /**
     * Call a tool.
     *
     * @param string $token Access token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array [bool is error, array structured content or decoded error]
     */
    private function call(string $token, string $name, array $arguments): array {
        $response = $this->request($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        if (isset($response['error'])) {
            return [true, $response['error']];
        }
        $result = $response['result'];
        return [$result['isError'], $result['isError'] ? json_decode($result['content'][0]['text'], true)
            : $result['structuredContent']];
    }

    public function test_adapter_is_discovered_but_offers_nothing_until_approved(): void {
        $this->assertArrayHasKey('local_aiexample', providers::adapters());
        $this->assertTrue(providers::is_compatible('local_aiexample', providers::ROUTE_ADAPTER));
        [$ok, $messages] = providers::self_test('local_aiexample', providers::ROUTE_ADAPTER);
        $this->assertTrue($ok, implode("\n", $messages));

        $names = array_column($this->request($this->teacher, 'tools/list')['result']['tools'], 'name');
        $this->assertEmpty(preg_grep('/^local_aiexample_/', $names));
        [$error, $details] = $this->call($this->teacher, 'local_aiexample_list_notes', ['course_id' => (int) $this->course->id]);
        $this->assertTrue($error);
        $this->assertSame('Unknown tool: local_aiexample_list_notes', $details['message']);
    }

    public function test_notes_through_the_endpoint(): void {
        global $DB;

        providers::approve(
            'local_aiexample',
            providers::ROUTE_ADAPTER,
            ['local_aiexample_list_notes', 'local_aiexample_add_note', 'local_aiexample_delete_note']
        );
        $id = (int) $this->course->id;
        $names = array_column($this->request($this->teacher, 'tools/list')['result']['tools'], 'name');
        $this->assertCount(3, preg_grep('/^local_aiexample_/', $names));
        // The student may view notes but not manage them, so is only offered the read tool.
        $names = array_column($this->request($this->student, 'tools/list')['result']['tools'], 'name');
        $this->assertSame(['local_aiexample_list_notes'], array_values(preg_grep('/^local_aiexample_/', $names)));

        // Adding a note.
        [$error, $data] = $this->call($this->teacher, 'local_aiexample_add_note', ['course_id' => $id,
            'text' => 'Bring <b>goggles</b>']);
        $this->assertFalse($error, json_encode($data));
        $this->assertSame('done', $data['status']);
        $noteid = $data['result']['note_id'];
        $this->assertSame('Bring goggles', $DB->get_field('local_aiexample_note', 'content', ['id' => $noteid]));

        // Reading, as teacher and as student.
        foreach ([$this->teacher, $this->student] as $token) {
            [$error, $data] = $this->call($token, 'local_aiexample_list_notes', ['course_id' => $id]);
            $this->assertFalse($error);
            $this->assertSame(['Bring goggles'], array_column($data['notes'], 'text'));
        }

        // The student cannot add or delete, and a stranger cannot even read.
        [$error, $data] = $this->call($this->student, 'local_aiexample_add_note', ['course_id' => $id, 'text' => 'Spam']);
        $this->assertTrue($error);
        [$error, $data] = $this->call($this->student, 'local_aiexample_delete_note', ['note_id' => $noteid]);
        $this->assertTrue($error);
        $other = $this->getDataGenerator()->create_course();
        [$error, $data] = $this->call($this->teacher, 'local_aiexample_list_notes', ['course_id' => (int) $other->id]);
        $this->assertTrue($error);
        $this->assertSame('course_not_accessible', $data['error']);
        $this->assertSame(1, $DB->count_records('local_aiexample_note'));

        // Deleting is sensitive: preview first, then confirm.
        [$error, $data] = $this->call($this->teacher, 'local_aiexample_delete_note', ['note_id' => $noteid]);
        $this->assertFalse($error);
        $this->assertSame('confirmation_required', $data['status']);
        $this->assertStringContainsString('Bring goggles', $data['confirmation']['preview']['action']);
        $this->assertTrue($DB->record_exists('local_aiexample_note', ['id' => $noteid]));
        [$error, $data] = $this->call(
            $this->teacher,
            'local_aiexample_delete_note',
            ['note_id' => $noteid, 'confirmation_id' => $data['confirmation']['confirmation_id']]
        );
        $this->assertFalse($error);
        $this->assertSame('done', $data['status']);
        $this->assertFalse($DB->record_exists('local_aiexample_note', ['id' => $noteid]));

        // A note that does not exist and one in an inaccessible course are reported the same way.
        $foreign = $DB->insert_record('local_aiexample_note', (object) ['courseid' => $other->id, 'userid' => 2, 'content' => 'x',
            'timecreated' => time()]);
        $messages = [];
        foreach ([$foreign, 99999999] as $missing) {
            [$error, $data] = $this->call($this->teacher, 'local_aiexample_delete_note', ['note_id' => (int) $missing]);
            $this->assertTrue($error);
            $messages[] = str_replace((string) $missing, 'N', $data['message']);
        }
        $this->assertCount(1, array_unique($messages));
    }
}
