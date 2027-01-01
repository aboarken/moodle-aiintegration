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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_grouping::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\set_grouping_groups::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_grouping::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_calendar_event::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_calendar_event::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_calendar_event::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_enrolment_methods::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\set_enrolment_method_status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_self_enrolment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_badges::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\award_badge::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_grade_category::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_grade_item::class)]
/**
 * Tests for groupings, calendar events, enrolment methods, badges and gradebook structure.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\create_grouping
 * @covers     \local_aiintegration\tools\core\set_grouping_groups
 * @covers     \local_aiintegration\tools\core\delete_grouping
 * @covers     \local_aiintegration\tools\core\create_calendar_event
 * @covers     \local_aiintegration\tools\core\update_calendar_event
 * @covers     \local_aiintegration\tools\core\delete_calendar_event
 * @covers     \local_aiintegration\tools\core\list_enrolment_methods
 * @covers     \local_aiintegration\tools\core\set_enrolment_method_status
 * @covers     \local_aiintegration\tools\core\add_self_enrolment
 * @covers     \local_aiintegration\tools\core\list_badges
 * @covers     \local_aiintegration\tools\core\award_badge
 * @covers     \local_aiintegration\tools\core\create_grade_category
 * @covers     \local_aiintegration\tools\core\create_grade_item
 */
final class course_admin_test extends mcp_testcase {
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

    /** @var \stdClass A manager of the course's category. */
    private \stdClass $manageruser;

    /** @var string That manager's read and write token. */
    private string $manager;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        set_config('enabledtoolsets', implode(',', registry\registry::OPTIONAL_TOOLSETS), 'local_aiintegration');
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101', 'shortname' => 'BIO101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$this->learneruser] = $this->create_teacher();
        $this->getDataGenerator()->enrol_user($this->learneruser->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser, manager::SCOPE_WRITE);
        $this->manageruser = $this->getDataGenerator()->create_user();
        role_assign(
            $DB->get_field('role', 'id', ['shortname' => 'manager']),
            $this->manageruser->id,
            \context_system::instance()->id
        );
        [, $this->manager] = $this->create_token($this->manageruser, manager::SCOPE_WRITE);
    }

    public function test_groupings(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $a = (int) $generator->create_group(['courseid' => $this->id, 'name' => 'A'])->id;
        $b = (int) $generator->create_group(['courseid' => $this->id, 'name' => 'B'])->id;
        $foreign = (int) $generator->create_group(['courseid' => $generator->create_course()->id])->id;

        $created = $this->write($this->teacher, 'moodle_create_grouping', ['course_id' => $this->id, 'name' => 'Lab teams',
            'description' => 'For **labs**.', 'group_ids' => [$a]]);
        $id = $created['grouping_id'];
        $this->assertSame([$a], $created['group_ids']);
        $this->assertStringContainsString('<strong>labs</strong>', $DB->get_field('groupings', 'description', ['id' => $id]));
        $this->refused('grouping_exists', $this->teacher, 'moodle_create_grouping', ['course_id' => $this->id,
            'name' => 'Lab teams']);
        $this->refused(
            'group_not_accessible',
            $this->teacher,
            'moodle_create_grouping',
            ['course_id' => $this->id, 'name' => 'Bad', 'group_ids' => [$foreign]]
        );

        $changed = $this->write(
            $this->teacher,
            'moodle_set_grouping_groups',
            ['grouping_id' => $id, 'add_group_ids' => [$b], 'remove_group_ids' => [$a]]
        );
        $this->assertSame([$b], $changed['group_ids']);
        $this->refused(
            'group_not_accessible',
            $this->teacher,
            'moodle_set_grouping_groups',
            ['grouping_id' => $id, 'add_group_ids' => [$foreign]]
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_set_grouping_groups', ['grouping_id' => $id]);
        // The listing of groups shows it.
        $listed = $this->call_tool($this->teacher, 'moodle_list_course_groups', ['course_id' => $this->id])['structuredContent'];
        $this->assertSame(['Lab teams'], array_column($listed['groupings'], 'name'));

        // Students and outsiders get the same answer as for a grouping that does not exist, or are not offered the tool.
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        foreach ([$id, 99999999] as $groupingid) {
            $this->refused('grouping_not_accessible', $token, 'moodle_delete_grouping', ['grouping_id' => $groupingid]);
        }
        $this->assertTrue($DB->record_exists('groupings', ['id' => $id]));

        // An activity restricted to the grouping is mentioned before it is deleted.
        $generator->create_module('page', ['course' => $this->id, 'groupingid' => $id]);
        [$preview, $result] = $this->write_confirmed($this->teacher, 'moodle_delete_grouping', ['grouping_id' => $id]);
        $this->assertSame(1, $preview['activities_using_it']);
        $this->assertTrue($result['deleted']);
        $this->assertFalse($DB->record_exists('groupings', ['id' => $id]));
        $this->assertTrue($DB->record_exists('groups', ['id' => $b]));
    }

    public function test_calendar_events(): void {
        global $DB;

        $group = $this->getDataGenerator()->create_group(['courseid' => $this->id, 'name' => 'A']);
        $event = $this->write($this->teacher, 'moodle_create_calendar_event', ['course_id' => $this->id, 'name' => 'Field trip',
            'start' => '2031-05-01T08:00:00Z', 'duration_minutes' => 120,
            'description' => 'Bring **boots**.<script>x</script>'])['event'];
        $this->assertSame(['course', $this->id, 120], [$event['type'], $event['course_id'], $event['duration_minutes']]);
        $record = $DB->get_record('event', ['id' => $event['id']], '*', MUST_EXIST);
        $this->assertEquals(strtotime('2031-05-01T08:00:00Z'), $record->timestart);
        $this->assertStringContainsString('<strong>boots</strong>', $record->description);
        $this->assertStringNotContainsString('script', $record->description);
        $this->assertEquals($this->teacheruser->id, $record->userid);

        $groupevent = $this->write($this->teacher, 'moodle_create_calendar_event', ['group_id' => (int) $group->id,
            'name' => 'Group meeting', 'start' => '2031-05-02T08:00:00Z'])['event'];
        $this->assertSame(['group', (int) $group->id], [$groupevent['type'], $groupevent['group_id']]);
        // A student may keep a personal calendar, but may not add course events.
        $own = $this->write($this->learner, 'moodle_create_calendar_event', ['name' => 'Revise',
            'start' => '2031-05-03T08:00:00Z'])['event'];
        $this->assertSame('user', $own['type']);
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_create_calendar_event',
            ['course_id' => $this->id, 'name' => 'Party', 'start' => '2031-05-03T08:00:00Z']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_calendar_event',
            ['course_id' => $this->id, 'group_id' => (int) $group->id, 'name' => 'x', 'start' => '2031-05-03T08:00:00Z']
        );
        // The events are listed by the existing read tool.
        $listed = $this->call_tool(
            $this->teacher,
            'moodle_list_calendar_events',
            ['from' => '2031-04-30T00:00:00Z', 'to' => '2031-05-05T00:00:00Z']
        )['structuredContent'];
        $this->assertContains('Field trip', array_column($listed['events'], 'name'));

        $updated = $this->write($this->teacher, 'moodle_update_calendar_event', ['event_id' => $event['id'],
            'start' => '2031-05-08T08:00:00Z', 'name' => 'Field trip (moved)'])['event'];
        $this->assertSame('Field trip (moved)', $updated['name']);
        $record = $DB->get_record('event', ['id' => $event['id']], '*', MUST_EXIST);
        $this->assertEquals(strtotime('2031-05-08T08:00:00Z'), $record->timestart);
        // What was not mentioned is kept.
        $this->assertEquals(7200, $record->timeduration);
        $this->assertStringContainsString('boots', $record->description);

        // The student sees the course event but may not change or delete it; someone else's personal event does not exist for them.
        $this->refused('permission_denied', $this->learner, 'moodle_update_calendar_event', ['event_id' => $event['id'],
            'name' => 'x']);
        $this->refused('permission_denied', $this->learner, 'moodle_delete_calendar_event', ['event_id' => $event['id']]);
        foreach ([$own['id'], 99999999] as $eventid) {
            $this->refused('event_not_accessible', $this->teacher, 'moodle_delete_calendar_event', ['event_id' => $eventid]);
        }
        // An activity's own dates are not edited here.
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->id, 'duedate' => time() + DAYSECS]);
        $due = $DB->get_field('event', 'id', ['modulename' => 'assign', 'instance' => $assign->id], IGNORE_MULTIPLE);
        $this->refused('event_not_editable', $this->teacher, 'moodle_update_calendar_event', ['event_id' => (int) $due,
            'name' => 'x']);

        $confirmation = $this->preview($this->teacher, 'moodle_delete_calendar_event', ['event_id' => $event['id']]);
        $this->assertTrue($DB->record_exists('event', ['id' => $event['id']]));
        $this->write(
            $this->teacher,
            'moodle_delete_calendar_event',
            ['event_id' => $event['id'], 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertFalse($DB->record_exists('event', ['id' => $event['id']]));
        $this->assertTrue($DB->record_exists('event', ['id' => $groupevent['id']]));
    }

    public function test_enrolment_methods(): void {
        global $DB;

        $enabled = explode(',', $GLOBALS['CFG']->enrol_plugins_enabled);
        $this->assertContains('self', $enabled);
        $methods = $this->call_tool(
            $this->teacher,
            'moodle_list_enrolment_methods',
            ['course_id' => $this->id]
        )['structuredContent'];
        $manual = current(array_filter($methods['methods'], fn($method) => $method['kind'] === 'manual'));
        $this->assertTrue($manual['enabled']);
        $this->assertSame(2, $manual['enrolled_users']);
        $this->refused('permission_denied', $this->learner, 'moodle_list_enrolment_methods', ['course_id' => $this->id]);

        // Adding self enrolment is previewed; the key is stored but never returned or logged.
        $arguments = ['course_id' => $this->id, 'enrolment_key' => 'Mitosis-2031!', 'max_enrolled' => 30, 'name' => 'Join us'];
        $before = $DB->count_records('enrol', ['courseid' => $this->id]);
        $confirmation = $this->preview($this->teacher, 'moodle_add_self_enrolment', $arguments);
        $this->assertStringNotContainsString('Mitosis-2031', json_encode($confirmation));
        $this->assertSame($before, $DB->count_records('enrol', ['courseid' => $this->id]));
        $result = $this->write(
            $this->teacher,
            'moodle_add_self_enrolment',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertTrue($result['has_key']);
        $this->assertSame('student', $result['role']);
        $instance = $DB->get_record('enrol', ['id' => $result['method_id']], '*', MUST_EXIST);
        $this->assertSame(
            ['self', 'Mitosis-2031!', '30', 'Join us'],
            [$instance->enrol, $instance->password, (string) $instance->customint3, $instance->name]
        );
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $instance->status);
        $dump = json_encode($DB->get_records('local_aiintegration_audit'))
            . json_encode($DB->get_records('local_aiintegration_confirm'));
        $this->assertStringNotContainsString('Mitosis-2031', $dump);
        $listed = $this->call_tool($this->teacher, 'moodle_list_enrolment_methods', ['course_id' => $this->id]);
        $this->assertStringNotContainsString('Mitosis-2031', json_encode($listed));
        // A real person can now enrol with the key, through Moodle's own code.
        $newcomer = $this->getDataGenerator()->create_user();
        $this->setUser($newcomer);
        $plugin = enrol_get_plugin('self');
        $this->assertTrue($plugin->can_self_enrol($instance, true));
        $plugin->enrol_self($instance, (object) ['enrolpassword' => 'Mitosis-2031!']);
        $this->assertTrue(is_enrolled(\context_course::instance($this->id), $newcomer));
        $this->setUser(null);

        // Switching it off is previewed and says who loses access.
        $switch = ['method_id' => $result['method_id'], 'enabled' => false];
        [$preview, $done] = $this->write_confirmed($this->teacher, 'moodle_set_enrolment_method_status', $switch);
        $this->assertSame(1, $preview['users_enrolled_through_it']);
        $this->assertFalse($done['enabled']);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $DB->get_field('enrol', 'status', ['id' => $result['method_id']]));
        $this->refused('nothing_to_change', $this->teacher, 'moodle_set_enrolment_method_status', $switch);
        // Nobody switches off the method they are enrolled through themselves.
        assign_capability(
            'enrol/manual:config',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'editingteacher']),
            \context_course::instance($this->id)->id
        );
        $this->refused(
            'would_lock_yourself_out',
            $this->teacher,
            'moodle_set_enrolment_method_status',
            ['method_id' => $manual['id'], 'enabled' => false]
        );
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        foreach ([$manual['id'], 99999999] as $methodid) {
            $this->refused(
                'method_not_accessible',
                $token,
                'moodle_set_enrolment_method_status',
                ['method_id' => $methodid, 'enabled' => false]
            );
        }
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $DB->get_field('enrol', 'status', ['id' => $manual['id']]));
    }

    public function test_badges(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/badgeslib.php');

        $CFG->enablebadges = 1;
        $CFG->badges_allowcoursebadges = 1;
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_badges');
        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $make = function (string $name, int $status, bool $manual) use ($generator, $teacherrole) {
            $badge = $generator->create_badge(['name' => $name, 'type' => BADGE_TYPE_COURSE, 'courseid' => $this->id,
                'status' => BADGE_STATUS_INACTIVE]);
            if ($manual) {
                // The generator adds "manual issue by role", together with the overall criterion.
                $generator->create_criteria(['badgeid' => $badge->id, 'roleid' => $teacherrole]);
            } else {
                \award_criteria::build(['badgeid' => $badge->id, 'criteriatype' => BADGE_CRITERIA_TYPE_OVERALL])
                    ->save(['agg' => BADGE_CRITERIA_AGGREGATION_ALL]);
            }
            $GLOBALS['DB']->set_field('badge', 'status', $status, ['id' => $badge->id]);
            return (int) $badge->id;
        };
        $star = $make('Lab star', BADGE_STATUS_ACTIVE, true);
        $draft = $make('Draft badge', BADGE_STATUS_INACTIVE, true);
        $auto = $make('Automatic', BADGE_STATUS_ACTIVE, false);
        $this->setUser(null);

        $listed = $this->call_tool($this->teacher, 'moodle_list_badges', ['course_id' => $this->id])['structuredContent'];
        $byname = array_column($listed['badges'], null, 'name');
        $this->assertSame([true, true, 0], [$byname['Lab star']['active'], $byname['Lab star']['awarded_by_hand'],
            $byname['Lab star']['holders']]);
        $this->assertFalse($byname['Automatic']['awarded_by_hand']);

        $learner = (int) $this->learneruser->id;
        $award = ['badge_id' => $star, 'user_id' => $learner];
        $this->refused('permission_denied', $this->learner, 'moodle_award_badge', $award);
        $sink = $this->redirectMessages();
        $confirmation = $this->preview($this->teacher, 'moodle_award_badge', $award);
        $this->assertSame(0, $DB->count_records('badge_issued'));
        $result = $this->write(
            $this->teacher,
            'moodle_award_badge',
            $award + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        // The test badge has no image, which Moodle remarks on when it issues it.
        $this->resetDebugging();
        $this->assertTrue($result['issued']);
        $this->assertTrue($DB->record_exists('badge_issued', ['badgeid' => $star, 'userid' => $learner]));
        $this->assertEquals($this->teacheruser->id, $DB->get_field('badge_manual_award', 'issuerid', ['badgeid' => $star]));
        $sink->close();

        $this->refused('already_awarded', $this->teacher, 'moodle_award_badge', $award);
        $this->refused('badge_not_active', $this->teacher, 'moodle_award_badge', ['badge_id' => $draft] + $award);
        $this->refused('badge_not_manual', $this->teacher, 'moodle_award_badge', ['badge_id' => $auto] + $award);
        $stranger = (int) $this->getDataGenerator()->create_user()->id;
        $this->refused('user_not_accessible', $this->teacher, 'moodle_award_badge', ['badge_id' => $star, 'user_id' => $stranger]);
        // A manager may award badges, but this badge names the teacher role as its issuer.
        $this->refused(
            'permission_denied',
            $this->manager,
            'moodle_award_badge',
            ['badge_id' => $star, 'user_id' => (int) $this->teacheruser->id]
        );
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        foreach ([$star, 99999999] as $badgeid) {
            $this->refused('badge_not_accessible', $token, 'moodle_award_badge', ['badge_id' => $badgeid, 'user_id' => $learner]);
        }
        $this->assertSame(1, $DB->count_records('badge_issued'));

        $CFG->enablebadges = 0;
        $this->refused('badges_disabled', $this->teacher, 'moodle_list_badges', ['course_id' => $this->id]);
    }

    public function test_gradebook_structure_and_course_format(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');

        $category = $this->write($this->teacher, 'moodle_create_grade_category', ['course_id' => $this->id, 'name' => 'Homework']);
        $stored = \grade_category::fetch(['id' => $category['category_id']]);
        $this->assertSame('Homework', $stored->fullname);
        $this->assertEquals(\grade_category::fetch_course_category($this->id)->id, $stored->parent);
        $this->assertEquals($category['total_grade_item_id'], $stored->load_grade_item()->id);
        $this->refused('category_exists', $this->teacher, 'moodle_create_grade_category', ['course_id' => $this->id,
            'name' => 'Homework']);

        $item = $this->write($this->teacher, 'moodle_create_grade_item', ['course_id' => $this->id, 'name' => 'Oral exam',
            'max_grade' => 20, 'category_id' => $category['category_id']]);
        $stored = \grade_item::fetch(['id' => $item['grade_item_id']]);
        $this->assertSame(['manual', 'Oral exam'], [$stored->itemtype, $stored->itemname]);
        $this->assertEquals([20, $category['category_id']], [$stored->grademax, $stored->categoryid]);
        // It can be graded with the existing tool, and the gradebook lists it.
        [, $graded] = $this->write_confirmed($this->teacher, 'moodle_update_grade', ['course_id' => $this->id,
            'grade_item_id' => $item['grade_item_id'], 'user_id' => (int) $this->learneruser->id, 'grade' => 17]);
        $this->assertEquals(17, $graded['grade']);
        $items = $this->call_tool($this->teacher, 'moodle_list_grade_items', ['course_id' => $this->id])['structuredContent'];
        $this->assertContains('Oral exam', array_column($items['grade_items'], 'name'));

        $foreign = \grade_category::fetch_course_category($this->getDataGenerator()->create_course()->id);
        $this->refused(
            'category_not_accessible',
            $this->teacher,
            'moodle_create_grade_item',
            ['course_id' => $this->id, 'name' => 'Bad', 'category_id' => (int) $foreign->id]
        );
        $this->refused('permission_denied', $this->learner, 'moodle_create_grade_item', ['course_id' => $this->id,
            'name' => 'Bad']);
        $this->refused('permission_denied', $this->learner, 'moodle_create_grade_category', ['course_id' => $this->id,
            'name' => 'Bad']);
        $this->assertSame(1, $DB->count_records('grade_items', ['courseid' => $this->id, 'itemtype' => 'manual']));

        // Course format.
        $this->assertSame('topics', $DB->get_field('course', 'format', ['id' => $this->id]));
        $this->write($this->teacher, 'moodle_update_course', ['course_id' => $this->id, 'format' => 'weeks']);
        $this->assertSame('weeks', $DB->get_field('course', 'format', ['id' => $this->id]));
        $this->assertSame('Biology 101', $DB->get_field('course', 'fullname', ['id' => $this->id]));
    }
}
