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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_grade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_assignment_submissions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_assignment_submission::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\grade_assignment_submission::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\assignments::class)]
/**
 * Tests for the grading tools.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\update_grade
 * @covers     \local_aiintegration\tools\core\list_assignment_submissions
 * @covers     \local_aiintegration\tools\core\get_assignment_submission
 * @covers     \local_aiintegration\tools\core\grade_assignment_submission
 * @covers     \local_aiintegration\tools\assignments
 */
final class assessment_test extends mcp_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Its id. */
    private int $id;

    /** @var string Read and write token of the editing teacher. */
    private string $teacher;

    /** @var string Read and write token of a user who is only a student in the course. */
    private string $learner;

    /** @var \stdClass[] Students anna and ben. */
    private array $students = [];

    /** @var \stdClass The assignment. */
    private \stdClass $assign;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        set_config('enabledtoolsets', implode(',', registry\registry::OPTIONAL_TOOLSETS), 'local_aiintegration');
        $generator = $this->getDataGenerator();
        [$teacher, $this->course] = $this->create_teacher(['fullname' => 'Biology 101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($teacher, manager::SCOPE_WRITE);
        [$learner] = $this->create_teacher();
        $generator->enrol_user($learner->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($learner, manager::SCOPE_WRITE);
        foreach (['anna' => 'Adams', 'ben' => 'Brown'] as $name => $lastname) {
            $this->students[$name] = $generator->create_and_enrol(
                $this->course,
                'student',
                ['firstname' => ucfirst($name), 'lastname' => $lastname]
            );
        }
        $this->assign = $generator->create_module('assign', ['course' => $this->id, 'name' => 'Essay', 'grade' => 100,
            'duedate' => time() + DAYSECS, 'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 2, 'assignsubmission_file_maxsizebytes' => 0,
            'assignfeedback_comments_enabled' => 1, 'submissiondrafts' => 0]);
        $this->setUser($this->students['anna']);
        $generator->get_plugin_generator('mod_assign')->create_submission(['userid' => $this->students['anna']->id,
            'cmid' => $this->assign->cmid, 'onlinetext' => '<p>Cells are <b>small</b>.</p>']);
        $this->setUser(null);
        $DB->set_field(
            'assign_submission',
            'status',
            'submitted',
            ['assignment' => $this->assign->id, 'userid' => $this->students['anna']->id]
        );
    }

    public function test_list_and_read_submissions(): void {
        $cmid = (int) $this->assign->cmid;
        $data = $this->call_tool($this->teacher, 'moodle_list_assignment_submissions', ['cmid' => $cmid])['structuredContent'];
        $this->assertSame('Essay', $data['assignment']['name']);
        $this->assertEquals(100, $data['assignment']['max_grade']);
        $this->assertFalse($data['assignment']['anonymous_marking']);
        $rows = array_column($data['submissions'], null, 'name');
        $this->assertSame('submitted', $rows['Anna Adams']['status']);
        $this->assertTrue($rows['Anna Adams']['needs_grading']);
        $this->assertFalse($rows['Anna Adams']['late']);
        $this->assertSame('not_submitted', $rows['Ben Brown']['status']);
        $this->assertFalse($rows['Ben Brown']['needs_grading']);
        $this->assertSame(3, $data['total']);
        $todo = $this->call_tool(
            $this->teacher,
            'moodle_list_assignment_submissions',
            ['cmid' => $cmid, 'only_needing_grading' => true]
        )['structuredContent'];
        $this->assertSame(['Anna Adams'], array_column($todo['submissions'], 'name'));

        $anna = (int) $this->students['anna']->id;
        $work = $this->call_tool(
            $this->teacher,
            'moodle_get_assignment_submission',
            ['cmid' => $cmid, 'user_id' => $anna]
        )['structuredContent'];
        $this->assertSame('Anna Adams', $work['user']['full_name']);
        $this->assertSame('submitted', $work['status']);
        $this->assertSame('Cells are small.', $work['text']);
        $this->assertNull($work['grade']);
        $this->assertSame('not_submitted', $this->call_tool(
            $this->teacher,
            'moodle_get_assignment_submission',
            ['cmid' => $cmid, 'user_id' => (int) $this->students['ben']->id]
        )['structuredContent']['status']);

        // Students cannot read other people's work, and not even the list.
        $this->refused('permission_denied', $this->learner, 'moodle_list_assignment_submissions', ['cmid' => $cmid]);
        $this->refused('permission_denied', $this->learner, 'moodle_get_assignment_submission', ['cmid' => $cmid,
            'user_id' => $anna]);
        // Users outside the course are not revealed.
        $outsider = $this->getDataGenerator()->create_user();
        foreach ([$outsider->id, 99999999] as $userid) {
            $this->refused(
                'user_not_accessible',
                $this->teacher,
                'moodle_get_assignment_submission',
                ['cmid' => $cmid, 'user_id' => (int) $userid]
            );
        }
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->id]);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_list_assignment_submissions', ['cmid' => (int) $page->cmid]);
    }

    public function test_grade_assignment_submission(): void {
        global $DB;

        $cmid = (int) $this->assign->cmid;
        $anna = (int) $this->students['anna']->id;
        $arguments = ['cmid' => $cmid, 'user_id' => $anna, 'grade' => 85, 'feedback' => 'Good *work*.<script>x</script>'];

        $confirmation = $this->preview($this->teacher, 'moodle_grade_assignment_submission', $arguments);
        $this->assertStringContainsString('Anna Adams', $confirmation['preview']['action']);
        $this->assertStringContainsString('85 out of 100', $confirmation['preview']['action']);
        $this->assertFalse($DB->record_exists('assign_grades', ['assignment' => $this->assign->id, 'userid' => $anna]));

        $result = $this->write(
            $this->teacher,
            'moodle_grade_assignment_submission',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertEquals(85, $result['grade']);
        $grade = $DB->get_record('assign_grades', ['assignment' => $this->assign->id, 'userid' => $anna], '*', MUST_EXIST);
        $this->assertEquals(85, $grade->grade);
        $comment = $DB->get_field('assignfeedback_comments', 'commenttext', ['grade' => $grade->id]);
        $this->assertStringContainsString('<em>work</em>', $comment);
        $this->assertStringNotContainsString('script', $comment);
        // The gradebook has it too, through the assignment, not as an override.
        $item = \grade_item::fetch(['courseid' => $this->id, 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
        $gradebook = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $anna]);
        $this->assertEquals(85, $gradebook->finalgrade);
        $this->assertFalse((bool) $gradebook->is_overridden());
        $work = $this->call_tool(
            $this->teacher,
            'moodle_get_assignment_submission',
            ['cmid' => $cmid, 'user_id' => $anna]
        )['structuredContent'];
        $this->assertEquals(85, $work['grade']);
        $this->assertSame('Good work.', $work['feedback']);

        $this->refused('invalid_arguments', $this->teacher, 'moodle_grade_assignment_submission', ['grade' => 101] + $arguments);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_grade_assignment_submission', ['grade' => -1] + $arguments);
        $this->refused('permission_denied', $this->learner, 'moodle_grade_assignment_submission', $arguments);
        $this->assertEquals(85, $DB->get_field('assign_grades', 'grade', ['id' => $grade->id]));

        // Assignments the tool cannot grade faithfully are left to Moodle.
        $generator = $this->getDataGenerator();
        $blind = $generator->create_module('assign', ['course' => $this->id, 'blindmarking' => 1]);
        $this->refused(
            'blind_marking',
            $this->teacher,
            'moodle_grade_assignment_submission',
            ['cmid' => (int) $blind->cmid, 'user_id' => $anna, 'grade' => 50]
        );
        $this->refused(
            'blind_marking',
            $this->teacher,
            'moodle_get_assignment_submission',
            ['cmid' => (int) $blind->cmid, 'user_id' => $anna]
        );
        $list = $this->call_tool($this->teacher, 'moodle_list_assignment_submissions', ['cmid' => (int) $blind->cmid]);
        $this->assertTrue($list['structuredContent']['assignment']['anonymous_marking']);
        $this->assertStringNotContainsString('Adams', json_encode($list['structuredContent']));
        $this->assertSame([null, null, null], array_column($list['structuredContent']['submissions'], 'user_id'));
        $workflow = $generator->create_module('assign', ['course' => $this->id, 'markingworkflow' => 1]);
        $ungraded = $generator->create_module('assign', ['course' => $this->id, 'grade' => 0]);
        foreach ([$workflow, $ungraded] as $other) {
            $this->refused(
                'grading_not_supported',
                $this->teacher,
                'moodle_grade_assignment_submission',
                ['cmid' => (int) $other->cmid, 'user_id' => $anna, 'grade' => 5]
            );
        }
    }

    public function test_update_grade(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $generator = $this->getDataGenerator();
        $manual = $generator->create_grade_item(['courseid' => $this->id, 'itemname' => 'Participation', 'grademax' => 10]);
        $anna = (int) $this->students['anna']->id;
        $arguments = ['course_id' => $this->id, 'grade_item_id' => (int) $manual->id, 'user_id' => $anna, 'grade' => 7.5,
            'feedback' => 'Active in class'];
        $stored = fn(int $itemid) => \grade_grade::fetch(['itemid' => $itemid, 'userid' => $anna]);

        $confirmation = $this->preview($this->teacher, 'moodle_update_grade', $arguments);
        $this->assertStringContainsString('Participation', $confirmation['preview']['action']);
        $this->assertNull($confirmation['preview']['current_grade']);
        $this->assertFalse($stored((int) $manual->id) && $stored((int) $manual->id)->finalgrade !== null);
        $result = $this->write(
            $this->teacher,
            'moodle_update_grade',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertEquals(7.5, $result['grade']);
        $this->assertFalse($result['overridden']);
        $this->assertEquals(7.5, $stored((int) $manual->id)->finalgrade);
        $this->assertStringContainsString('Active in class', $stored((int) $manual->id)->feedback);

        // Clearing a grade.
        [, $result] = $this->write_confirmed(
            $this->teacher,
            'moodle_update_grade',
            ['grade' => null] + array_diff_key($arguments, ['feedback' => 1])
        );
        $this->assertNull($result['grade']);
        $this->assertNull($stored((int) $manual->id)->finalgrade);

        // An activity grade can be overridden, and the preview says so.
        $item = \grade_item::fetch(['courseid' => $this->id, 'itemmodule' => 'assign', 'iteminstance' => $this->assign->id]);
        $override = ['course_id' => $this->id, 'grade_item_id' => (int) $item->id, 'user_id' => $anna, 'grade' => 60];
        [$preview, $result] = $this->write_confirmed($this->teacher, 'moodle_update_grade', $override);
        $this->assertStringContainsString('overrides', $preview['note']);
        $this->assertTrue($result['overridden']);

        // Out of range, totals, locked items, other courses, strangers and students.
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_grade', ['grade' => 11] + $arguments);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_grade', ['grade' => -1] + $arguments);
        $total = \grade_item::fetch_course_item($this->id);
        $this->refused(
            'grade_item_not_editable',
            $this->teacher,
            'moodle_update_grade',
            ['grade_item_id' => (int) $total->id] + $arguments
        );
        $foreign = $generator->create_grade_item(['courseid' => $generator->create_course()->id]);
        $this->refused(
            'grade_item_not_accessible',
            $this->teacher,
            'moodle_update_grade',
            ['grade_item_id' => (int) $foreign->id] + $arguments
        );
        $outsider = $generator->create_user();
        $this->refused(
            'user_not_accessible',
            $this->teacher,
            'moodle_update_grade',
            ['user_id' => (int) $outsider->id] + $arguments
        );
        $this->refused('permission_denied', $this->learner, 'moodle_update_grade', $arguments);
        $GLOBALS['DB']->set_field('grade_items', 'locked', time(), ['id' => $manual->id]);
        $this->refused('grade_item_locked', $this->teacher, 'moodle_update_grade', $arguments);
        $this->assertNull($stored((int) $manual->id)->finalgrade);
    }

    public function test_grading_tools_need_the_assessment_toolset(): void {
        set_config('enabledtoolsets', config::DEFAULTS['enabledtoolsets'], 'local_aiintegration');
        $names = array_column($this->legacy($this->teacher, 'tools/list')->json['result']['tools'], 'name');
        foreach (['moodle_update_grade', 'moodle_grade_assignment_submission', 'moodle_list_assignment_submissions'] as $name) {
            $this->assertNotContains($name, $names);
        }
    }
}
