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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\move_activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\content::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\execution\confirmation::class)]
/**
 * Tests for the tools that create, change, move and delete activities.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\create_activity
 * @covers     \local_aiintegration\tools\core\update_activity
 * @covers     \local_aiintegration\tools\core\delete_activity
 * @covers     \local_aiintegration\tools\core\move_activity
 * @covers     \local_aiintegration\tools\content
 * @covers     \local_aiintegration\execution\confirmation
 */
final class write_activity_test extends mcp_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Its id. */
    private int $id;

    /** @var string Read and write token of the editing teacher. */
    private string $teacher;

    /** @var string Read and write token of a user who is only a student in the course. */
    private string $learner;

    /** @var string Read-only token of the editing teacher. */
    private string $readonly;

    protected function setUp(): void {
        parent::setUp();
        [$teacher, $this->course] = $this->create_teacher(['fullname' => 'Biology 101', 'numsections' => 3]);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($teacher, manager::SCOPE_WRITE);
        [, $this->readonly] = $this->create_token($teacher, manager::SCOPE_READ);
        [$learner] = $this->create_teacher();
        $this->getDataGenerator()->enrol_user($learner->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($learner, manager::SCOPE_WRITE);
    }

    /**
     * Number of activities in the course, including ones being deleted.
     *
     * @return int
     */
    private function module_count(): int {
        global $DB;
        return $DB->count_records('course_modules', ['course' => $this->id]);
    }

    public function test_create_page(): void {
        global $DB;

        $activity = $this->write($this->teacher, 'moodle_create_page', [
            'course_id' => $this->id, 'section_number' => 2, 'name' => '  Welcome <b>all</b> ',
            'description' => 'Read *first*.',
            'content' => "# Hello\n\nSome **bold** text.<script>alert(1)</script><img src=x onerror=alert(2)>",
        ])['activity'];
        $this->assertSame('page', $activity['type']);
        $this->assertSame('Welcome all', $activity['name']);
        $this->assertSame(2, $activity['section_number']);
        $this->assertTrue($activity['visible']);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $activity['cmid'], $activity['url']);

        // The page really exists in Moodle, with the Markdown converted and the dangerous markup removed.
        $cm = get_fast_modinfo($this->id)->get_cm($activity['cmid']);
        $page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertStringContainsString('<h1>Hello</h1>', $page->content);
        $this->assertStringContainsString('<strong>bold</strong>', $page->content);
        $this->assertStringNotContainsString('script', $page->content);
        $this->assertStringNotContainsString('onerror', $page->content);
        $this->assertEquals(FORMAT_HTML, $page->contentformat);
        $this->assertStringContainsString('<em>first</em>', $page->intro);

        // It shows up through the read tools.
        $contents = $this->call_tool($this->teacher, 'moodle_get_course_contents', ['course_id' => $this->id]);
        $this->assertSame([$activity['cmid']], array_column($contents['structuredContent']['sections'][2]['activities'], 'cmid'));

        // The call is audited with its target, without the content.
        $rows = $this->audit(['toolname' => 'moodle_create_page']);
        $this->assertSame('success', $rows[0]->status);
        $this->assertSame('write', $rows[0]->opclass);
        $this->assertEquals($this->id, $rows[0]->courseid);
        $this->assertEquals($activity['cmid'], $rows[0]->objectid);
        $this->assertStringNotContainsString('Hello', $rows[0]->argsummary);
    }

    public function test_create_the_other_types(): void {
        global $DB;

        $url = $this->write(
            $this->teacher,
            'moodle_create_url',
            ['course_id' => $this->id, 'name' => 'Moodle', 'url' => 'https://moodle.org/']
        )['activity'];
        $this->assertSame('https://moodle.org/', $DB->get_field(
            'url',
            'externalurl',
            ['id' => get_fast_modinfo($this->id)->get_cm($url['cmid'])->instance]
        ));

        $label = $this->write(
            $this->teacher,
            'moodle_create_label',
            ['course_id' => $this->id, 'section_number' => 1, 'text' => 'Week one <u>starts</u> here', 'text_format' => 'html',
            'visible' => false]
        )['activity'];
        $this->assertSame('label', $label['type']);
        $this->assertFalse($label['visible']);
        $this->assertNull($label['url']);
        $this->assertStringContainsString('Week one <u>starts</u> here', $DB->get_field(
            'label',
            'intro',
            ['id' => get_fast_modinfo($this->id)->get_cm($label['cmid'])->instance]
        ));

        $forum = $this->write($this->teacher, 'moodle_create_forum', ['course_id' => $this->id, 'name' => 'Questions',
            'forum_type' => 'qanda', 'subscription' => 'auto'])['activity'];
        $record = $DB->get_record('forum', ['id' => get_fast_modinfo($this->id)->get_cm($forum['cmid'])->instance]);
        $this->assertSame('qanda', $record->type);
        $this->assertEquals(2, $record->forcesubscribe);

        $assignment = $this->write($this->teacher, 'moodle_create_assignment', ['course_id' => $this->id, 'name' => 'Essay',
            'description' => 'Write 500 words.', 'due_date' => '2028-03-01T23:59:00Z', 'open_date' => '2028-02-01',
            'max_grade' => 50, 'file_submissions' => true, 'max_files' => 3, 'online_text' => false])['activity'];
        $cm = get_fast_modinfo($this->id)->get_cm($assignment['cmid']);
        $record = $DB->get_record('assign', ['id' => $cm->instance]);
        $this->assertEquals(strtotime('2028-03-01T23:59:00Z'), $record->duedate);
        $this->assertEquals(strtotime('2028-02-01T00:00:00Z'), $record->allowsubmissionsfromdate);
        $this->assertEquals(50, $record->grade);
        $config = fn(string $plugin, string $name) => $DB->get_field(
            'assign_plugin_config',
            'value',
            ['assignment' => $record->id, 'plugin' => $plugin, 'subtype' => 'assignsubmission', 'name' => $name]
        );
        $this->assertEquals(1, $config('file', 'enabled'));
        $this->assertEquals(3, $config('file', 'maxfilesubmissions'));
        $this->assertEquals(0, $config('onlinetext', 'enabled'));
        // A grade item was created by Moodle, as for any assignment.
        $this->assertTrue($DB->record_exists('grade_items', ['itemmodule' => 'assign', 'iteminstance' => $record->id]));

        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_url',
            ['course_id' => $this->id, 'name' => 'Bad', 'url' => 'javascript:alert(1)']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_assignment',
            ['course_id' => $this->id, 'name' => 'Bad', 'due_date' => '2028-01-01', 'cutoff_date' => '2027-01-01']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_assignment',
            ['course_id' => $this->id, 'name' => 'Bad', 'due_date' => 'next friday']
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_page', ['course_id' => $this->id, 'name' => 'Empty']);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_page',
            ['course_id' => $this->id, 'name' => 'Only script', 'content' => '<script>x</script>', 'content_format' => 'html']
        );
        $this->refused(
            'section_not_found',
            $this->teacher,
            'moodle_create_page',
            ['course_id' => $this->id, 'section_number' => 99, 'name' => 'Nowhere', 'content' => 'x']
        );
    }

    public function test_create_file_and_folder(): void {
        $encode = fn(string $text) => base64_encode($text);
        $file = $this->write($this->teacher, 'moodle_create_file', ['course_id' => $this->id, 'name' => 'Syllabus',
            'file' => ['name' => 'syllabus.txt', 'content_base64' => $encode('Week 1: cells')]])['activity'];
        $this->assertSame('resource', $file['type']);
        $stored = get_file_storage()->get_area_files(
            \context_module::instance($file['cmid'])->id,
            'mod_resource',
            'content',
            0,
            'filename',
            false
        );
        $this->assertCount(1, $stored);
        $this->assertSame('syllabus.txt', reset($stored)->get_filename());
        $this->assertSame('Week 1: cells', reset($stored)->get_content());

        $folder = $this->write($this->teacher, 'moodle_create_folder', ['course_id' => $this->id, 'name' => 'Handouts',
            'files' => [['name' => 'a.txt', 'content_base64' => $encode('A')], ['name' => 'b.csv',
                'content_base64' => $encode('1,2')]],
        ])['activity'];
        $stored = get_file_storage()->get_area_files(
            \context_module::instance($folder['cmid'])->id,
            'mod_folder',
            'content',
            0,
            'filename',
            false
        );
        $this->assertSame(['a.txt', 'b.csv'], array_values(array_map(fn($f) => $f->get_filename(), $stored)));

        // Replacing the files of a folder.
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $folder['cmid'],
            'settings' => ['files' => [['name' => 'c.md', 'content_base64' => $encode('# C')]]]]);
        $stored = get_file_storage()->get_area_files(
            \context_module::instance($folder['cmid'])->id,
            'mod_folder',
            'content',
            0,
            'filename',
            false
        );
        $this->assertSame(['c.md'], array_values(array_map(fn($f) => $f->get_filename(), $stored)));

        $before = $this->module_count();
        set_config('maxuploadbytes', 10, 'local_aiintegration');
        $bad = [
            ['name' => 'run.exe', 'content_base64' => $encode('MZ')],
            ['name' => 'page.php', 'content_base64' => $encode('<?php')],
            ['name' => 'noextension', 'content_base64' => $encode('x')],
            ['name' => '../../etc/passwd.txt', 'content_base64' => $encode('x')],
            ['name' => 'sub/dir.txt', 'content_base64' => $encode('x')],
            ['name' => 'ok.txt', 'content_base64' => 'not base64 !!'],
            ['name' => 'big.txt', 'content_base64' => $encode(str_repeat('x', 11))],
            ['name' => 'script.txt', 'content_base64' => $encode("#!/bin/sh\nrm -rf /\n")],
        ];
        foreach ($bad as $upload) {
            if ($upload['name'] === 'script.txt') {
                set_config('maxuploadbytes', 1000, 'local_aiintegration');
            }
            $this->refused(
                'invalid_file',
                $this->teacher,
                'moodle_create_file',
                ['course_id' => $this->id, 'name' => 'Bad', 'file' => $upload]
            );
        }
        $this->refused('invalid_file', $this->teacher, 'moodle_create_folder', ['course_id' => $this->id, 'name' => 'Twice',
            'files' => [['name' => 'a.txt', 'content_base64' => $encode('A')], ['name' => 'A.txt',
                'content_base64' => $encode('B')]]]);
        $this->assertSame($before, $this->module_count(), 'Rejected uploads must not create anything.');
    }

    public function test_only_authorised_users_can_create(): void {
        global $DB;

        $arguments = ['course_id' => $this->id, 'name' => 'Sneaky', 'content' => 'x'];
        $before = $this->module_count();

        // A student in the course, even with a read and write token.
        $this->refused('permission_denied', $this->learner, 'moodle_create_page', $arguments);
        // A teacher of another course.
        [$other] = $this->create_teacher();
        [, $othertoken] = $this->create_token($other, manager::SCOPE_WRITE);
        $this->refused('course_not_accessible', $othertoken, 'moodle_create_page', $arguments);
        // A read-only token of the teacher: the tool does not exist for it.
        $response = $this->legacy($this->readonly, 'tools/call', ['name' => 'moodle_create_page', 'arguments' => $arguments]);
        $this->assertSame('Unknown tool: moodle_create_page', $response->json['error']['message']);
        $names = array_column($this->legacy($this->readonly, 'tools/list')->json['result']['tools'], 'name');
        $this->assertEmpty(array_filter($names, fn($n) => preg_match('/_(create|update|delete|move)_/', $n)));

        // A teacher who may not add this particular type, or may not hide activities.
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->id);
        role_change_permission($role->id, $context, 'mod/page:addinstance', CAP_PROHIBIT);
        $this->refused('permission_denied', $this->teacher, 'moodle_create_page', $arguments);
        role_change_permission($role->id, $context, 'moodle/course:activityvisibility', CAP_PROHIBIT);
        $this->refused(
            'permission_denied',
            $this->teacher,
            'moodle_create_url',
            ['course_id' => $this->id, 'name' => 'Hidden', 'url' => 'https://example.com/', 'visible' => false]
        );

        $this->assertSame($before, $this->module_count());
        $this->assertCount(4, $this->audit(['eventtype' => 'tool_call', 'status' => 'denied']));
    }

    public function test_update_activity(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $assign = $generator->create_module('assign', ['course' => $this->id, 'name' => 'Essay', 'intro' => 'Old',
            'duedate' => 1000, 'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 4, 'assignsubmission_file_maxsizebytes' => 0,
            'assignfeedback_comments_enabled' => 1]);
        $config = fn(string $plugin, string $subtype, string $name) => $DB->get_field(
            'assign_plugin_config',
            'value',
            ['assignment' => $assign->id, 'plugin' => $plugin, 'subtype' => $subtype, 'name' => $name]
        );

        $activity = $this->write($this->teacher, 'moodle_update_activity', ['cmid' => (int) $assign->cmid,
            'name' => 'Final essay', 'visible' => false, 'settings' => ['due_date' => '2028-05-01T12:00:00Z']])['activity'];
        $this->assertSame('Final essay', $activity['name']);
        $this->assertFalse($activity['visible']);
        $record = $DB->get_record('assign', ['id' => $assign->id]);
        $this->assertSame('Final essay', $record->name);
        $this->assertEquals(strtotime('2028-05-01T12:00:00Z'), $record->duedate);
        // What was not mentioned is left exactly as it was.
        $this->assertSame('Old', $record->intro);
        $this->assertEquals(1, $config('onlinetext', 'assignsubmission', 'enabled'));
        $this->assertEquals(1, $config('file', 'assignsubmission', 'enabled'));
        $this->assertEquals(4, $config('file', 'assignsubmission', 'maxfilesubmissions'));
        $this->assertEquals(1, $config('comments', 'assignfeedback', 'enabled'));

        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => (int) $assign->cmid,
            'description' => 'New <script>x</script>text', 'description_format' => 'html', 'settings' => ['online_text' => false]]);
        $this->assertSame('New text', $DB->get_field('assign', 'intro', ['id' => $assign->id]));
        $this->assertEquals(0, $config('onlinetext', 'assignsubmission', 'enabled'));
        $this->assertEquals(1, $config('file', 'assignsubmission', 'enabled'));

        // Any activity type can be renamed and hidden; its own settings only when the type is supported.
        $quiz = $generator->create_module('quiz', ['course' => $this->id, 'name' => 'Quiz']);
        $this->assertSame('Test', $this->write(
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $quiz->cmid, 'name' => 'Test']
        )['activity']['name']);
        $this->refused(
            'settings_not_supported',
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $quiz->cmid, 'settings' => ['timelimit' => 60]]
        );
        $this->refused(
            'settings_not_supported',
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $quiz->cmid, 'description' => 'New']
        );
        $this->assertFalse($this->write(
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $quiz->cmid, 'visible' => false]
        )['activity']['visible']);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $assign->cmid, 'settings' => ['nonsense' => 1]]
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_activity', ['cmid' => (int) $assign->cmid]);
        $forum = $generator->create_module('forum', ['course' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => (int) $forum->cmid, 'settings' => ['forum_type' => 'blog']]
        );

        // Not for students, and not for activities the caller cannot see.
        $this->refused(
            'activity_not_accessible',
            $this->learner,
            'moodle_update_activity',
            ['cmid' => (int) $assign->cmid, 'name' => 'Hacked']
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_update_activity',
            ['cmid' => (int) $forum->cmid, 'name' => 'Hacked']
        );
        $this->assertSame('Final essay', $DB->get_field('assign', 'name', ['id' => $assign->id]));
        $this->assertSame('Test', $DB->get_field('quiz', 'name', ['id' => $quiz->id]));
    }

    public function test_move_activity(): void {
        $generator = $this->getDataGenerator();
        $first = $generator->create_module('page', ['course' => $this->id, 'section' => 1, 'name' => 'First']);
        $second = $generator->create_module('page', ['course' => $this->id, 'section' => 1, 'name' => 'Second']);
        $third = $generator->create_module('page', ['course' => $this->id, 'section' => 2, 'name' => 'Third']);
        $order = fn(int $section) => array_map('intval', get_fast_modinfo($this->id)->sections[$section] ?? []);

        $activity = $this->write(
            $this->teacher,
            'moodle_move_activity',
            ['cmid' => (int) $third->cmid, 'section_number' => 1, 'before_cmid' => (int) $second->cmid]
        )['activity'];
        $this->assertSame(1, $activity['section_number']);
        $this->assertSame([(int) $first->cmid, (int) $third->cmid, (int) $second->cmid], $order(1));
        $this->write($this->teacher, 'moodle_move_activity', ['cmid' => (int) $first->cmid, 'section_number' => 3]);
        $this->assertSame([(int) $first->cmid], $order(3));

        $this->refused(
            'section_not_found',
            $this->teacher,
            'moodle_move_activity',
            ['cmid' => (int) $first->cmid, 'section_number' => 42]
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_move_activity',
            ['cmid' => (int) $first->cmid, 'section_number' => 1, 'before_cmid' => (int) $first->cmid]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_move_activity',
            ['cmid' => (int) $first->cmid, 'section_number' => 1]
        );
        $this->assertSame([(int) $first->cmid], $order(3));
    }

    public function test_delete_needs_confirmation(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->id, 'name' => 'Old notes']);
        $other = $generator->create_module('page', ['course' => $this->id, 'name' => 'Keep me']);
        $cmid = (int) $page->cmid;
        $exists = fn(int $id) => $DB->record_exists('course_modules', ['id' => $id, 'deletioninprogress' => 0]);

        // The first call only previews.
        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity', ['cmid' => $cmid]);
        $this->assertTrue($exists($cmid));
        $this->assertStringContainsString('Old notes', $confirmation['preview']['action']);
        $this->assertFalse($confirmation['approve_in_moodle']);
        $this->assertSame(300, $confirmation['expires_in_seconds']);
        $this->assertMatchesRegularExpression('/^mcf_[A-Za-z0-9_-]{32}$/', $confirmation['confirmation_id']);
        $this->assertFalse($DB->record_exists('local_aiintegration_confirm', ['idhash' => $confirmation['confirmation_id']]));
        $rows = $this->audit(['toolname' => 'moodle_delete_activity']);
        $this->assertSame('preview', end($rows)->status);
        $this->assertSame('sensitive', end($rows)->opclass);

        // The confirmation is bound to the arguments, the tool, the token and the user.
        $id = $confirmation['confirmation_id'];
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_delete_activity',
            ['cmid' => (int) $other->cmid, 'confirmation_id' => $id]
        );
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_delete_activity',
            ['cmid' => $cmid, 'confirmation_id' => 'mcf_' . str_repeat('a', 32)]
        );
        $teacher2 = $generator->create_and_enrol($this->course, 'editingteacher');
        [, $token2] = $this->create_token($teacher2, manager::SCOPE_WRITE);
        $this->refused('confirmation_invalid', $token2, 'moodle_delete_activity', ['cmid' => $cmid, 'confirmation_id' => $id]);
        $owner = $DB->get_record('user', ['id' => $DB->get_field('local_aiintegration_confirm', 'userid', [])]);
        [, $sameuser] = $this->create_token($owner, manager::SCOPE_WRITE);
        $this->refused('confirmation_invalid', $sameuser, 'moodle_delete_activity', ['cmid' => $cmid, 'confirmation_id' => $id]);
        $this->assertTrue($exists($cmid) && $exists((int) $other->cmid));

        // Confirming with the same arguments deletes, once.
        $result = $this->write($this->teacher, 'moodle_delete_activity', ['cmid' => $cmid, 'confirmation_id' => $id]);
        $this->assertSame($cmid, $result['deleted_cmid']);
        $this->assertSame('Old notes', $result['name']);
        $this->assertFalse($exists($cmid));
        $this->assertTrue($exists((int) $other->cmid));
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_delete_activity',
            ['cmid' => $cmid, 'confirmation_id' => $id]
        );
        $this->refused('activity_not_accessible', $this->teacher, 'moodle_delete_activity', ['cmid' => $cmid]);

        // An expired confirmation is useless.
        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity', ['cmid' => (int) $other->cmid]);
        $DB->set_field('local_aiintegration_confirm', 'timeexpires', time() - 1, []);
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_delete_activity',
            ['cmid' => (int) $other->cmid, 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertTrue($exists((int) $other->cmid));

        // Permissions are checked at preview time and again at execution time.
        $this->refused('permission_denied', $this->learner, 'moodle_delete_activity', ['cmid' => (int) $other->cmid]);
        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity', ['cmid' => (int) $other->cmid]);
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($role->id, \context_course::instance($this->id), 'moodle/course:manageactivities', CAP_PROHIBIT);
        $response = $this->legacy($this->teacher, 'tools/call', ['name' => 'moodle_delete_activity',
            'arguments' => ['cmid' => (int) $other->cmid, 'confirmation_id' => $confirmation['confirmation_id']]]);
        $this->assertSame('Unknown tool: moodle_delete_activity', $response->json['error']['message']);
        $this->assertTrue($exists((int) $other->cmid));
    }

    public function test_confirm_every_change_setting(): void {
        set_config('confirmwrites', 1, 'local_aiintegration');
        $arguments = ['course_id' => $this->id, 'name' => 'Careful', 'content' => 'x'];
        $before = $this->module_count();

        $confirmation = $this->preview($this->teacher, 'moodle_create_page', $arguments);
        $this->assertSame($before, $this->module_count());
        $this->assertStringContainsString('Careful', $confirmation['preview']['action']);
        // The order of the arguments does not matter; their values do.
        $this->refused(
            'confirmation_invalid',
            $this->teacher,
            'moodle_create_page',
            ['content' => 'y', 'confirmation_id' => $confirmation['confirmation_id']] + $arguments
        );
        $this->write(
            $this->teacher,
            'moodle_create_page',
            ['confirmation_id' => $confirmation['confirmation_id'], 'content' => 'x', 'name' => 'Careful', 'course_id' => $this->id]
        );
        $this->assertSame($before + 1, $this->module_count());

        // A preview does not get past the permission checks either.
        $this->refused('permission_denied', $this->learner, 'moodle_create_page', $arguments);
    }

    public function test_strict_mode_needs_approval_in_moodle(): void {
        global $DB;

        set_config('strictconfirm', 1, 'local_aiintegration');
        $generator = $this->getDataGenerator();
        $page = $generator->create_module('page', ['course' => $this->id, 'name' => 'Old notes']);
        $arguments = ['cmid' => (int) $page->cmid];
        $owner = $DB->get_record('user', ['id' => $DB->get_field(
            'local_aiintegration_token',
            'userid',
            ['scope' => 'write'],
            IGNORE_MULTIPLE
        )]);

        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity', $arguments);
        $this->assertTrue($confirmation['approve_in_moodle']);
        $this->assertSame(900, $confirmation['expires_in_seconds']);
        $confirmed = $arguments + ['confirmation_id' => $confirmation['confirmation_id']];

        // The assistant cannot go ahead by itself.
        $this->refused('confirmation_pending', $this->teacher, 'moodle_delete_activity', $confirmed);
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $page->cmid, 'deletioninprogress' => 0]));
        $pending = execution\confirmation::get_pending($owner->id);
        $this->assertCount(1, $pending);
        $this->assertSame('moodle_delete_activity', $pending[0]->toolname);

        // Somebody else cannot approve it; the owner can.
        $this->assertFalse(execution\confirmation::decide($pending[0]->id, $owner->id + 1, true));
        $this->refused('confirmation_pending', $this->teacher, 'moodle_delete_activity', $confirmed);
        $this->assertTrue(execution\confirmation::decide($pending[0]->id, $owner->id, true));
        $this->assertCount(0, execution\confirmation::get_pending($owner->id));
        $this->write($this->teacher, 'moodle_delete_activity', $confirmed);
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $page->cmid, 'deletioninprogress' => 0]));

        // A rejected operation stays rejected.
        $second = $generator->create_module('page', ['course' => $this->id]);
        $arguments = ['cmid' => (int) $second->cmid];
        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity', $arguments);
        $pending = execution\confirmation::get_pending($owner->id);
        $this->assertTrue(execution\confirmation::decide($pending[0]->id, $owner->id, false));
        $this->refused(
            'confirmation_rejected',
            $this->teacher,
            'moodle_delete_activity',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertFalse(execution\confirmation::decide($pending[0]->id, $owner->id, true));
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $second->cmid, 'deletioninprogress' => 0]));

        // Ordinary changes are not held back by strict mode.
        $this->write($this->teacher, 'moodle_create_page', ['course_id' => $this->id, 'name' => 'Quick', 'content' => 'x']);
    }
}
