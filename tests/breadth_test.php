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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\copy_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_competencies::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_learning_plans::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_log::class)]
/**
 * Tests for course copy, competencies, learning plans and the course log.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\copy_course
 * @covers     \local_aiintegration\tools\core\list_course_competencies
 * @covers     \local_aiintegration\tools\core\list_learning_plans
 * @covers     \local_aiintegration\tools\core\list_course_log
 */
final class breadth_test extends mcp_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Its id. */
    private int $id;

    /** @var \stdClass The editing teacher. */
    private \stdClass $teacheruser;

    /** @var string Read and write token of the editing teacher. */
    private string $teacher;

    /** @var \stdClass A user who is only a student in the course. */
    private \stdClass $learneruser;

    /** @var string That user's read and write token. */
    private string $learner;

    protected function setUp(): void {
        parent::setUp();
        set_config('enabledtoolsets', implode(',', registry\registry::OPTIONAL_TOOLSETS), 'local_aiintegration');
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101', 'shortname' => 'BIO101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$this->learneruser] = $this->create_teacher();
        $this->getDataGenerator()->enrol_user($this->learneruser->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser, manager::SCOPE_WRITE);
    }

    public function test_copy_course(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $generator->create_module('page', ['course' => $this->id, 'name' => 'Syllabus', 'section' => 1]);
        $generator->create_module('assign', ['course' => $this->id, 'name' => 'Essay', 'section' => 2]);
        $arguments = ['course_id' => $this->id, 'full_name' => 'Biology 102', 'short_name' => 'BIO102',
            'start_date' => '2030-09-01T00:00:00Z'];
        $courses = $DB->count_records('course');

        // An editing teacher cannot create courses, so cannot copy one.
        $response = $this->legacy($this->teacher, 'tools/call', ['name' => 'moodle_copy_course', 'arguments' => $arguments]);
        $this->assertSame('Unknown tool: moodle_copy_course', $response->json['error']['message']);
        $this->assertSame($courses, $DB->count_records('course'));

        // A manager of the category can.
        $manager = $generator->create_user();
        $category = \context_coursecat::instance($this->course->category);
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, $category->id);
        [, $token] = $this->create_token($manager, manager::SCOPE_WRITE);
        $this->refused('short_name_taken', $token, 'moodle_copy_course', ['short_name' => 'BIO101'] + $arguments);
        $this->refused('category_not_accessible', $token, 'moodle_copy_course', ['category_id' => 99999999] + $arguments);
        $other = $generator->create_category();
        $this->refused('category_not_accessible', $token, 'moodle_copy_course', ['category_id' => (int) $other->id] + $arguments);
        $this->refused('invalid_arguments', $token, 'moodle_copy_course', ['end_date' => '2030-01-01T00:00:00Z'] + $arguments);
        $this->assertSame($courses, $DB->count_records('course'));

        $result = $this->write($token, 'moodle_copy_course', $arguments);
        $this->assertSame('queued', $result['copy_status']);
        $newid = $result['new_course_id'];
        $this->assertNotEquals($this->id, $newid);
        $this->assertSame($courses + 1, $DB->count_records('course'));

        // Moodle's own background task makes the copy.
        $this->setAdminUser();
        ob_start();
        $this->runAdhocTasks('\core\task\asynchronous_copy_task');
        ob_end_clean();
        $copy = $DB->get_record('course', ['id' => $newid], '*', MUST_EXIST);
        $this->assertSame('Biology 102', $copy->fullname);
        $this->assertSame('BIO102', $copy->shortname);
        $this->assertEquals(0, $copy->visible);
        $this->assertEquals(strtotime('2030-09-01T00:00:00Z'), $copy->startdate);
        $names = [];
        foreach (get_fast_modinfo($newid)->get_cms() as $cm) {
            $names[] = $cm->name;
        }
        $this->assertEqualsCanonicalizing(['Syllabus', 'Essay'], array_diff($names, ['Announcements']));
        // No people came along.
        $this->assertCount(0, get_enrolled_users(\context_course::instance($newid)));
    }

    public function test_competencies_and_learning_plans(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $framework = $generator->create_framework();
        $first = $generator->create_competency(['competencyframeworkid' => $framework->get('id'), 'shortname' => 'Microscopy',
            'description' => '<p>Use a <b>microscope</b>.</p>']);
        $second = $generator->create_competency(['competencyframeworkid' => $framework->get('id'), 'shortname' => 'Lab safety']);
        foreach ([$first, $second] as $competency) {
            $generator->create_course_competency(['courseid' => $this->id, 'competencyid' => $competency->get('id')]);
        }
        $learner = (int) $this->learneruser->id;
        $generator->create_user_competency_course(['userid' => $learner, 'courseid' => $this->id,
            'competencyid' => $first->get('id'), 'proficiency' => 1, 'grade' => 1]);

        $data = $this->call_tool(
            $this->teacher,
            'moodle_list_course_competencies',
            ['course_id' => $this->id]
        )['structuredContent'];
        $this->assertSame(['Microscopy', 'Lab safety'], array_column($data['competencies'], 'short_name'));
        $this->assertSame('Use a microscope.', $data['competencies'][0]['description']);
        $this->assertSame([null, null], array_column($data['competencies'], 'proficient'));
        $data = $this->call_tool(
            $this->teacher,
            'moodle_list_course_competencies',
            ['course_id' => $this->id, 'user_id' => $learner]
        )['structuredContent'];
        $this->assertSame([true, null], array_column($data['competencies'], 'proficient'));

        // A student sees their own ratings but not a classmate's.
        $data = $this->call_tool(
            $this->learner,
            'moodle_list_course_competencies',
            ['course_id' => $this->id, 'user_id' => $learner]
        )['structuredContent'];
        $this->assertSame([true, null], array_column($data['competencies'], 'proficient'));
        $classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->refused(
            'user_not_accessible',
            $this->learner,
            'moodle_list_course_competencies',
            ['course_id' => $this->id, 'user_id' => (int) $classmate->id]
        );
        [$outsider] = $this->create_teacher();
        [, $outsidertoken] = $this->create_token($outsider);
        $this->refused('course_not_accessible', $outsidertoken, 'moodle_list_course_competencies', ['course_id' => $this->id]);

        // Learning plans.
        $plan = $generator->create_plan(['userid' => $learner, 'name' => 'Year one',
            'status' => \core_competency\plan::STATUS_ACTIVE,
            'duedate' => time() + WEEKSECS]);
        $generator->create_plan_competency(['planid' => $plan->get('id'), 'competencyid' => $first->get('id')]);
        $generator->create_user_competency(['userid' => $learner, 'competencyid' => $first->get('id'), 'proficiency' => 1,
            'grade' => 1]);
        $data = $this->call_tool($this->learner, 'moodle_list_learning_plans', [])['structuredContent'];
        $this->assertSame(['Year one'], array_column($data['plans'], 'name'));
        $this->assertSame('active', $data['plans'][0]['status']);
        $this->assertSame(
            [['id' => (int) $first->get('id'), 'short_name' => 'Microscopy', 'proficient' => true]],
            $data['plans'][0]['competencies']
        );
        // A teacher has no right to another user's plans by default; the answer is the same as for a missing user.
        foreach ([$learner, 99999999] as $userid) {
            $this->refused('user_not_accessible', $this->teacher, 'moodle_list_learning_plans', ['user_id' => $userid]);
        }
        $this->assertSame([], $this->call_tool($this->teacher, 'moodle_list_learning_plans', [])['structuredContent']['plans']);

        set_config('enabled', 0, 'core_competency');
        $this->refused('competencies_disabled', $this->teacher, 'moodle_list_course_competencies', ['course_id' => $this->id]);
        $this->refused('competencies_disabled', $this->learner, 'moodle_list_learning_plans', []);
    }

    public function test_course_log(): void {
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->id, 'name' => 'Syllabus']);
        $context = \context_module::instance($page->cmid);
        $classmate = $generator->create_and_enrol($this->course, 'student');
        foreach ([$this->learneruser, $classmate] as $user) {
            $this->setUser($user);
            \mod_page\event\course_module_viewed::create(['context' => $context, 'objectid' => $page->id])->trigger();
        }
        $this->setUser($this->learneruser);
        \core\event\course_viewed::create(['context' => \context_course::instance($this->id)])->trigger();
        $this->setUser(null);
        $learner = (int) $this->learneruser->id;

        $data = $this->call_tool($this->teacher, 'moodle_list_course_log', ['course_id' => $this->id, 'user_id' => $learner]);
        $events = $data['structuredContent']['events'];
        $this->assertSame(['Course viewed', 'Course module viewed'], array_column($events, 'event'));
        $this->assertSame([null, (int) $page->cmid], array_column($events, 'cmid'));
        $this->assertSame('read', $events[0]['action']);
        $this->assertSame(fullname($this->learneruser), $events[0]['user_name']);
        $this->assertSame(2, $data['structuredContent']['total']);
        $this->assertStringNotContainsString('192.0.2', json_encode($data['structuredContent']));

        $data = $this->call_tool($this->teacher, 'moodle_list_course_log', ['course_id' => $this->id, 'cmid' => (int) $page->cmid]);
        $viewed = array_filter($data['structuredContent']['events'], fn($event) => $event['event'] === 'Course module viewed');
        $this->assertEqualsCanonicalizing([$learner, (int) $classmate->id], array_column($viewed, 'user_id'));
        $data = $this->call_tool(
            $this->teacher,
            'moodle_list_course_log',
            ['course_id' => $this->id, 'user_id' => $learner, 'to' => '2020-01-01T00:00:00Z', 'from' => '2019-01-01T00:00:00Z']
        );
        $this->assertSame([], $data['structuredContent']['events']);
        $data = $this->call_tool(
            $this->teacher,
            'moodle_list_course_log',
            ['course_id' => $this->id, 'user_id' => $learner, 'limit' => 1]
        );
        $this->assertCount(1, $data['structuredContent']['events']);
        $this->assertSame(1, $data['structuredContent']['next_offset']);

        // Students cannot read the log; people outside the course learn nothing; strangers cannot be looked up.
        $this->refused('permission_denied', $this->learner, 'moodle_list_course_log', ['course_id' => $this->id]);
        $outsider = $generator->create_user();
        $this->refused(
            'user_not_accessible',
            $this->teacher,
            'moodle_list_course_log',
            ['course_id' => $this->id, 'user_id' => (int) $outsider->id]
        );
        $foreign = $generator->create_module('page', ['course' => $generator->create_course()->id]);
        $this->refused(
            'activity_not_accessible',
            $this->teacher,
            'moodle_list_course_log',
            ['course_id' => $this->id, 'cmid' => (int) $foreign->cmid]
        );

        // In separate groups, a non-editing teacher sees only the members of their own groups.
        global $DB;
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->id]);
        rebuild_course_cache($this->id, true);
        $group = $generator->create_group(['courseid' => $this->id]);
        $assistant = $generator->create_and_enrol($this->course, 'teacher');
        assign_capability(
            'local/aiintegration:use',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'teacher']),
            \context_system::instance()
        );
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $assistant->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $classmate->id]);
        [, $token] = $this->create_token($assistant);
        $data = $this->call_tool($token, 'moodle_list_course_log', ['course_id' => $this->id]);
        $this->assertSame([(int) $classmate->id], array_values(array_unique(array_column(
            $data['structuredContent']['events'],
            'user_id'
        ))));
        $this->refused('user_not_accessible', $token, 'moodle_list_course_log', ['course_id' => $this->id, 'user_id' => $learner]);
    }
}
