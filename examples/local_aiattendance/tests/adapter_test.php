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

namespace local_aiattendance;

use local_aiintegration\mcp\endpoint;
use local_aiintegration\mcp\http_request;
use local_aiintegration\provider\manager as providers;
use local_aiintegration\token\manager as tokens;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiattendance\aiintegration\adapter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiattendance\aiintegration\attendance::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiattendance\aiintegration\list_sessions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiattendance\aiintegration\get_register::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiattendance\aiintegration\take_attendance::class)]
/**
 * End-to-end test of the Attendance adapter against the real Attendance plugin.
 *
 * @package    local_aiattendance
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiattendance\aiintegration\adapter
 * @covers     \local_aiattendance\aiintegration\attendance
 * @covers     \local_aiattendance\aiintegration\list_sessions
 * @covers     \local_aiattendance\aiintegration\get_register
 * @covers     \local_aiattendance\aiintegration\take_attendance
 */
final class adapter_test extends \advanced_testcase {
    /** @var string[] The adapter's tools. */
    private const TOOLS = ['mod_attendance_list_sessions', 'mod_attendance_get_register', 'mod_attendance_take_attendance'];

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The Attendance activity. */
    private \stdClass $activity;

    /** @var int[] Session ids: today's, and one for group B only. */
    private array $sessions = [];

    /** @var \stdClass[] Users by name. */
    private array $users = [];

    /** @var string[] Read and write tokens by user name. */
    private array $tokens = [];

    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/attendance/locallib.php');
        set_config('enabled', 1, 'local_aiintegration');
        providers::reset();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Biology', 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $groupa = $generator->create_group(['courseid' => $this->course->id, 'name' => 'A']);
        $groupb = $generator->create_group(['courseid' => $this->course->id, 'name' => 'B']);
        $roles = ['teacher' => 'editingteacher', 'assistant' => 'teacher', 'anna' => 'student', 'ben' => 'student'];
        foreach ($roles as $name => $role) {
            $this->users[$name] = $generator->create_and_enrol($this->course, $role, ['firstname' => ucfirst($name)]);
        }
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->users['assistant']->id]);
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->users['anna']->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->users['ben']->id]);
        // Let every role use the integration, to show that the adapter's own checks still hold.
        foreach (['student', 'teacher'] as $shortname) {
            assign_capability(
                'local/aiintegration:use',
                CAP_ALLOW,
                $DB->get_field('role', 'id', ['shortname' => $shortname]),
                \context_system::instance()
            );
        }
        foreach ($this->users as $name => $user) {
            $this->setUser($user);
            [, $this->tokens[$name]] = tokens::create($user, 'Test', 8, tokens::SCOPE_WRITE);
        }
        $this->setAdminUser();

        $this->activity = $generator->create_module('attendance', ['course' => $this->course->id, 'name' => 'Roll call',
            'grade' => 100]);
        $cm = get_coursemodule_from_instance('attendance', $this->activity->id);
        $structure = new \mod_attendance_structure(
            $DB->get_record('attendance', ['id' => $this->activity->id]),
            $cm,
            $this->course,
            \context_module::instance($cm->id)
        );
        foreach (['all' => 0, 'groupb' => $groupb->id] as $key => $groupid) {
            $this->sessions[$key] = $structure->add_session((object) ['sessdate' => time() + HOURSECS, 'duration' => 3000,
                'groupid' => $groupid, 'description' => 'Lab <b>one</b>', 'descriptionformat' => FORMAT_HTML,
                'descriptionitemid' => 0, 'timemodified' => time(), 'statusset' => 0, 'calendarevent' => 0, 'absenteereport' => 1]);
        }
    }

    /**
     * Call a tool through the MCP endpoint.
     *
     * @param string $user Name of the calling user.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array [bool is error, array structured content or decoded error]
     */
    private function call(string $user, string $name, array $arguments): array {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => (object) $arguments]]);
        $request = new http_request('POST', ['Authorization' => 'Bearer ' . $this->tokens[$user],
            'Content-Type' => 'application/json', 'MCP-Protocol-Version' => '2025-06-18'], $body, '192.0.2.1', true);
        $response = json_decode(endpoint::handle($request)->body(), true);
        $this->setAdminUser();
        if (isset($response['error'])) {
            return [true, $response['error']];
        }
        $result = $response['result'];
        return [$result['isError'], $result['isError'] ? json_decode($result['content'][0]['text'], true)
            : $result['structuredContent']];
    }

    /**
     * Take attendance: preview, then confirm.
     *
     * @param string $user Name of the calling user.
     * @param array $arguments Tool arguments.
     * @return array [array preview, array result]
     */
    private function take(string $user, array $arguments): array {
        [$error, $data] = $this->call($user, 'mod_attendance_take_attendance', $arguments);
        $this->assertFalse($error, json_encode($data));
        $this->assertSame('confirmation_required', $data['status']);
        [$error, $done] = $this->call(
            $user,
            'mod_attendance_take_attendance',
            $arguments + ['confirmation_id' => $data['confirmation']['confirmation_id']]
        );
        $this->assertFalse($error, json_encode($done));
        return [$data['confirmation']['preview'], $done['result']];
    }

    public function test_nothing_is_offered_until_approved(): void {
        $this->assertArrayHasKey('mod_attendance', providers::adapters());
        $this->assertTrue(providers::is_compatible('mod_attendance', providers::ROUTE_ADAPTER));
        [$ok, $messages] = providers::self_test('mod_attendance', providers::ROUTE_ADAPTER);
        $this->assertTrue($ok, implode("\n", $messages));
        [$error, $details] = $this->call('teacher', 'mod_attendance_list_sessions', ['cmid' => (int) $this->activity->cmid]);
        $this->assertTrue($error);
        $this->assertSame('Unknown tool: mod_attendance_list_sessions', $details['message']);
    }

    public function test_taking_attendance(): void {
        global $DB;

        providers::approve('mod_attendance', providers::ROUTE_ADAPTER, self::TOOLS);
        $cmid = (int) $this->activity->cmid;
        $session = $this->sessions['all'];
        [$anna, $ben] = [(int) $this->users['anna']->id, (int) $this->users['ben']->id];

        [$error, $data] = $this->call('teacher', 'mod_attendance_list_sessions', ['cmid' => $cmid]);
        $this->assertFalse($error, json_encode($data));
        $this->assertEqualsCanonicalizing(array_values($this->sessions), array_column($data['sessions'], 'id'));
        $this->assertSame('Lab one', $data['sessions'][0]['description']);
        $this->assertSame(50, $data['sessions'][0]['duration_minutes']);
        $this->assertFalse($data['sessions'][0]['taken']);

        [$error, $register] = $this->call('teacher', 'mod_attendance_get_register', ['session_id' => $session]);
        $this->assertFalse($error, json_encode($register));
        $this->assertEqualsCanonicalizing(['P', 'A', 'L', 'E'], array_column($register['statuses'], 'code'));
        $this->assertEqualsCanonicalizing([$anna, $ben], array_column($register['participants'], 'user_id'));
        $this->assertSame([null, null], array_column($register['participants'], 'status'));

        // Previewed first; nothing is recorded until confirmed.
        $arguments = ['session_id' => $session, 'records' => [
            ['user_id' => $anna, 'status' => 'P'],
            ['user_id' => $ben, 'status' => 'A', 'remark' => 'Sick <script>x</script>'],
        ]];
        [$error, $data] = $this->call('teacher', 'mod_attendance_take_attendance', $arguments);
        $this->assertSame('confirmation_required', $data['status']);
        $this->assertSame(['P' => 1, 'A' => 1], $data['confirmation']['preview']['per_status']);
        $this->assertSame(0, $DB->count_records('attendance_log'));

        [, $result] = $this->take('teacher', $arguments);
        $this->assertSame(2, $result['recorded']);
        $log = $DB->get_records('attendance_log', ['sessionid' => $session], '', 'studentid, statusid, remarks, takenby');
        $statuses = $DB->get_records_menu('attendance_statuses', ['attendanceid' => $this->activity->id], '', 'id, acronym');
        $this->assertSame('P', $statuses[$log[$anna]->statusid]);
        $this->assertSame('A', $statuses[$log[$ben]->statusid]);
        $this->assertStringNotContainsString('<script', $log[$ben]->remarks);
        // It is recorded as taken by the caller; the caller cannot name someone else.
        $this->assertEquals($this->users['teacher']->id, $log[$anna]->takenby);
        $this->assertEquals($this->users['teacher']->id, $DB->get_field('attendance_sessions', 'lasttakenby', ['id' => $session]));
        // The Attendance plugin updated the gradebook.
        $grades = grade_get_grades($this->course->id, 'mod', 'attendance', $this->activity->id, [$anna, $ben]);
        $this->assertEquals(100, $grades->items[0]->grades[$anna]->grade);
        $this->assertEquals(0, $grades->items[0]->grades[$ben]->grade);

        [, $register] = $this->call('teacher', 'mod_attendance_get_register', ['session_id' => $session]);
        $this->assertTrue($register['session']['taken']);
        $byuser = array_column($register['participants'], null, 'user_id');
        $this->assertSame('A', $byuser[$ben]['status']);

        // Changing one entry leaves the other alone.
        [$preview] = $this->take('teacher', ['session_id' => $session, 'records' => [['user_id' => $ben, 'status' => 'L']]]);
        $this->assertTrue($preview['replaces_existing_register']);
        $log = $DB->get_records('attendance_log', ['sessionid' => $session], '', 'studentid, statusid');
        $this->assertSame('L', $statuses[$log[$ben]->statusid]);
        $this->assertSame('P', $statuses[$log[$anna]->statusid]);
        [, $data] = $this->call('teacher', 'mod_attendance_list_sessions', ['cmid' => $cmid, 'only_not_taken' => true]);
        $this->assertSame([$this->sessions['groupb']], array_column($data['sessions'], 'id'));
    }

    public function test_refusals_change_nothing(): void {
        global $DB;

        providers::approve('mod_attendance', providers::ROUTE_ADAPTER, self::TOOLS);
        $cmid = (int) $this->activity->cmid;
        [$anna, $ben] = [(int) $this->users['anna']->id, (int) $this->users['ben']->id];
        $refused = function (string $code, string $user, string $tool, array $arguments): void {
            [$error, $details] = $this->call($user, $tool, $arguments);
            $this->assertTrue($error, json_encode($details));
            $this->assertSame($code, $details['error'] ?? $details['message'], json_encode($details));
        };

        // A student has none of the capabilities, so the tools are not even offered.
        $refused('Unknown tool: mod_attendance_list_sessions', 'anna', 'mod_attendance_list_sessions', ['cmid' => $cmid]);
        $refused(
            'Unknown tool: mod_attendance_take_attendance',
            'anna',
            'mod_attendance_take_attendance',
            ['session_id' => $this->sessions['all'], 'records' => [['user_id' => $anna, 'status' => 'P']]]
        );

        // The assistant teaches group A only: group B's session is hidden, exactly like one that does not exist.
        [, $data] = $this->call('assistant', 'mod_attendance_list_sessions', ['cmid' => $cmid]);
        $this->assertSame([$this->sessions['all']], array_column($data['sessions'], 'id'));
        foreach ([$this->sessions['groupb'], 99999999] as $sessionid) {
            $refused('session_not_accessible', 'assistant', 'mod_attendance_get_register', ['session_id' => $sessionid]);
            $refused(
                'session_not_accessible',
                'assistant',
                'mod_attendance_take_attendance',
                ['session_id' => $sessionid, 'records' => [['user_id' => $ben, 'status' => 'P']]]
            );
        }

        // People who are not on the register, unknown statuses and duplicates.
        $outsider = (int) $this->getDataGenerator()->create_user()->id;
        $session = $this->sessions['all'];
        foreach ([$outsider, (int) $this->users['teacher']->id, 99999999] as $userid) {
            $refused(
                'user_not_on_register',
                'teacher',
                'mod_attendance_take_attendance',
                ['session_id' => $session, 'records' => [['user_id' => $userid, 'status' => 'P']]]
            );
        }
        $refused(
            'user_not_on_register',
            'teacher',
            'mod_attendance_take_attendance',
            ['session_id' => $this->sessions['groupb'], 'records' => [['user_id' => $anna, 'status' => 'P']]]
        );
        $refused(
            'invalid_arguments',
            'teacher',
            'mod_attendance_take_attendance',
            ['session_id' => $session, 'records' => [['user_id' => $anna, 'status' => 'X']]]
        );
        $refused('invalid_arguments', 'teacher', 'mod_attendance_take_attendance', ['session_id' => $session,
            'records' => [['user_id' => $anna, 'status' => 'P'], ['user_id' => $anna, 'status' => 'A']]]);
        $this->assertSame(0, $DB->count_records('attendance_log'));

        // Changing a register that was already taken needs its own permission.
        $this->take('teacher', ['session_id' => $session, 'records' => [['user_id' => $anna, 'status' => 'P']]]);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/attendance:changeattendances', CAP_PROHIBIT, $role, \context_course::instance($this->course->id));
        $refused(
            'permission_denied',
            'assistant',
            'mod_attendance_take_attendance',
            ['session_id' => $session, 'records' => [['user_id' => $anna, 'status' => 'A']]]
        );
        $this->assertSame(1, $DB->count_records('attendance_log'));
    }
}
