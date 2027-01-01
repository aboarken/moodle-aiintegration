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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_section::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_section::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_section::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_activity::class)]
/**
 * Tests for the tools that change courses and sections, and for updates of each supported activity type.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\create_course
 * @covers     \local_aiintegration\tools\core\update_course
 * @covers     \local_aiintegration\tools\core\delete_course
 * @covers     \local_aiintegration\tools\core\create_section
 * @covers     \local_aiintegration\tools\core\update_section
 * @covers     \local_aiintegration\tools\core\delete_section
 * @covers     \local_aiintegration\tools\core\update_activity
 */
final class write_course_test extends mcp_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var int Its id. */
    private int $id;

    /** @var string Read and write token of the editing teacher. */
    private string $teacher;

    /** @var string Read and write token of a user who is only a student in the course. */
    private string $learner;

    /** @var string Read and write token of a site manager. */
    private string $manager;

    protected function setUp(): void {
        parent::setUp();
        $generator = $this->getDataGenerator();
        [$teacher, $this->course] = $this->create_teacher(['fullname' => 'Biology 101', 'shortname' => 'BIO101',
            'numsections' => 3]);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($teacher, manager::SCOPE_WRITE);
        [$learner] = $this->create_teacher();
        $generator->enrol_user($learner->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($learner, manager::SCOPE_WRITE);
        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id);
        [, $this->manager] = $this->create_token($manager, manager::SCOPE_WRITE);
    }

    public function test_create_course(): void {
        global $DB;

        $category = $this->getDataGenerator()->create_category(['name' => 'Science']);
        $arguments = ['full_name' => 'Chemistry <i>basics</i>', 'short_name' => 'CHEM1', 'category_id' => (int) $category->id,
            'summary' => 'Atoms and **bonds**', 'number_of_sections' => 6, 'start_date' => '2028-02-01',
            'end_date' => '2028-06-30'];

        $course = $this->write($this->manager, 'moodle_create_course', $arguments)['course'];
        $this->assertSame('Chemistry basics', $course['full_name']);
        $this->assertSame('CHEM1', $course['short_name']);
        $this->assertSame((int) $category->id, $course['category_id']);
        $this->assertFalse($course['visible'], 'New courses start hidden unless asked otherwise.');
        $this->assertSame('2028-02-01T00:00:00Z', $course['start_date']);
        $record = $DB->get_record('course', ['id' => $course['id']], '*', MUST_EXIST);
        $this->assertStringContainsString('<strong>bonds</strong>', $record->summary);
        $this->assertSame('topics', $record->format);
        $this->assertSame(7, $DB->count_records('course_sections', ['course' => $record->id]));

        $this->refused('short_name_taken', $this->manager, 'moodle_create_course', $arguments);
        $this->refused('category_not_accessible', $this->manager, 'moodle_create_course', ['category_id' => 999999] + $arguments);
        $this->refused(
            'invalid_arguments',
            $this->manager,
            'moodle_create_course',
            ['short_name' => 'CHEM2', 'end_date' => '2027-01-01'] + $arguments
        );

        // A teacher cannot create courses, and is not even offered the tool.
        $names = array_column($this->legacy($this->teacher, 'tools/list')->json['result']['tools'], 'name');
        $this->assertNotContains('moodle_create_course', $names);
        $this->assertContains('moodle_update_course', $names);
        $response = $this->legacy(
            $this->teacher,
            'tools/call',
            ['name' => 'moodle_create_course', 'arguments' => ['short_name' => 'CHEM3'] + $arguments]
        );
        $this->assertSame('Unknown tool: moodle_create_course', $response->json['error']['message']);
        $this->assertFalse($DB->record_exists('course', ['shortname' => 'CHEM3']));

        // A course creator gets into the course they created.
        $creator = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('coursecreator', $creator->id, \context_coursecat::instance($category->id)->id);
        $role = $DB->get_record('role', ['shortname' => 'coursecreator']);
        assign_capability('local/aiintegration:use', CAP_ALLOW, $role->id, \context_system::instance());
        [, $creatortoken] = $this->create_token($creator, manager::SCOPE_WRITE);
        $created = $this->write($creatortoken, 'moodle_create_course', ['short_name' => 'CHEM4'] + $arguments)['course'];
        $this->assertTrue(is_enrolled(\context_course::instance($created['id']), $creator->id));
        $this->refused(
            'permission_denied',
            $creatortoken,
            'moodle_create_course',
            ['short_name' => 'CHEM5', 'category_id' => (int) $this->course->category] + $arguments
        );
    }

    public function test_update_course(): void {
        global $DB;

        $course = $this->write($this->teacher, 'moodle_update_course', ['course_id' => $this->id, 'full_name' => 'Biology 102',
            'summary' => 'New <script>x</script>summary', 'summary_format' => 'html', 'visible' => false,
            'end_date' => '2030-01-01'])['course'];
        $this->assertSame('Biology 102', $course['full_name']);
        $this->assertFalse($course['visible']);
        $record = $DB->get_record('course', ['id' => $this->id]);
        $this->assertSame('New summary', $record->summary);
        $this->assertSame('BIO101', $record->shortname);
        $this->assertEquals(strtotime('2030-01-01T00:00:00Z'), $record->enddate);

        $other = $this->getDataGenerator()->create_course(['shortname' => 'TAKEN']);
        $this->refused(
            'short_name_taken',
            $this->manager,
            'moodle_update_course',
            ['course_id' => $this->id, 'short_name' => 'TAKEN']
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_course', ['course_id' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_update_course',
            ['course_id' => $this->id, 'full_name' => 'Biology 102', 'visible' => false] + []
        );

        // Each field needs its own permission, as on Moodle's settings page.
        $role = $DB->get_record('role', ['shortname' => 'editingteacher']);
        role_change_permission($role->id, \context_course::instance($this->id), 'moodle/course:changefullname', CAP_PROHIBIT);
        $this->refused(
            'permission_denied',
            $this->teacher,
            'moodle_update_course',
            ['course_id' => $this->id, 'full_name' => 'Renamed']
        );
        // The course is hidden by now, so for a student it does not exist; when shown again, it is merely read-only.
        $this->refused(
            'course_not_accessible',
            $this->learner,
            'moodle_update_course',
            ['course_id' => $this->id, 'summary' => 'Hacked']
        );
        $DB->set_field('course', 'visible', 1, ['id' => $this->id]);
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_update_course',
            ['course_id' => $this->id, 'summary' => 'Hacked']
        );
        $this->refused(
            'course_not_accessible',
            $this->teacher,
            'moodle_update_course',
            ['course_id' => (int) $other->id, 'summary' => 'Hacked']
        );
        $this->assertSame('Biology 102', $DB->get_field('course', 'fullname', ['id' => $this->id]));
        $this->assertSame('New summary', $DB->get_field('course', 'summary', ['id' => $this->id]));

        // A manager can move the course.
        $category = $this->getDataGenerator()->create_category();
        $moved = $this->write(
            $this->manager,
            'moodle_update_course',
            ['course_id' => $this->id, 'category_id' => (int) $category->id]
        )['course'];
        $this->assertSame((int) $category->id, $moved['category_id']);
    }

    public function test_delete_course(): void {
        global $DB;

        $this->getDataGenerator()->create_module('page', ['course' => $this->id]);
        // Teachers may not delete courses by default.
        $response = $this->legacy(
            $this->teacher,
            'tools/call',
            ['name' => 'moodle_delete_course', 'arguments' => ['course_id' => $this->id]]
        );
        $this->assertSame('Unknown tool: moodle_delete_course', $response->json['error']['message']);

        $confirmation = $this->preview($this->manager, 'moodle_delete_course', ['course_id' => $this->id]);
        $this->assertTrue($DB->record_exists('course', ['id' => $this->id]));
        $this->assertStringContainsString('Biology 101', $confirmation['preview']['action']);
        $this->assertSame(1, $confirmation['preview']['activities']);
        $this->assertGreaterThan(0, $confirmation['preview']['enrolled_users']);

        $result = $this->write(
            $this->manager,
            'moodle_delete_course',
            ['course_id' => $this->id, 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame($this->id, $result['deleted_course_id']);
        $this->assertFalse($DB->record_exists('course', ['id' => $this->id]));
        $this->refused('course_not_accessible', $this->manager, 'moodle_delete_course', ['course_id' => $this->id]);
        $this->refused('course_not_accessible', $this->manager, 'moodle_delete_course', ['course_id' => (int) SITEID]);
    }

    public function test_sections(): void {
        global $DB;

        $names = fn() => array_map(
            fn($s) => $s->name,
            array_values($DB->get_records('course_sections', ['course' => $this->id], 'section', 'id, section, name'))
        );

        $section = $this->write(
            $this->teacher,
            'moodle_create_section',
            ['course_id' => $this->id, 'name' => 'Revision', 'summary' => 'Before the *exam*']
        )['section'];
        $this->assertSame(4, $section['number']);
        $this->assertSame('Revision', $section['name']);
        $this->assertStringContainsString(
            '<em>exam</em>',
            $DB->get_field('course_sections', 'summary', ['id' => $section['id']])
        );
        $inserted = $this->write(
            $this->teacher,
            'moodle_create_section',
            ['course_id' => $this->id, 'name' => 'Intro', 'position' => 1]
        )['section'];
        $this->assertSame(1, $inserted['number']);
        $this->assertSame([null, 'Intro', null, null, null, 'Revision'], $names());

        $updated = $this->write(
            $this->teacher,
            'moodle_update_section',
            ['course_id' => $this->id, 'section_number' => 2, 'name' => 'Cells', 'visible' => false]
        )['section'];
        $this->assertSame('Cells', $updated['name']);
        $this->assertFalse($updated['visible']);
        $moved = $this->write(
            $this->teacher,
            'moodle_update_section',
            ['course_id' => $this->id, 'section_number' => 5, 'move_to' => 2]
        )['section'];
        $this->assertSame(2, $moved['number']);
        $this->assertSame('Revision', $moved['name']);
        $this->assertSame([null, 'Intro', 'Revision', 'Cells', null, null], $names());

        foreach (
            [['section_number' => 0, 'visible' => false], ['section_number' => 0, 'move_to' => 2],
                ['section_number' => 1, 'move_to' => 99], ['section_number' => 1]] as $arguments
        ) {
            $this->refused('invalid_arguments', $this->teacher, 'moodle_update_section', ['course_id' => $this->id] + $arguments);
        }
        $this->refused(
            'section_not_found',
            $this->teacher,
            'moodle_update_section',
            ['course_id' => $this->id, 'section_number' => 50, 'name' => 'x']
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_section', ['course_id' => $this->id, 'position' => 50]);
        foreach (
            ['moodle_create_section' => [], 'moodle_update_section' => ['section_number' => 1,
            'name' => 'Hacked']] as $tool => $extra
        ) {
            $this->refused('permission_denied', $this->learner, $tool, ['course_id' => $this->id] + $extra);
        }
        $this->assertSame([null, 'Intro', 'Revision', 'Cells', null, null], $names());

        // Deleting a section removes its activities, after confirmation.
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->id, 'section' => 3, 'name' => 'Cell notes']);
        $arguments = ['course_id' => $this->id, 'section_number' => 3];
        $confirmation = $this->preview($this->teacher, 'moodle_delete_section', $arguments);
        $this->assertSame(['page: Cell notes'], $confirmation['preview']['activities_that_will_be_deleted']);
        $this->assertSame(6, $DB->count_records('course_sections', ['course' => $this->id]));
        $result = $this->write(
            $this->teacher,
            'moodle_delete_section',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame('Cells', $result['name']);
        $this->assertSame(1, $result['deleted_activities']);
        $this->assertSame([null, 'Intro', 'Revision', null, null], $names());
        $this->assertFalse($DB->record_exists('course_modules', ['id' => $page->cmid, 'deletioninprogress' => 0]));
        $this->refused('permission_denied', $this->learner, 'moodle_delete_section', $arguments);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_delete_section', ['course_id' => $this->id,
            'section_number' => 0]);
    }

    public function test_updating_each_supported_type_keeps_untouched_settings(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $cmid = fn(\stdClass $instance) => (int) $instance->cmid;

        // Page: change the description only; content and display options stay.
        $page = $generator->create_module('page', ['course' => $this->id, 'content' => '<p>Original body</p>',
            'contentformat' => FORMAT_HTML, 'printintro' => 1, 'printlastmodified' => 0]);
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($page), 'description' => 'New intro']);
        $record = $DB->get_record('page', ['id' => $page->id]);
        $this->assertSame('<p>Original body</p>', $record->content);
        $this->assertStringContainsString('New intro', $record->intro);
        $this->assertEquals(['printintro' => 1, 'printlastmodified' => 0], unserialize_array($record->displayoptions));
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($page),
            'settings' => ['content' => 'Changed body']]);
        $record = $DB->get_record('page', ['id' => $page->id]);
        $this->assertStringContainsString('Changed body', $record->content);
        $this->assertStringContainsString('New intro', $record->intro);

        // URL: change the address; name and description stay.
        $url = $generator->create_module('url', ['course' => $this->id, 'name' => 'Link', 'intro' => 'About the link',
            'externalurl' => 'https://old.example/']);
        $this->write(
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => $cmid($url), 'settings' => ['url' => 'https://new.example/page']]
        );
        $record = $DB->get_record('url', ['id' => $url->id]);
        $this->assertSame('https://new.example/page', $record->externalurl);
        $this->assertSame('Link', $record->name);
        $this->assertSame('About the link', $record->intro);

        // File: change the description; the file stays. Then replace the file.
        $this->setUser($DB->get_record('user', ['id' => $DB->get_field(
            'local_aiintegration_token',
            'userid',
            [],
            IGNORE_MULTIPLE
        )]));
        $resource = $generator->create_module('resource', ['course' => $this->id, 'defaultfilename' => 'first.txt']);
        $this->setUser(null);
        $files = fn() => array_values(array_map(fn($f) => $f->get_filename(), get_file_storage()->get_area_files(
            \context_module::instance($resource->cmid)->id,
            'mod_resource',
            'content',
            0,
            'filename',
            false
        )));
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($resource), 'description' => 'See the file']);
        $this->assertSame(['first.txt'], $files());
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($resource),
            'settings' => ['file' => ['name' => 'second.txt', 'content_base64' => base64_encode('two')]]]);
        $this->assertSame(['second.txt'], $files());

        // Text and media area: change its text.
        $label = $generator->create_module('label', ['course' => $this->id, 'intro' => 'Old note']);
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($label), 'settings' => ['text' => 'New note']]);
        $this->assertStringContainsString('New note', $DB->get_field('label', 'intro', ['id' => $label->id]));
        $this->refused('invalid_arguments', $this->teacher, 'moodle_update_activity', ['cmid' => $cmid($label), 'name' => 'x']);

        // Forum: change the subscription mode; type and name stay.
        $forum = $generator->create_module('forum', ['course' => $this->id, 'name' => 'Talk', 'type' => 'qanda']);
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $cmid($forum),
            'settings' => ['subscription' => 'forced']]);
        $record = $DB->get_record('forum', ['id' => $forum->id]);
        $this->assertEquals(1, $record->forcesubscribe);
        $this->assertSame('qanda', $record->type);
        $this->assertSame('Talk', $record->name);
    }
}
