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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_forum_discussions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_forum_discussion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\reply_forum_post::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\send_message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_course_files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_file_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\forums::class)]
/**
 * Tests for reading and replying in forums, personal messages, and course files.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\list_forum_discussions
 * @covers     \local_aiintegration\tools\core\get_forum_discussion
 * @covers     \local_aiintegration\tools\core\reply_forum_post
 * @covers     \local_aiintegration\tools\core\send_message
 * @covers     \local_aiintegration\tools\core\list_course_files
 * @covers     \local_aiintegration\tools\core\get_file_text
 * @covers     \local_aiintegration\tools\forums
 */
final class communication_test extends mcp_testcase {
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

    /** @var string Read and write token of a teacher of another course. */
    private string $outsider;

    protected function setUp(): void {
        parent::setUp();
        $generator = $this->getDataGenerator();
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$this->learneruser] = $this->create_teacher();
        $generator->enrol_user($this->learneruser->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser, manager::SCOPE_WRITE);
        [$outsider] = $this->create_teacher();
        [, $this->outsider] = $this->create_token($outsider, manager::SCOPE_WRITE);
    }

    public function test_forum_reading_and_replying(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $generator->create_module('forum', ['course' => $this->id, 'name' => 'Questions']);
        $discussion = $forumgenerator->create_discussion(['course' => $this->id, 'forum' => $forum->id,
            'userid' => $this->teacheruser->id, 'name' => 'Exam <b>date</b>', 'message' => '<p>The exam is on <i>Friday</i>.</p>']);
        $reply = $forumgenerator->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
            'userid' => $this->learneruser->id, 'message' => 'Which room?']);
        $forumgenerator->create_discussion(['course' => $this->id, 'forum' => $forum->id, 'userid' => $this->teacheruser->id,
            'name' => 'Older topic', 'timemodified' => time() - DAYSECS]);
        $cmid = (int) $forum->cmid;

        $data = $this->call_tool($this->learner, 'moodle_list_forum_discussions', ['forum_cmid' => $cmid])['structuredContent'];
        $this->assertSame('Questions', $data['forum']['name']);
        $this->assertSame(['Exam date', 'Older topic'], array_column($data['discussions'], 'subject'));
        $this->assertSame(1, $data['discussions'][0]['replies']);
        $this->assertSame(2, $data['total']);
        $page = $this->call_tool(
            $this->learner,
            'moodle_list_forum_discussions',
            ['forum_cmid' => $cmid, 'limit' => 1, 'offset' => 1]
        )['structuredContent'];
        $this->assertSame(['Older topic'], array_column($page['discussions'], 'subject'));

        $data = $this->call_tool(
            $this->learner,
            'moodle_get_forum_discussion',
            ['discussion_id' => (int) $discussion->id]
        )['structuredContent'];
        $this->assertSame('Exam date', $data['discussion']['subject']);
        $this->assertSame(['The exam is on Friday.', 'Which room?'], array_column($data['posts'], 'message'));
        $this->assertNull($data['posts'][0]['reply_to']);
        $this->assertSame((int) $discussion->firstpost, $data['posts'][1]['reply_to']);
        $this->assertSame(fullname($this->learneruser), $data['posts'][1]['author']);

        // Replying is previewed, then posted in the caller's name.
        $arguments = ['post_id' => (int) $reply->id, 'message' => 'Room **12**.<script>x</script>'];
        $confirmation = $this->preview($this->teacher, 'moodle_reply_forum_post', $arguments);
        $this->assertSame(3, $DB->count_records('forum_posts'));
        $this->assertStringContainsString('Room 12', $confirmation['preview']['message_preview']);
        $result = $this->write(
            $this->teacher,
            'moodle_reply_forum_post',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $post = $DB->get_record('forum_posts', ['id' => $result['post_id']], '*', MUST_EXIST);
        $this->assertEquals($this->teacheruser->id, $post->userid);
        $this->assertEquals($reply->id, $post->parent);
        $this->assertStringContainsString('<strong>12</strong>', $post->message);
        $this->assertStringNotContainsString('script', $post->message);
        $this->assertStringStartsWith('Re: ', $post->subject);

        // People outside the course get the same answer as for things that do not exist.
        $this->refused('activity_not_accessible', $this->outsider, 'moodle_list_forum_discussions', ['forum_cmid' => $cmid]);
        foreach ([(int) $discussion->id, 99999999] as $discussionid) {
            $this->refused(
                'discussion_not_accessible',
                $this->outsider,
                'moodle_get_forum_discussion',
                ['discussion_id' => $discussionid]
            );
        }
        foreach ([(int) $reply->id, 99999999] as $postid) {
            $this->refused(
                'post_not_accessible',
                $this->outsider,
                'moodle_reply_forum_post',
                ['post_id' => $postid, 'message' => 'Spam']
            );
        }
        $this->assertSame(4, $DB->count_records('forum_posts'));

        // The announcements forum by course id; students read it but cannot reply there.
        $news = forum_get_course_forum($this->id, 'news');
        $announcement = $forumgenerator->create_discussion(['course' => $this->id, 'forum' => $news->id,
            'userid' => $this->teacheruser->id, 'name' => 'Welcome']);
        $data = $this->call_tool($this->learner, 'moodle_list_forum_discussions', ['course_id' => $this->id])['structuredContent'];
        $this->assertSame('news', $data['forum']['type']);
        $this->assertSame(['Welcome'], array_column($data['discussions'], 'subject'));
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_reply_forum_post',
            ['post_id' => (int) $announcement->firstpost, 'message' => 'Thanks']
        );
        $this->refused('invalid_arguments', $this->learner, 'moodle_list_forum_discussions', []);

        // In a question-and-answer forum a student does not see other answers before answering.
        $qanda = $generator->create_module('forum', ['course' => $this->id, 'type' => 'qanda']);
        $question = $forumgenerator->create_discussion(['course' => $this->id, 'forum' => $qanda->id,
            'userid' => $this->teacheruser->id, 'name' => 'Why?']);
        $other = $generator->create_and_enrol($this->course, 'student');
        $forumgenerator->create_post(['discussion' => $question->id, 'parent' => $question->firstpost, 'userid' => $other->id,
            'message' => 'Secret answer', 'created' => time() - HOURSECS]);
        $seen = $this->call_tool($this->learner, 'moodle_get_forum_discussion', ['discussion_id' => (int) $question->id]);
        $this->assertStringNotContainsString('Secret answer', json_encode($seen['structuredContent']));
        $seen = $this->call_tool($this->teacher, 'moodle_get_forum_discussion', ['discussion_id' => (int) $question->id]);
        $this->assertStringContainsString('Secret answer', json_encode($seen['structuredContent']));
    }

    public function test_send_message(): void {
        global $CFG, $DB;

        $CFG->messaging = 1;
        $recipient = (int) $this->learneruser->id;
        $arguments = ['user_id' => $recipient, 'message' => 'Please see me <b>after</b> class.'];
        $sink = $this->redirectMessages();

        $confirmation = $this->preview($this->teacher, 'moodle_send_message', $arguments);
        $this->assertStringContainsString(fullname($this->learneruser), $confirmation['preview']['action']);
        $this->assertSame('Please see me after class.', $confirmation['preview']['message']);
        $this->assertCount(0, $sink->get_messages());

        $result = $this->write(
            $this->teacher,
            'moodle_send_message',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertGreaterThan(0, $result['message_id']);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->teacheruser->id, $messages[0]->useridfrom);
        $this->assertEquals($recipient, $messages[0]->useridto);
        $this->assertStringContainsString('Please see me after class.', $messages[0]->fullmessage);
        // A confirmation sends one message, not two.
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_send_message',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertCount(1, $sink->get_messages());

        // Nobody to message: oneself, missing users, and people Moodle does not let the sender message.
        $stranger = $this->getDataGenerator()->create_user();
        set_user_preference('message_blocknoncontacts', \core_message\api::MESSAGE_PRIVACY_ONLYCONTACTS, $stranger->id);
        $messages = [];
        foreach ([(int) $this->teacheruser->id, 99999999, (int) $stranger->id] as $userid) {
            $messages[] = str_replace((string) $userid, 'N', $this->refused(
                'cannot_message_user',
                $this->teacher,
                'moodle_send_message',
                ['user_id' => $userid, 'message' => 'Hi']
            ));
        }
        $this->assertCount(1, array_unique($messages));
        $this->refused('invalid_arguments', $this->teacher, 'moodle_send_message', ['user_id' => $recipient, 'message' => '  ']);

        $CFG->messaging = 0;
        $this->refused('messaging_disabled', $this->teacher, 'moodle_send_message', $arguments);
        $this->assertCount(1, $sink->get_messages());
    }

    public function test_course_files(): void {
        $generator = $this->getDataGenerator();
        $this->setUser($this->teacheruser);
        $generator->create_module('resource', ['course' => $this->id, 'name' => 'Syllabus', 'defaultfilename' => 'syllabus.txt']);
        $hidden = $generator->create_module('resource', ['course' => $this->id, 'name' => 'Answer key',
            'defaultfilename' => 'answers.txt', 'visible' => 0]);
        $folder = $generator->create_module('folder', ['course' => $this->id, 'name' => 'Handouts']);
        $fs = get_file_storage();
        $record = ['contextid' => \context_module::instance($folder->cmid)->id, 'component' => 'mod_folder',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/week1/'];
        $fs->create_file_from_string($record + ['filename' => 'notes.md'], "# Week 1\nCells");
        $fs->create_file_from_string($record + ['filename' => 'slides.pdf'], '%PDF-1.4 binary');
        $fs->create_file_from_string(['filepath' => '/', 'filename' => 'big.txt'] + $record, str_repeat('x', 200000));
        $this->setUser(null);

        $data = $this->call_tool($this->teacher, 'moodle_list_course_files', ['course_id' => $this->id])['structuredContent'];
        $names = array_column($data['files'], 'file_name');
        $this->assertEqualsCanonicalizing(['syllabus.txt', 'answers.txt', 'big.txt', 'week1/notes.md', 'week1/slides.pdf'], $names);
        $byname = array_column($data['files'], null, 'file_name');
        $this->assertSame('folder', $byname['week1/notes.md']['resource_type']);
        $this->assertSame('Handouts', $byname['week1/notes.md']['resource_name']);
        $this->assertSame(14, $byname['week1/notes.md']['size']);
        $filtered = $this->call_tool(
            $this->teacher,
            'moodle_list_course_files',
            ['course_id' => $this->id, 'name_contains' => 'NOTES']
        )['structuredContent'];
        $this->assertSame(['week1/notes.md'], array_column($filtered['files'], 'file_name'));

        // The student does not see the hidden resource or its file.
        $data = $this->call_tool($this->learner, 'moodle_list_course_files', ['course_id' => $this->id])['structuredContent'];
        $this->assertNotContains('answers.txt', array_column($data['files'], 'file_name'));
        $this->refused(
            'activity_not_accessible',
            $this->learner,
            'moodle_get_file_text',
            ['cmid' => (int) $hidden->cmid, 'file_name' => 'answers.txt']
        );
        $this->refused('course_not_accessible', $this->outsider, 'moodle_list_course_files', ['course_id' => $this->id]);

        // Reading text, and what is not returned as text.
        $file = $this->call_tool(
            $this->learner,
            'moodle_get_file_text',
            ['cmid' => (int) $folder->cmid, 'file_name' => 'week1/notes.md']
        )['structuredContent'];
        $this->assertSame("# Week 1\nCells", $file['text']);
        $this->assertNull($file['reason']);
        $pdf = $this->call_tool(
            $this->learner,
            'moodle_get_file_text',
            ['cmid' => (int) $folder->cmid, 'file_name' => 'week1/slides.pdf']
        )['structuredContent'];
        $this->assertNull($pdf['text']);
        $this->assertNotEmpty($pdf['reason']);
        $big = $this->call_tool(
            $this->learner,
            'moodle_get_file_text',
            ['cmid' => (int) $folder->cmid, 'file_name' => 'big.txt']
        )['structuredContent'];
        $this->assertNull($big['text']);
        $this->assertSame(200000, $big['size']);

        // The file name is only ever matched against the files of that resource.
        foreach (['../../config.php', '/etc/passwd', 'week1/../week1/notes.md', 'nothere.txt'] as $name) {
            $this->refused(
                'file_not_found',
                $this->teacher,
                'moodle_get_file_text',
                ['cmid' => (int) $folder->cmid, 'file_name' => $name]
            );
        }
        $page = $generator->create_module('page', ['course' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_get_file_text',
            ['cmid' => (int) $page->cmid, 'file_name' => 'x.txt']
        );
    }
}
