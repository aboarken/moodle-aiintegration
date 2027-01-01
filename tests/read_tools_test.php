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

use local_aiintegration\execution\schema_validator;
use local_aiintegration\registry\registry;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\permission\engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\search_courses::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_categories::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_participants::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_groups::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_grade_items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_user_grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_item_grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_calendar_events::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_activity_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_completion::class)]
/**
 * Tests for the Phase 2 read tools, run through the endpoint as users with different roles.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\permission\engine
 * @covers     \local_aiintegration\tools\core\search_courses
 * @covers     \local_aiintegration\tools\core\get_course
 * @covers     \local_aiintegration\tools\core\list_categories
 * @covers     \local_aiintegration\tools\core\get_activity
 * @covers     \local_aiintegration\tools\core\list_course_participants
 * @covers     \local_aiintegration\tools\core\list_course_groups
 * @covers     \local_aiintegration\tools\core\list_grade_items
 * @covers     \local_aiintegration\tools\core\get_user_grades
 * @covers     \local_aiintegration\tools\core\list_item_grades
 * @covers     \local_aiintegration\tools\core\list_calendar_events
 * @covers     \local_aiintegration\tools\core\get_activity_completion
 * @covers     \local_aiintegration\tools\core\list_course_completion
 */
final class read_tools_test extends mcp_testcase {
    /** @var \stdClass The course under test. */
    private \stdClass $course;

    /** @var string Token of the editing teacher of the course. */
    private string $teacher;

    /** @var \stdClass The editing teacher. */
    private \stdClass $teacheruser;

    /** @var string Token of a user who is only a student in the course (and teaches another one). */
    private string $learner;

    /** @var \stdClass That user. */
    private \stdClass $learneruser;

    /** @var \stdClass[] Plain students: anna (group A), ben (group B), cara (no group). */
    private array $students = [];

    /** @var \stdClass[] Groups A and B. */
    private array $groups = [];

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $CFG->enablecompletion = 1;

        $generator = $this->getDataGenerator();
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101', 'shortname' => 'BIO101',
            'enablecompletion' => 1, 'idnumber' => 'B-101', 'summary' => '<p>Cells &amp; <em>genes</em></p>']);
        [, $this->teacher] = $this->create_token($this->teacheruser);
        [$this->learneruser] = $this->create_teacher(['fullname' => 'Other course']);
        $generator->enrol_user($this->learneruser->id, $this->course->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser);

        foreach (['anna' => 'Adams', 'ben' => 'Brown', 'cara' => 'Clark'] as $name => $lastname) {
            $this->students[$name] = $generator->create_and_enrol(
                $this->course,
                'student',
                ['firstname' => ucfirst($name), 'lastname' => $lastname, 'email' => $name . '@example.com']
            );
        }
        foreach (['A', 'B'] as $letter) {
            $this->groups[$letter] = $generator->create_group(['courseid' => $this->course->id, 'name' => "Group $letter"]);
        }
        $generator->create_group_member(['groupid' => $this->groups['A']->id, 'userid' => $this->students['anna']->id]);
        $generator->create_group_member(['groupid' => $this->groups['B']->id, 'userid' => $this->students['ben']->id]);
    }

    /**
     * Call a tool, expect success and check the result against the tool's output schema.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The structured content.
     */
    private function ok(string $token, string $name, array $arguments = []): array {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertFalse($result['isError'], $name . ': ' . $result['content'][0]['text']);
        schema_validator::validate($result['structuredContent'], registry::all()[$name]->output_schema(), 'result');
        return $result['structuredContent'];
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
    private function fails(string $code, string $token, string $name, array $arguments = []): string {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertTrue($result['isError'], $name . ' should have failed: ' . $result['content'][0]['text']);
        $error = json_decode($result['content'][0]['text'], true);
        $this->assertSame($code, $error['error'], $error['message']);
        return $error['message'];
    }

    /**
     * Create a non-editing teacher who may use the integration, in a course that uses separate groups.
     *
     * @param string[] $groupletters Groups to put the teacher in.
     * @return string Plaintext token.
     */
    private function tutor_in_separate_groups(array $groupletters): string {
        global $DB;

        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        $DB->set_field('course', 'groupmodeforce', 1, ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id, true);
        $role = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        assign_capability('local/aiintegration:use', CAP_ALLOW, $role->id, \context_system::instance());
        $generator = $this->getDataGenerator();
        $tutor = $generator->create_and_enrol($this->course, 'teacher', ['firstname' => 'Tom', 'lastname' => 'Tutor']);
        foreach ($groupletters as $letter) {
            $generator->create_group_member(['groupid' => $this->groups[$letter]->id, 'userid' => $tutor->id]);
        }
        [, $token] = $this->create_token($tutor);
        return $token;
    }

    public function test_search_courses(): void {
        $generator = $this->getDataGenerator();
        $open = $generator->create_course(['fullname' => 'Biology advanced']);
        $generator->create_course(['fullname' => 'Biology hidden', 'visible' => 0]);
        $generator->create_course(['fullname' => 'Chemistry']);

        $data = $this->ok($this->teacher, 'moodle_search_courses', ['query' => 'biology']);
        $this->assertSame(['Biology 101', 'Biology advanced'], array_column($data['courses'], 'full_name'));
        $this->assertSame(2, $data['total']);
        $this->assertSame((int) $open->id, $data['courses'][1]['id']);

        $page = $this->ok($this->teacher, 'moodle_search_courses', ['query' => 'biology', 'limit' => 1, 'offset' => 1]);
        $this->assertSame(['Biology advanced'], array_column($page['courses'], 'full_name'));
        $this->assertNull($page['next_offset']);
        $this->assertSame([], $this->ok($this->teacher, 'moodle_search_courses', ['query' => 'zzzz'])['courses']);

        // A manager may see hidden courses.
        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id);
        [, $token] = $this->create_token($manager);
        $names = array_column($this->ok($token, 'moodle_search_courses', ['query' => 'biology'])['courses'], 'full_name');
        $this->assertContains('Biology hidden', $names);

        $this->fails('invalid_arguments', $this->teacher, 'moodle_search_courses', ['query' => 'b']);
    }

    public function test_get_course(): void {
        $id = (int) $this->course->id;
        $course = $this->ok($this->teacher, 'moodle_get_course', ['course_id' => $id])['course'];
        $this->assertSame('Biology 101', $course['full_name']);
        $this->assertSame('Cells & genes', $course['summary']);
        $this->assertSame('topics', $course['format']);
        $this->assertSame('B-101', $course['settings']['id_number']);
        $this->assertSame('none', $course['settings']['group_mode']);
        $this->assertTrue($course['settings']['completion_tracking']);

        // Someone who cannot edit the course does not get its settings.
        $course = $this->ok($this->learner, 'moodle_get_course', ['course_id' => $id])['course'];
        $this->assertNull($course['settings']);
        $this->assertStringNotContainsString('B-101', json_encode($course));

        $other = $this->getDataGenerator()->create_course();
        $this->fails('course_not_accessible', $this->teacher, 'moodle_get_course', ['course_id' => (int) $other->id]);
    }

    public function test_list_categories(): void {
        $generator = $this->getDataGenerator();
        $science = $generator->create_category(['name' => 'Science']);
        $physics = $generator->create_category(['name' => 'Physics & more', 'parent' => $science->id]);
        $generator->create_category(['name' => 'Secret plans', 'visible' => 0]);
        $generator->create_course(['category' => $physics->id]);

        $data = $this->ok($this->teacher, 'moodle_list_categories');
        $byname = array_column($data['categories'], null, 'name');
        $this->assertArrayNotHasKey('Secret plans', $byname);
        $this->assertSame(0, $byname['Science']['parent_id']);
        $this->assertSame((int) $science->id, $byname['Physics & more']['parent_id']);
        $this->assertSame(2, $byname['Physics & more']['depth']);
        $this->assertSame('Science / Physics & more', $byname['Physics & more']['path']);
        $this->assertSame(1, $byname['Physics & more']['course_count']);
        $this->assertSame(count($data['categories']), $data['total']);

        $below = $this->ok($this->teacher, 'moodle_list_categories', ['parent_id' => (int) $science->id]);
        $this->assertSame(['Physics & more'], array_column($below['categories'], 'name'));
        $this->fails('category_not_accessible', $this->teacher, 'moodle_list_categories', ['parent_id' => 999999]);
    }

    public function test_get_activity(): void {
        $generator = $this->getDataGenerator();
        $due = 1830297600;
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'name' => 'Lab <b>report</b>',
            'intro' => '<p>Write it up.</p>', 'duedate' => $due, 'section' => 2, 'completion' => COMPLETION_TRACKING_MANUAL,
            'availability' => json_encode(\core_availability\tree::get_root_json(
                [\availability_date\condition::get_json('>=', 1000)]
            ))]);
        $hidden = $generator->create_module('quiz', ['course' => $this->course->id, 'name' => 'Draft quiz', 'visible' => 0]);

        $activity = $this->ok($this->teacher, 'moodle_get_activity', ['cmid' => (int) $assign->cmid])['activity'];
        $this->assertSame('assign', $activity['type']);
        $this->assertSame('Lab report', $activity['name']);
        $this->assertSame('Write it up.', $activity['description']);
        $this->assertSame((int) $this->course->id, $activity['course_id']);
        $this->assertSame(2, $activity['section_number']);
        $this->assertContains('2028-01-01T00:00:00Z', array_column($activity['dates'], 'date'));
        $this->assertSame('manual', $activity['completion_tracking']);
        $this->assertTrue($activity['access_restricted']);
        $this->assertNotEmpty($activity['access_restrictions']);

        // A student sees the activity but not the wording of the restrictions.
        $activity = $this->ok($this->learner, 'moodle_get_activity', ['cmid' => (int) $assign->cmid])['activity'];
        $this->assertTrue($activity['access_restricted']);
        $this->assertNull($activity['access_restrictions']);

        // Hidden, missing and foreign activities look the same to someone without access.
        $activity = $this->ok($this->teacher, 'moodle_get_activity', ['cmid' => (int) $hidden->cmid])['activity'];
        $this->assertFalse($activity['visible']);
        $foreign = $generator->create_module('page', ['course' => $generator->create_course()->id]);
        $messages = [];
        foreach ([$hidden->cmid, $foreign->cmid, 99999999] as $cmid) {
            $message = $this->fails('activity_not_accessible', $this->learner, 'moodle_get_activity', ['cmid' => (int) $cmid]);
            $this->assertStringNotContainsString('Draft', $message);
            $messages[] = str_replace((string) $cmid, 'N', $message);
        }
        $this->assertCount(1, array_unique($messages));
    }

    public function test_list_course_participants(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $id = (int) $this->course->id;
        $generator->enrol_user(
            $generator->create_user(['lastname' => 'Zombie'])->id,
            $id,
            'student',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );

        $data = $this->ok($this->teacher, 'moodle_list_course_participants', ['course_id' => $id]);
        $this->assertSame(5, $data['total']);
        $bylast = [];
        foreach ($data['participants'] as $participant) {
            $bylast[explode(' ', $participant['full_name'])[1]] = $participant;
        }
        $this->assertArrayNotHasKey('Zombie', $bylast);
        $this->assertSame(['student'], $bylast['Adams']['roles']);
        $this->assertSame([['id' => (int) $this->groups['A']->id, 'name' => 'Group A']], $bylast['Adams']['groups']);
        $this->assertSame([], $bylast['Clark']['groups']);
        // Teachers may see identity fields by default.
        $this->assertSame('anna@example.com', $bylast['Adams']['email']);
        $this->assertContains(['editingteacher'], array_column($data['participants'], 'roles'));

        $groupa = $this->ok(
            $this->teacher,
            'moodle_list_course_participants',
            ['course_id' => $id, 'group_id' => (int) $this->groups['A']->id]
        );
        $this->assertSame(['Anna Adams'], array_column($groupa['participants'], 'full_name'));

        $page = $this->ok($this->teacher, 'moodle_list_course_participants', ['course_id' => $id, 'limit' => 2, 'offset' => 4]);
        $this->assertCount(1, $page['participants']);
        $this->assertNull($page['next_offset']);

        // A student may see who is in the course. Email addresses follow each user's own profile setting:
        // Anna hides hers, Ben shows his to course members. Teachers see both as an identity field.
        $DB->set_field('user', 'maildisplay', \core_user::MAILDISPLAY_HIDE, ['id' => $this->students['anna']->id]);
        $data = $this->ok($this->learner, 'moodle_list_course_participants', ['course_id' => $id]);
        $emails = array_column($data['participants'], 'email', 'full_name');
        $this->assertNull($emails['Anna Adams']);
        $this->assertSame('ben@example.com', $emails['Ben Brown']);
        $data = $this->ok($this->teacher, 'moodle_list_course_participants', ['course_id' => $id]);
        $this->assertSame('anna@example.com', array_column($data['participants'], 'email', 'full_name')['Anna Adams']);

        $this->fails(
            'group_not_accessible',
            $this->teacher,
            'moodle_list_course_participants',
            ['course_id' => $id, 'group_id' => 999999]
        );
        $other = $generator->create_group(['courseid' => $generator->create_course()->id]);
        $this->fails(
            'group_not_accessible',
            $this->teacher,
            'moodle_list_course_participants',
            ['course_id' => $id, 'group_id' => (int) $other->id]
        );
    }

    public function test_separate_groups_limit_what_is_listed(): void {
        $id = (int) $this->course->id;
        $tutor = $this->tutor_in_separate_groups(['A']);

        $data = $this->ok($tutor, 'moodle_list_course_participants', ['course_id' => $id]);
        $this->assertEqualsCanonicalizing(['Anna Adams', 'Tom Tutor'], array_column($data['participants'], 'full_name'));
        $this->assertSame(2, $data['total']);
        $this->assertStringNotContainsString('Brown', json_encode($data));
        $this->fails(
            'group_not_accessible',
            $tutor,
            'moodle_list_course_participants',
            ['course_id' => $id, 'group_id' => (int) $this->groups['B']->id]
        );

        $groups = $this->ok($tutor, 'moodle_list_course_groups', ['course_id' => $id]);
        $this->assertSame(['Group A'], array_column($groups['groups'], 'name'));
        $this->assertSame('separate', $groups['group_mode']);

        // The editing teacher can access all groups.
        $data = $this->ok($this->teacher, 'moodle_list_course_participants', ['course_id' => $id]);
        $this->assertSame(6, $data['total']);

        // Someone in no group at all sees nobody.
        $loner = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        [, $lonertoken] = $this->create_token($loner);
        $data = $this->ok($lonertoken, 'moodle_list_course_participants', ['course_id' => $id]);
        $this->assertSame([], $data['participants']);
        $this->assertSame(0, $data['total']);
    }

    public function test_list_course_groups(): void {
        $generator = $this->getDataGenerator();
        $id = (int) $this->course->id;
        $grouping = $generator->create_grouping(['courseid' => $id, 'name' => 'Labs']);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $this->groups['B']->id]);
        $generator->create_group_member(['groupid' => $this->groups['A']->id, 'userid' => $this->learneruser->id]);

        $data = $this->ok($this->teacher, 'moodle_list_course_groups', ['course_id' => $id]);
        $this->assertSame(['Group A', 'Group B'], array_column($data['groups'], 'name'));
        $this->assertSame('none', $data['group_mode']);
        $this->assertSame(
            [['id' => (int) $grouping->id, 'name' => 'Labs', 'group_ids' => [(int) $this->groups['B']->id]]],
            $data['groupings']
        );

        $data = $this->ok($this->learner, 'moodle_list_course_groups', ['course_id' => $id]);
        $this->assertNull($data['groupings']);
        $this->assertSame(['Group A' => true, 'Group B' => false], array_column($data['groups'], 'is_member', 'name'));
    }

    /**
     * Create a graded assignment and a hidden manual grade item, and grade two students.
     *
     * @return array [int assignment grade item id, int hidden item id, \stdClass assignment]
     */
    private function create_grades(): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $generator = $this->getDataGenerator();
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'name' => 'Essay', 'grade' => 100,
            'gradepass' => 50]);
        foreach (['anna' => 80, 'ben' => 40] as $name => $value) {
            grade_update('mod/assign', $this->course->id, 'mod', 'assign', $assign->id, 0, ['userid' => $this->students[$name]->id,
                'rawgrade' => $value, 'feedback' => "<p>Feedback for $name</p>", 'feedbackformat' => FORMAT_HTML]);
        }
        $item = \grade_item::fetch(['courseid' => $this->course->id, 'itemtype' => 'mod', 'iteminstance' => $assign->id]);
        $item->gradepass = 50;
        $item->update();
        $hidden = $generator->create_grade_item(['courseid' => $this->course->id, 'itemname' => 'Secret bonus',
            'hidden' => 1]);
        \grade_item::fetch(['id' => $hidden->id])->update_final_grade($this->students['anna']->id, 7);
        return [(int) $item->id, (int) $hidden->id, $assign];
    }

    public function test_list_grade_items(): void {
        global $DB;

        [$itemid, $hiddenid, $assign] = $this->create_grades();
        $id = (int) $this->course->id;

        $items = array_column(
            $this->ok($this->teacher, 'moodle_list_grade_items', ['course_id' => $id])['grade_items'],
            null,
            'id'
        );
        $this->assertSame('Essay', $items[$itemid]['name']);
        $this->assertSame('activity', $items[$itemid]['kind']);
        $this->assertSame('assign', $items[$itemid]['activity_type']);
        $this->assertSame((int) $assign->cmid, $items[$itemid]['cmid']);
        $this->assertEquals(100, $items[$itemid]['grade_max']);
        $this->assertEquals(50, $items[$itemid]['grade_pass']);
        $this->assertTrue($items[$hiddenid]['hidden']);
        $this->assertContains('course_total', array_column($items, 'kind'));

        // Without permission to see hidden grades, the hidden item is left out.
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($role->id, \context_course::instance($id), 'moodle/grade:viewhidden', CAP_PROHIBIT);
        $names = array_column($this->ok($this->teacher, 'moodle_list_grade_items', ['course_id' => $id])['grade_items'], 'name');
        $this->assertContains('Essay', $names);
        $this->assertNotContains('Secret bonus', $names);
        $this->fails(
            'grade_item_not_accessible',
            $this->teacher,
            'moodle_list_item_grades',
            ['course_id' => $id, 'grade_item_id' => $hiddenid]
        );

        // Students cannot read the gradebook structure or other people's grades.
        $this->fails('permission_denied', $this->learner, 'moodle_list_grade_items', ['course_id' => $id]);
        $this->fails(
            'permission_denied',
            $this->learner,
            'moodle_list_item_grades',
            ['course_id' => $id, 'grade_item_id' => $itemid]
        );
    }

    public function test_get_user_grades(): void {
        global $DB;

        [$itemid] = $this->create_grades();
        $id = (int) $this->course->id;
        $anna = $this->students['anna'];
        grade_update(
            'mod/assign',
            $id,
            'mod',
            'assign',
            \grade_item::fetch(['id' => $itemid])->iteminstance,
            0,
            ['userid' => $this->learneruser->id, 'rawgrade' => 65]
        );

        // A teacher reads a student's report.
        $data = $this->ok($this->teacher, 'moodle_get_user_grades', ['course_id' => $id, 'user_id' => (int) $anna->id]);
        $this->assertSame(['id' => (int) $anna->id, 'full_name' => 'Anna Adams'], $data['user']);
        $grades = array_column($data['grades'], null, 'name');
        $this->assertEquals(80, $grades['Essay']['grade']);
        $this->assertSame('Feedback for anna', $grades['Essay']['feedback']);
        $this->assertSame('activity', $grades['Essay']['kind']);
        $this->assertContains('course_total', array_column($data['grades'], 'kind'));

        // A student reads their own report, and nobody else's.
        $data = $this->ok($this->learner, 'moodle_get_user_grades', ['course_id' => $id]);
        $this->assertSame((int) $this->learneruser->id, $data['user']['id']);
        $this->assertEquals(65, array_column($data['grades'], 'grade', 'name')['Essay']);
        $this->assertStringNotContainsString('Secret bonus', json_encode($data), 'Hidden items are not shown to students.');
        $message = $this->fails(
            'grades_not_accessible',
            $this->learner,
            'moodle_get_user_grades',
            ['course_id' => $id, 'user_id' => (int) $anna->id]
        );
        $this->assertStringNotContainsString('Anna', $message);

        // Users who are not participants, or do not exist, are refused with the same message.
        $outsider = $this->getDataGenerator()->create_user();
        foreach ([$outsider->id, 99999999] as $userid) {
            $this->assertSame($message, $this->fails(
                'grades_not_accessible',
                $this->teacher,
                'moodle_get_user_grades',
                ['course_id' => $id, 'user_id' => (int) $userid]
            ));
        }

        // When the course hides grades from students, a student cannot read their own either.
        $DB->set_field('course', 'showgrades', 0, ['id' => $id]);
        $this->fails('grades_not_accessible', $this->learner, 'moodle_get_user_grades', ['course_id' => $id]);
        $this->ok($this->teacher, 'moodle_get_user_grades', ['course_id' => $id, 'user_id' => (int) $anna->id]);
    }

    public function test_list_item_grades(): void {
        [$itemid] = $this->create_grades();
        $id = (int) $this->course->id;

        $data = $this->ok($this->teacher, 'moodle_list_item_grades', ['course_id' => $id, 'grade_item_id' => $itemid]);
        $this->assertSame('Essay', $data['grade_item']['name']);
        $this->assertEquals(50, $data['grade_item']['grade_pass']);
        // Only graded roles are listed: the three students and the learner, not the teacher.
        $this->assertSame(4, $data['total']);
        $rows = array_column($data['grades'], null, 'full_name');
        $this->assertEquals(80, $rows['Anna Adams']['grade']);
        $this->assertTrue($rows['Anna Adams']['passed']);
        $this->assertSame('Feedback for anna', $rows['Anna Adams']['feedback']);
        $this->assertEquals(40, $rows['Ben Brown']['grade']);
        $this->assertFalse($rows['Ben Brown']['passed']);
        $this->assertNull($rows['Cara Clark']['grade']);
        $this->assertNull($rows['Cara Clark']['passed']);
        $this->assertSame('-', $rows['Cara Clark']['grade_formatted']);

        $page = $this->ok(
            $this->teacher,
            'moodle_list_item_grades',
            ['course_id' => $id, 'grade_item_id' => $itemid, 'limit' => 3, 'offset' => 3]
        );
        $this->assertCount(1, $page['grades']);

        // A grade item of another course cannot be read through this course.
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_grade_item(['courseid' => $other->id]);
        $this->fails(
            'grade_item_not_accessible',
            $this->teacher,
            'moodle_list_item_grades',
            ['course_id' => $id, 'grade_item_id' => (int) $foreign->id]
        );

        // With separate groups, a tutor sees only the grades of their own group.
        $tutor = $this->tutor_in_separate_groups(['A']);
        $data = $this->ok($tutor, 'moodle_list_item_grades', ['course_id' => $id, 'grade_item_id' => $itemid]);
        $this->assertSame(['Anna Adams'], array_column($data['grades'], 'full_name'));
        $this->fails(
            'grades_not_accessible',
            $tutor,
            'moodle_get_user_grades',
            ['course_id' => $id, 'user_id' => (int) $this->students['ben']->id]
        );
        $this->ok($tutor, 'moodle_get_user_grades', ['course_id' => $id, 'user_id' => (int) $this->students['anna']->id]);
    }

    public function test_list_calendar_events(): void {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $generator = $this->getDataGenerator();
        $id = (int) $this->course->id;
        $start = 1830297600;
        $generator->create_module('assign', ['course' => $id, 'name' => 'Essay', 'duedate' => $start + 2 * DAYSECS]);
        $generator->create_module('assign', ['course' => $id, 'name' => 'Hidden task', 'duedate' => $start + 3 * DAYSECS,
            'visible' => 0]);
        $elsewhere = $generator->create_course();
        $generator->create_module('assign', ['course' => $elsewhere->id, 'name' => 'Elsewhere', 'duedate' => $start + DAYSECS]);
        $this->setUser($this->teacheruser);
        \calendar_event::create((object) ['name' => 'Field <i>trip</i>', 'description' => '<p>Bring boots</p>',
            'format' => FORMAT_HTML, 'courseid' => $id, 'eventtype' => 'course', 'timestart' => $start + DAYSECS,
            'timeduration' => HOURSECS], false);
        \calendar_event::create((object) ['name' => 'Dentist', 'userid' => $this->teacheruser->id, 'eventtype' => 'user',
            'timestart' => $start + 4 * DAYSECS], false);
        $this->setUser(null);
        $period = ['from' => '2028-01-01', 'to' => '2028-01-10T00:00:00Z'];

        $data = $this->ok($this->teacher, 'moodle_list_calendar_events', $period);
        $this->assertSame('2028-01-01T00:00:00Z', $data['from']);
        $names = array_column($data['events'], 'name');
        $this->assertSame(['Field trip', 'Essay is due', 'Hidden task is due', 'Dentist'], $names);
        $events = array_column($data['events'], null, 'name');
        $this->assertSame('course', $events['Field trip']['type']);
        $this->assertSame('Bring boots', $events['Field trip']['description']);
        $this->assertSame(60, $events['Field trip']['duration_minutes']);
        $this->assertSame('2028-01-02T00:00:00Z', $events['Field trip']['start']);
        $this->assertSame($id, $events['Essay is due']['course_id']);
        $this->assertSame('assign', $events['Essay is due']['activity_type']);
        $this->assertNotNull($events['Essay is due']['cmid']);
        $this->assertSame('user', $events['Dentist']['type']);
        $this->assertFalse($data['truncated']);

        // The student does not get the hidden activity, the teacher's personal event or another course's events.
        $names = array_column($this->ok($this->learner, 'moodle_list_calendar_events', $period)['events'], 'name');
        $this->assertSame(['Field trip', 'Essay is due'], $names);

        // One course only.
        $names = array_column(
            $this->ok($this->teacher, 'moodle_list_calendar_events', $period + ['course_id' => $id])['events'],
            'name'
        );
        $this->assertSame(['Field trip', 'Essay is due', 'Hidden task is due'], $names);
        $this->fails(
            'course_not_accessible',
            $this->teacher,
            'moodle_list_calendar_events',
            $period + ['course_id' => (int) $elsewhere->id]
        );

        $limited = $this->ok($this->teacher, 'moodle_list_calendar_events', $period + ['limit' => 2]);
        $this->assertCount(2, $limited['events']);
        $this->assertTrue($limited['truncated']);

        foreach (
            [['from' => 'tomorrow'], ['from' => '2028-01-05', 'to' => '2028-01-01'],
                ['from' => '2028-01-01', 'to' => '2029-06-01'], ['from' => '2028-13-45']] as $arguments
        ) {
            $this->fails('invalid_arguments', $this->teacher, 'moodle_list_calendar_events', $arguments);
        }
    }

    public function test_completion(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $id = (int) $this->course->id;
        $page = $generator->create_module('page', ['course' => $id, 'name' => 'Read me',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $second = $generator->create_module('page', ['course' => $id, 'name' => 'Read me too',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $generator->create_module('page', ['course' => $id, 'name' => 'Untracked']);
        $completion = new \completion_info(get_course($id));
        $cm = get_fast_modinfo($id)->get_cm($page->cmid);
        $anna = $this->students['anna'];
        $completion->update_state($cm, COMPLETION_COMPLETE, $anna->id);
        $completion->update_state($cm, COMPLETION_COMPLETE, $this->learneruser->id);

        // Own completion.
        $data = $this->ok($this->learner, 'moodle_get_activity_completion', ['course_id' => $id]);
        $states = array_column($data['activities'], 'state', 'name');
        $this->assertSame(['Read me' => 'complete', 'Read me too' => 'incomplete'], $states);
        $this->assertNull($data['course_complete']);
        $this->assertSame('manual', $data['activities'][0]['tracking']);

        // A teacher reads a student's completion; a student cannot read someone else's.
        $data = $this->ok($this->teacher, 'moodle_get_activity_completion', ['course_id' => $id, 'user_id' => (int) $anna->id]);
        $this->assertSame('Anna Adams', $data['user']['full_name']);
        $this->assertSame('complete', $data['activities'][0]['state']);
        $message = $this->fails(
            'completion_not_accessible',
            $this->learner,
            'moodle_get_activity_completion',
            ['course_id' => $id, 'user_id' => (int) $anna->id]
        );
        $this->assertSame($message, $this->fails(
            'completion_not_accessible',
            $this->teacher,
            'moodle_get_activity_completion',
            ['course_id' => $id, 'user_id' => 99999999]
        ));

        // Overview for the teacher.
        $data = $this->ok($this->teacher, 'moodle_list_course_completion', ['course_id' => $id]);
        $this->assertSame(['Read me', 'Read me too'], array_column($data['activities'], 'name'));
        $this->assertSame(4, $data['total']);
        $rows = array_column($data['participants'], null, 'full_name');
        $this->assertSame(1, $rows['Anna Adams']['completed_count']);
        $this->assertSame([(int) $second->cmid], $rows['Anna Adams']['incomplete_cmids']);
        $this->assertSame(0, $rows['Ben Brown']['completed_count']);
        $this->assertCount(2, $rows['Ben Brown']['incomplete_cmids']);
        $groupb = $this->ok(
            $this->teacher,
            'moodle_list_course_completion',
            ['course_id' => $id, 'group_id' => (int) $this->groups['B']->id]
        );
        $this->assertSame(['Ben Brown'], array_column($groupb['participants'], 'full_name'));
        $this->fails('permission_denied', $this->learner, 'moodle_list_course_completion', ['course_id' => $id]);

        // Separate groups: one group is used automatically, several need a choice.
        $tutor = $this->tutor_in_separate_groups(['A']);
        $data = $this->ok($tutor, 'moodle_list_course_completion', ['course_id' => $id]);
        $this->assertSame(['Anna Adams'], array_column($data['participants'], 'full_name'));
        $this->fails(
            'completion_not_accessible',
            $tutor,
            'moodle_get_activity_completion',
            ['course_id' => $id, 'user_id' => (int) $this->students['ben']->id]
        );
        $both = $this->tutor_in_separate_groups(['A', 'B']);
        $this->fails('group_required', $both, 'moodle_list_course_completion', ['course_id' => $id]);

        // Completion switched off for the course.
        $DB->set_field('course', 'enablecompletion', 0, ['id' => $id]);
        $this->fails('completion_disabled', $this->teacher, 'moodle_list_course_completion', ['course_id' => $id]);
        $this->fails('completion_disabled', $this->learner, 'moodle_get_activity_completion', ['course_id' => $id]);
    }
}
