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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\search_users::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\enrol_user::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\unenrol_user::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_group::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_group::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_group::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\set_group_members::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\post_forum_discussion::class)]
/**
 * Tests for the tools that enrol users, manage groups and post to forums.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\search_users
 * @covers     \local_aiintegration\tools\core\enrol_user
 * @covers     \local_aiintegration\tools\core\unenrol_user
 * @covers     \local_aiintegration\tools\core\create_group
 * @covers     \local_aiintegration\tools\core\update_group
 * @covers     \local_aiintegration\tools\core\delete_group
 * @covers     \local_aiintegration\tools\core\set_group_members
 * @covers     \local_aiintegration\tools\core\post_forum_discussion
 */
final class write_users_test extends mcp_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Its id. */
    private int $id;

    /** @var \stdClass The editing teacher. */
    private \stdClass $teacheruser;

    /** @var string Read and write token of the editing teacher. */
    private string $teacher;

    /** @var string Read and write token of a user who is only a student in the course. */
    private string $learner;

    /** @var \stdClass A user not enrolled anywhere. */
    private \stdClass $outsider;

    protected function setUp(): void {
        parent::setUp();
        $generator = $this->getDataGenerator();
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$learner] = $this->create_teacher();
        $generator->enrol_user($learner->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($learner, manager::SCOPE_WRITE);
        $this->outsider = $generator->create_user(['firstname' => 'Olivia', 'lastname' => 'Outsider',
            'email' => 'olivia@example.com']);
    }

    public function test_search_users(): void {
        $generator = $this->getDataGenerator();
        $enrolled = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Oliver', 'lastname' => 'Inside']);
        $generator->create_user(['firstname' => 'Olga', 'lastname' => 'Gone', 'suspended' => 1]);

        $data = $this->call_tool($this->teacher, 'moodle_search_users', ['course_id' => $this->id, 'query' => 'oli']);
        $users = array_column($data['structuredContent']['users'], null, 'full_name');
        $this->assertSame(['Oliver Inside', 'Olivia Outsider'], array_keys($users));
        $this->assertTrue($users['Oliver Inside']['enrolled']);
        $this->assertFalse($users['Olivia Outsider']['enrolled']);
        $this->assertSame((int) $this->outsider->id, $users['Olivia Outsider']['id']);
        $this->assertSame('olivia@example.com', $users['Olivia Outsider']['email']);
        $this->assertFalse($data['structuredContent']['more']);

        // Searching by email works for those who may see email addresses.
        $data = $this->call_tool($this->teacher, 'moodle_search_users', ['course_id' => $this->id, 'query' => 'olivia@exam']);
        $this->assertCount(1, $data['structuredContent']['users']);
        $data = $this->call_tool($this->teacher, 'moodle_search_users', ['course_id' => $this->id, 'query' => 'ol', 'limit' => 1]);
        $this->assertCount(1, $data['structuredContent']['users']);
        $this->assertTrue($data['structuredContent']['more']);

        // Students cannot search the user list.
        $this->refused('permission_denied', $this->learner, 'moodle_search_users', ['course_id' => $this->id, 'query' => 'oli']);
        $this->assertNotNull($enrolled);
    }

    public function test_enrol_and_unenrol(): void {
        global $DB;

        $context = \context_course::instance($this->id);
        $userid = (int) $this->outsider->id;
        $arguments = ['course_id' => $this->id, 'user_id' => $userid];

        // Enrolling is sensitive: preview first.
        $confirmation = $this->preview($this->teacher, 'moodle_enrol_user', $arguments);
        $this->assertFalse(is_enrolled($context, $userid));
        $this->assertStringContainsString('Olivia Outsider', $confirmation['preview']['action']);
        $result = $this->write(
            $this->teacher,
            'moodle_enrol_user',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(['student'], $result['roles']);
        $this->assertFalse($result['was_already_enrolled']);
        $this->assertTrue(is_enrolled($context, $userid, '', true));

        // Suspending an existing enrolment keeps the user's data and blocks access.
        [, $result] = $this->write_confirmed($this->teacher, 'moodle_enrol_user', $arguments + ['suspended' => true]);
        $this->assertTrue($result['suspended']);
        $this->assertTrue($result['was_already_enrolled']);
        $this->assertFalse(is_enrolled($context, $userid, '', true));
        $this->assertTrue(is_enrolled($context, $userid));

        // A teacher cannot hand out roles they may not assign.
        $third = $this->getDataGenerator()->create_user();
        foreach (['manager', 'editingteacher', 'nonexistent'] as $role) {
            $message = $this->refused(
                'role_not_assignable',
                $this->teacher,
                'moodle_enrol_user',
                ['course_id' => $this->id, 'user_id' => (int) $third->id, 'role' => $role]
            );
            $this->assertStringContainsString('student', $message);
        }
        [, $result] = $this->write_confirmed(
            $this->teacher,
            'moodle_enrol_user',
            ['course_id' => $this->id, 'user_id' => (int) $third->id, 'role' => 'teacher', 'end_date' => '2035-01-01']
        );
        $this->assertSame(['teacher'], $result['roles']);
        $this->assertEquals(
            strtotime('2035-01-01T00:00:00Z'),
            $DB->get_field_sql('SELECT ue.timeend FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                 WHERE e.courseid = ? AND ue.userid = ?', [$this->id, $third->id])
        );

        $this->refused('user_not_found', $this->teacher, 'moodle_enrol_user', ['course_id' => $this->id, 'user_id' => 99999999]);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_enrol_user', $arguments + ['end_date' => '2020-01-01']);
        $fourth = $this->getDataGenerator()->create_user();
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_enrol_user',
            ['course_id' => $this->id, 'user_id' => (int) $fourth->id]
        );
        $this->assertFalse(is_enrolled($context, $fourth->id));

        // Unenrolling, also after confirmation.
        $confirmation = $this->preview($this->teacher, 'moodle_unenrol_user', $arguments);
        $this->assertTrue(is_enrolled($context, $userid));
        $result = $this->write(
            $this->teacher,
            'moodle_unenrol_user',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertFalse($result['still_enrolled_by_other_methods']);
        $this->assertFalse(is_enrolled($context, $userid));
        $this->refused('not_manually_enrolled', $this->teacher, 'moodle_unenrol_user', $arguments);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_unenrol_user',
            ['course_id' => $this->id, 'user_id' => (int) $this->teacheruser->id]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_unenrol_user',
            ['course_id' => $this->id, 'user_id' => (int) $third->id]
        );
        $this->assertTrue(is_enrolled($context, $third->id));

        // Courses without manual enrolment cannot be changed this way.
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $this->id, 'enrol' => 'manual']);
        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id);
        [, $managertoken] = $this->create_token($manager, manager::SCOPE_WRITE);
        $this->refused(
            'manual_enrolment_unavailable',
            $managertoken,
            'moodle_enrol_user',
            ['course_id' => $this->id, 'user_id' => (int) $fourth->id]
        );
    }

    public function test_groups(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $anna = $generator->create_and_enrol($this->course, 'student');
        $ben = $generator->create_and_enrol($this->course, 'student');

        $group = $this->write(
            $this->teacher,
            'moodle_create_group',
            ['course_id' => $this->id, 'name' => 'Lab <b>A</b>', 'description' => 'Monday *lab*']
        )['group'];
        $this->assertSame('Lab A', $group['name']);
        $this->assertStringContainsString('<em>lab</em>', $DB->get_field('groups', 'description', ['id' => $group['id']]));
        $this->refused('group_name_taken', $this->teacher, 'moodle_create_group', ['course_id' => $this->id, 'name' => 'Lab A']);
        $this->refused('permission_denied', $this->learner, 'moodle_create_group', ['course_id' => $this->id, 'name' => 'Mine']);

        $renamed = $this->write($this->teacher, 'moodle_update_group', ['group_id' => $group['id'], 'name' => 'Lab B'])['group'];
        $this->assertSame('Lab B', $renamed['name']);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_group', ['group_id' => $group['id']]);
        $this->refused('permission_denied', $this->learner, 'moodle_update_group', ['group_id' => $group['id'],
            'name' => 'Hacked']);

        // Members: partial success is reported per user.
        $result = $this->write($this->teacher, 'moodle_set_group_members', ['group_id' => $group['id'],
            'add_user_ids' => [(int) $anna->id, (int) $ben->id, (int) $this->outsider->id, 99999999]]);
        $this->assertEqualsCanonicalizing([(int) $anna->id, (int) $ben->id], $result['added']);
        $this->assertSame([(int) $this->outsider->id, 99999999], array_column($result['unchanged'], 'user_id'));
        $this->assertSame(2, $result['member_count']);
        $result = $this->write($this->teacher, 'moodle_set_group_members', ['group_id' => $group['id'],
            'add_user_ids' => [(int) $anna->id], 'remove_user_ids' => [(int) $ben->id, (int) $this->outsider->id]]);
        $this->assertSame([], $result['added']);
        $this->assertSame([(int) $ben->id], $result['removed']);
        $this->assertCount(2, $result['unchanged']);
        $this->assertSame(1, $result['member_count']);
        $this->assertTrue(groups_is_member($group['id'], $anna->id));
        $this->assertFalse(groups_is_member($group['id'], $ben->id));

        $this->refused('invalid_arguments', $this->teacher, 'moodle_set_group_members', ['group_id' => $group['id']]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_set_group_members',
            ['group_id' => $group['id'], 'add_user_ids' => [5], 'remove_user_ids' => [5]]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_set_group_members',
            ['group_id' => $group['id'], 'add_user_ids' => [(int) $ben->id]]
        );

        // Groups of other courses are out of reach and indistinguishable from missing ones.
        $foreign = $generator->create_group(['courseid' => $generator->create_course()->id]);
        foreach ([$foreign->id, 99999999] as $groupid) {
            $this->refused(
                'group_not_accessible',
                $this->teacher,
                'moodle_set_group_members',
                ['group_id' => (int) $groupid, 'add_user_ids' => [(int) $anna->id]]
            );
            $this->refused('group_not_accessible', $this->teacher, 'moodle_delete_group', ['group_id' => (int) $groupid]);
        }

        // Deleting needs confirmation.
        $confirmation = $this->preview($this->teacher, 'moodle_delete_group', ['group_id' => $group['id']]);
        $this->assertSame(1, $confirmation['preview']['members']);
        $this->assertTrue($DB->record_exists('groups', ['id' => $group['id']]));
        $this->refused('permission_denied', $this->learner, 'moodle_delete_group', ['group_id' => $group['id']]);
        $this->write(
            $this->teacher,
            'moodle_delete_group',
            ['group_id' => $group['id'], 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertFalse($DB->record_exists('groups', ['id' => $group['id']]));
        $this->assertTrue($DB->record_exists('groups', ['id' => $foreign->id]));
    }

    public function test_post_forum_discussion_and_announcement(): void {
        global $DB;

        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->id, 'name' => 'Questions']);
        $arguments = ['forum_cmid' => (int) $forum->cmid, 'subject' => 'Exam <b>date</b>',
            'message' => "The exam is on **Friday**.<script>alert(1)</script>"];

        // Posting notifies people, so it always needs confirmation.
        $confirmation = $this->preview($this->teacher, 'moodle_post_forum_discussion', $arguments);
        $this->assertSame(0, $DB->count_records('forum_discussions'));
        $this->assertStringContainsString('Exam date', $confirmation['preview']['action']);
        $this->assertStringContainsString('The exam is on Friday .', $confirmation['preview']['message_preview']);
        $this->assertStringContainsString('emailed', $confirmation['preview']['recipients']);

        $result = $this->write(
            $this->teacher,
            'moodle_post_forum_discussion',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $discussion = $DB->get_record('forum_discussions', ['id' => $result['discussion_id']], '*', MUST_EXIST);
        $this->assertSame('Exam date', $discussion->name);
        $this->assertEquals($this->teacheruser->id, $discussion->userid);
        $post = $DB->get_record('forum_posts', ['id' => $discussion->firstpost], '*', MUST_EXIST);
        $this->assertStringContainsString('<strong>Friday</strong>', $post->message);
        $this->assertStringNotContainsString('script', $post->message);
        $this->assertStringContainsString('/mod/forum/discuss.php?d=' . $discussion->id, $result['url']);
        // A confirmation cannot be replayed to post twice.
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_post_forum_discussion',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(1, $DB->count_records('forum_discussions'));

        // Students may start discussions in an ordinary forum, as themselves.
        [, $result] = $this->write_confirmed(
            $this->learner,
            'moodle_post_forum_discussion',
            ['forum_cmid' => (int) $forum->cmid, 'subject' => 'Question', 'message' => 'Is it open book?']
        );
        $this->assertNotEquals(
            $this->teacheruser->id,
            $DB->get_field('forum_discussions', 'userid', ['id' => $result['discussion_id']])
        );

        // Announcements: teachers yes, students no.
        $news = ['course_id' => $this->id, 'subject' => 'Welcome', 'message' => 'Hello everyone'];
        [$preview, $result] = $this->write_confirmed($this->teacher, 'moodle_post_forum_discussion', $news);
        $this->assertStringContainsString('announcement', $preview['action']);
        $newsforum = $DB->get_record('forum', ['course' => $this->id, 'type' => 'news'], '*', MUST_EXIST);
        $this->assertEquals($newsforum->id, $DB->get_field('forum_discussions', 'forum', ['id' => $result['discussion_id']]));
        $this->refused('permission_denied', $this->learner, 'moodle_post_forum_discussion', $news);

        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_post_forum_discussion',
            ['forum_cmid' => (int) $page->cmid, 'subject' => 'x', 'message' => 'y']
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_post_forum_discussion', ['subject' => 'x', 'message' => 'y']);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_post_forum_discussion',
            ['forum_cmid' => (int) $forum->cmid, 'course_id' => $this->id, 'subject' => 'x', 'message' => 'y']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_post_forum_discussion',
            ['forum_cmid' => (int) $forum->cmid, 'subject' => 'x', 'message' => '<script>only</script>', 'message_format' => 'html']
        );
        $other = $this->getDataGenerator()->create_module('forum', ['course' => $this->getDataGenerator()->create_course()->id]);
        $this->refused(
            'activity_not_accessible',
            $this->teacher,
            'moodle_post_forum_discussion',
            ['forum_cmid' => (int) $other->cmid, 'subject' => 'x', 'message' => 'y']
        );
        $this->assertSame(3, $DB->count_records('forum_discussions'));
    }
}
