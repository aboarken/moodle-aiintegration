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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\run_bulk::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_courses_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\backup_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_job_status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\job\manager::class)]
/**
 * Tests for bulk changes, the multi-course report and background jobs.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\run_bulk
 * @covers     \local_aiintegration\tools\core\get_courses_report
 * @covers     \local_aiintegration\tools\core\backup_course
 * @covers     \local_aiintegration\tools\core\get_job_status
 * @covers     \local_aiintegration\job\manager
 */
final class bulk_jobs_test extends mcp_testcase {
    /** @var \stdClass The teacher. */
    private \stdClass $user;

    /** @var \stdClass[] Two courses the teacher teaches and one they do not. */
    private array $courses = [];

    /** @var string Read and write token of the teacher. */
    private string $token;

    protected function setUp(): void {
        parent::setUp();
        set_config('enabledtoolsets', implode(',', registry\registry::OPTIONAL_TOOLSETS), 'local_aiintegration');
        $generator = $this->getDataGenerator();
        [$this->user, $this->courses['a']] = $this->create_teacher(['fullname' => 'Course A']);
        $this->courses['b'] = $generator->create_course(['fullname' => 'Course B']);
        $generator->enrol_user($this->user->id, $this->courses['b']->id, 'editingteacher');
        $this->courses['c'] = $generator->create_course(['fullname' => 'Course C']);
        [, $this->token] = $this->create_token($this->user, manager::SCOPE_WRITE);
    }

    public function test_bulk_runs_each_item_with_its_own_checks(): void {
        global $DB;

        $items = [];
        foreach (['a', 'b', 'c'] as $key) {
            $items[] = ['course_id' => (int) $this->courses[$key]->id, 'name' => 'Welcome', 'content' => 'Hello ' . $key];
        }
        $items[] = ['course_id' => (int) $this->courses['a']->id, 'name' => 'Broken'];
        $arguments = ['tool' => 'moodle_create_page', 'items' => $items];

        // A bulk change is always previewed, item by item.
        $confirmation = $this->preview($this->token, 'moodle_run_bulk', $arguments);
        $this->assertSame(0, $DB->count_records('page'));
        $this->assertStringContainsString('2 can go ahead, 2 cannot', $confirmation['preview']['action']);
        $lines = $confirmation['preview']['items'];
        $this->assertStringContainsString('Course A', $lines[0]['will']);
        $this->assertStringContainsString('Course B', $lines[1]['will']);
        $this->assertStringContainsString('do not have access', $lines[2]['will_fail']);
        $this->assertStringContainsString('content', $lines[3]['will_fail']);

        // Confirming carries out what is allowed and reports the rest.
        $result = $this->write(
            $this->token,
            'moodle_run_bulk',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(
            ['total' => 4, 'succeeded' => 2, 'failed' => 2, 'skipped' => 0],
            array_intersect_key($result, ['total' => 1, 'succeeded' => 1, 'failed' => 1, 'skipped' => 1])
        );
        $this->assertSame(['done', 'done', 'failed', 'failed'], array_column($result['results'], 'status'));
        $this->assertSame('course_not_accessible', $result['results'][2]['error']);
        $this->assertSame('invalid_arguments', $result['results'][3]['error']);
        $this->assertSame('page', $result['results'][0]['result']['activity']['type']);
        $this->assertSame(2, $DB->count_records('page'));
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $this->courses['c']->id]));

        // Every item has its own audit record.
        $rows = $this->audit(['toolname' => 'moodle_create_page']);
        $this->assertSame(['success', 'success', 'denied', 'error'], array_column($rows, 'status'));
        $this->assertEquals($this->courses['b']->id, $rows[1]->courseid);
    }

    public function test_bulk_limits_and_refusals(): void {
        global $DB;

        $item = ['course_id' => (int) $this->courses['a']->id, 'name' => 'P', 'content' => 'x'];
        set_config('bulkbatchsize', 3, 'local_aiintegration');
        $this->refused(
            'batch_too_large',
            $this->token,
            'moodle_run_bulk',
            ['tool' => 'moodle_create_page', 'items' => array_fill(0, 4, $item)]
        );
        // Only tools that change Moodle, that exist, and not the bulk tool itself.
        foreach (['moodle_list_my_courses', 'moodle_run_bulk', 'moodle_nonexistent', 'moodle_delete_course'] as $tool) {
            $this->refused('invalid_arguments', $this->token, 'moodle_run_bulk', ['tool' => $tool, 'items' => [$item]]);
        }
        // When nothing at all is possible there is nothing to confirm.
        $this->refused('nothing_possible', $this->token, 'moodle_run_bulk', ['tool' => 'moodle_create_page',
            'items' => [['course_id' => (int) $this->courses['c']->id, 'name' => 'P', 'content' => 'x']]]);
        $this->refused('invalid_arguments', $this->token, 'moodle_run_bulk', ['tool' => 'moodle_create_page', 'items' => []]);
        $this->refused('invalid_arguments', $this->token, 'moodle_run_bulk', ['tool' => 'moodle_create_page', 'items' => [[1, 2]]]);

        // Read-only tokens do not have the tool.
        [, $readonly] = $this->create_token($this->user);
        $response = $this->legacy(
            $readonly,
            'tools/call',
            ['name' => 'moodle_run_bulk', 'arguments' => ['tool' => 'moodle_create_page', 'items' => [$item]]]
        );
        $this->assertSame('Unknown tool: moodle_run_bulk', $response->json['error']['message']);

        // Stopping at the first failure skips the rest.
        $items = [$item, ['course_id' => (int) $this->courses['c']->id, 'name' => 'P', 'content' => 'x'], $item];
        [, $result] = $this->write_confirmed(
            $this->token,
            'moodle_run_bulk',
            ['tool' => 'moodle_create_page', 'items' => $items, 'stop_on_error' => true]
        );
        $this->assertSame(['done', 'failed', 'skipped'], array_column($result['results'], 'status'));
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $DB->count_records('page'));

        // Permissions lost between the preview and the confirmation are honoured.
        $arguments = ['tool' => 'moodle_create_page', 'items' => [$item]];
        $confirmation = $this->preview($this->token, 'moodle_run_bulk', $arguments);
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($role->id, \context_course::instance($this->courses['a']->id), 'mod/page:addinstance', CAP_PROHIBIT);
        $this->refused(
            'nothing_possible',
            $this->token,
            'moodle_run_bulk',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(1, $DB->count_records('page'));
    }

    public function test_bulk_announcement(): void {
        global $DB;

        $items = [];
        foreach (['a', 'b'] as $key) {
            $items[] = ['course_id' => (int) $this->courses[$key]->id, 'subject' => 'Holiday',
                'message' => 'No classes on Monday.'];
        }
        [$preview, $result] = $this->write_confirmed(
            $this->token,
            'moodle_run_bulk',
            ['tool' => 'moodle_post_forum_discussion', 'items' => $items]
        );
        $this->assertStringContainsString('announcement', $preview['items'][0]['will']);
        $this->assertSame(2, $result['succeeded']);
        $this->assertSame(2, $DB->count_records('forum_discussions', ['name' => 'Holiday']));
    }

    public function test_courses_report(): void {
        $generator = $this->getDataGenerator();
        $a = $this->courses['a'];
        $student = $generator->create_and_enrol($a, 'student');
        $generator->create_module('page', ['course' => $a->id]);
        $generator->create_module('page', ['course' => $a->id, 'visible' => 0]);
        $assign = $generator->create_module('assign', ['course' => $a->id, 'assignsubmission_onlinetext_enabled' => 1]);
        $this->setUser($student);
        $generator->get_plugin_generator('mod_assign')->create_submission(['userid' => $student->id, 'cmid' => $assign->cmid,
            'onlinetext' => 'My work']);
        $this->setUser(null);
        $GLOBALS['DB']->set_field('assign_submission', 'status', 'submitted', ['assignment' => $assign->id,
            'userid' => $student->id]);

        $ids = [(int) $a->id, (int) $this->courses['b']->id, (int) $this->courses['c']->id, 99999999];
        $data = $this->call_tool($this->token, 'moodle_get_courses_report', ['course_ids' => $ids])['structuredContent'];
        $this->assertSame([(int) $this->courses['c']->id, 99999999], $data['not_accessible']);
        $report = array_column($data['courses'], null, 'full_name');
        $this->assertSame(2, $report['Course A']['participants']);
        $this->assertSame(3, $report['Course A']['activities']);
        $this->assertSame(1, $report['Course A']['hidden_activities']);
        $this->assertSame(1, $report['Course A']['submissions_to_grade']);
        $this->assertSame(0, $report['Course B']['activities']);
        $this->assertNull($report['Course B']['submissions_to_grade']);

        // A student gets figures only for what they may see.
        $role = $GLOBALS['DB']->get_record('role', ['shortname' => 'student']);
        assign_capability('local/aiintegration:use', CAP_ALLOW, $role->id, \context_system::instance());
        [, $studenttoken] = $this->create_token($student);
        $data = $this->call_tool($studenttoken, 'moodle_get_courses_report', ['course_ids' => [(int) $a->id]])['structuredContent'];
        $this->assertSame(2, $data['courses'][0]['activities']);
        $this->assertSame(0, $data['courses'][0]['hidden_activities']);
        $this->assertNull($data['courses'][0]['submissions_to_grade']);
    }

    public function test_course_backup_runs_in_the_background(): void {
        global $DB;

        $id = (int) $this->courses['a']->id;
        $this->getDataGenerator()->create_module('page', ['course' => $id]);
        // The editing teacher role may back up courses.
        $result = $this->write($this->token, 'moodle_backup_course', ['course_id' => $id]);
        $this->assertSame('queued', $result['job_status']);
        $jobid = $result['job_id'];
        $status = $this->call_tool($this->token, 'moodle_get_job_status', ['job_id' => $jobid])['structuredContent'];
        $this->assertSame('queued', $status['status']);
        $this->assertNull($status['result']);
        // Without user data, Moodle keeps the backup in the private backup area of the person who made it.
        $files = fn() => get_file_storage()->get_area_files(
            \context_user::instance($this->user->id)->id,
            'user',
            'backup',
            false,
            'id',
            false
        );
        $this->assertCount(0, $files());

        // The scheduler picks the job up and runs it as the user.
        $this->runAdhocTasks('\local_aiintegration\task\run_job');
        $status = $this->call_tool($this->token, 'moodle_get_job_status', ['job_id' => $jobid])['structuredContent'];
        $this->assertSame('done', $status['status'], json_encode($status));
        $this->assertStringEndsWith('.mbz', $status['result']['file_name']);
        $this->assertGreaterThan(1000, $status['result']['file_size']);
        $this->assertStringContainsString('/backup/restorefile.php', $status['result']['location']);
        $this->assertSame('private', $status['result']['area']);
        $this->assertCount(1, $files());
        $this->assertCount(1, $this->audit(['eventtype' => 'job_finished', 'status' => 'success']));

        // Nobody else can see the job, and a user who cannot back up the course cannot start one.
        [$other] = $this->create_teacher();
        [, $othertoken] = $this->create_token($other, manager::SCOPE_WRITE);
        $this->refused('job_not_found', $othertoken, 'moodle_get_job_status', ['job_id' => $jobid]);
        $this->refused('course_not_accessible', $othertoken, 'moodle_backup_course', ['course_id' => $id]);
        $this->assertSame(1, $DB->count_records('local_aiintegration_job'));

        // Permission lost before the job runs: the job fails and makes nothing.
        $result = $this->write($this->token, 'moodle_backup_course', ['course_id' => (int) $this->courses['b']->id]);
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($role->id, \context_system::instance(), 'moodle/backup:backupcourse', CAP_PROHIBIT);
        $this->runAdhocTasks('\local_aiintegration\task\run_job');
        $job = $DB->get_record('local_aiintegration_job', ['id' => $result['job_id']]);
        $this->assertSame('failed', $job->status);
        $this->assertSame('permission_denied', json_decode($job->result)->error);
    }

    public function test_optional_toolsets_are_off_until_enabled(): void {
        set_config('enabledtoolsets', config::DEFAULTS['enabledtoolsets'], 'local_aiintegration');
        $names = array_column($this->legacy($this->token, 'tools/list')->json['result']['tools'], 'name');
        $this->assertContains('moodle_run_bulk', $names);
        $this->assertNotContains('moodle_backup_course', $names);
        $this->assertNotContains('moodle_get_job_status', $names);
    }
}
