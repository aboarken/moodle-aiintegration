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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_activity_items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\delete_activity_item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_book_chapter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_file_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_backup_files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_cohorts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_cohort_enrolment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_learning_plan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_site_summary::class)]
/**
 * Tests for the pieces inside activities, office documents, cohorts, learning plans, backup files and the site summary.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\list_activity_items
 * @covers     \local_aiintegration\tools\core\delete_activity_item
 * @covers     \local_aiintegration\tools\core\update_book_chapter
 * @covers     \local_aiintegration\tools\core\get_file_text
 * @covers     \local_aiintegration\tools\core\list_backup_files
 * @covers     \local_aiintegration\tools\core\list_cohorts
 * @covers     \local_aiintegration\tools\core\add_cohort_enrolment
 * @covers     \local_aiintegration\tools\core\create_learning_plan
 * @covers     \local_aiintegration\tools\core\get_site_summary
 */
final class more_features_test extends mcp_testcase {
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

    /**
     * Ids and titles of the items of an activity, as a tool reports them.
     *
     * @param string $token Plaintext token.
     * @param int $cmid Course module id.
     * @return array Title by id.
     */
    private function items(string $token, int $cmid): array {
        $data = $this->call_tool($token, 'moodle_list_activity_items', ['cmid' => $cmid])['structuredContent'];
        return array_column($data['items'], 'title', 'id');
    }

    public function test_pieces_inside_activities(): void {
        global $CFG, $DB;

        set_config('confirmwrites', 0, 'local_aiintegration');
        $learner = (int) $this->learneruser->id;

        // Book: list, change a chapter, delete a chapter together with its subchapters.
        $book = $this->write($this->teacher, 'moodle_create_book', ['course_id' => $this->id,
            'name' => 'Guide'])['activity']['cmid'];
        foreach ([['Birds', false], ['Owls', true], ['Mammals', false], ['Bats', true]] as [$title, $sub]) {
            $this->write(
                $this->teacher,
                'moodle_add_book_chapter',
                ['book_cmid' => $book, 'title' => $title, 'content' => 'About ' . $title, 'subchapter' => $sub]
            );
        }
        $chapters = $this->items($this->teacher, $book);
        $this->assertSame(['Birds', 'Owls', 'Mammals', 'Bats'], array_values($chapters));
        $this->assertSame($chapters, $this->items($this->learner, $book));
        $birds = array_search('Birds', $chapters);
        $updated = $this->write($this->teacher, 'moodle_update_book_chapter', ['book_cmid' => $book, 'chapter_id' => $birds,
            'title' => 'Birds of prey', 'content' => "They *hunt*.<script>x</script>"]);
        $this->assertSame('Birds of prey', $updated['title']);
        $stored = $DB->get_record('book_chapters', ['id' => $birds]);
        $this->assertStringContainsString('<em>hunt</em>', $stored->content);
        $this->assertStringNotContainsString('script', $stored->content);
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_update_book_chapter',
            ['book_cmid' => $book, 'chapter_id' => $birds, 'title' => 'Graffiti']
        );
        $this->refused(
            'item_not_found',
            $this->teacher,
            'moodle_update_book_chapter',
            ['book_cmid' => $book, 'chapter_id' => 99999999, 'title' => 'x']
        );
        $this->refused('permission_denied', $this->learner, 'moodle_delete_activity_item', ['cmid' => $book, 'item_id' => $birds]);
        $confirmation = $this->preview($this->teacher, 'moodle_delete_activity_item', ['cmid' => $book, 'item_id' => $birds]);
        $this->assertStringContainsString('subchapters', $confirmation['preview']['also_deleted']);
        $this->assertCount(4, $this->items($this->teacher, $book));
        $result = $this->write(
            $this->teacher,
            'moodle_delete_activity_item',
            ['cmid' => $book, 'item_id' => $birds, 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(2, $result['items_left']);
        $this->assertSame(['Mammals', 'Bats'], array_values($this->items($this->teacher, $book)));
        $this->assertEquals([1, 2], array_values($DB->get_fieldset_select('book_chapters', 'pagenum', '1 = 1 ORDER BY pagenum')));

        // Lesson: students do not see the pages ahead; deleting the middle page keeps the chain whole.
        $lesson = $this->write($this->teacher, 'moodle_create_lesson', ['course_id' => $this->id,
            'name' => 'Steps'])['activity']['cmid'];
        foreach (['One', 'Two', 'Three'] as $title) {
            $this->write(
                $this->teacher,
                'moodle_add_lesson_page',
                ['lesson_cmid' => $lesson, 'type' => 'content', 'title' => $title, 'content' => $title]
            );
        }
        $this->refused('permission_denied', $this->learner, 'moodle_list_activity_items', ['cmid' => $lesson]);
        $pages = $this->items($this->teacher, $lesson);
        $this->assertSame(['One', 'Two', 'Three'], array_values($pages));
        $this->write_confirmed($this->teacher, 'moodle_delete_activity_item', ['cmid' => $lesson,
            'item_id' => array_search('Two', $pages)]);
        $this->assertSame(['One', 'Three'], array_values($this->items($this->teacher, $lesson)));

        // Feedback: a question goes together with its answers.
        $survey = $this->write($this->teacher, 'moodle_create_feedback', ['course_id' => $this->id,
            'name' => 'Survey'])['activity']['cmid'];
        foreach (['Pace?', 'Comments?'] as $question) {
            $this->write($this->teacher, 'moodle_add_feedback_question', ['feedback_cmid' => $survey, 'type' => 'text',
                'question' => $question]);
        }
        $questions = $this->items($this->teacher, $survey);
        $this->write_confirmed($this->teacher, 'moodle_delete_activity_item', ['cmid' => $survey,
            'item_id' => array_search('Pace?', $questions)]);
        $this->assertSame(['Comments?'], array_values($this->items($this->teacher, $survey)));
        $this->assertEquals(1, $DB->get_field('feedback_item', 'position', ['name' => 'Comments?']));

        // Database: a field goes together with what the entries hold in it.
        $data = $this->write($this->teacher, 'moodle_create_database', ['course_id' => $this->id,
            'name' => 'Species'])['activity']['cmid'];
        foreach (['Species', 'Notes'] as $name) {
            $this->write($this->teacher, 'moodle_add_database_field', ['database_cmid' => $data, 'type' => 'text',
                'name' => $name]);
        }
        $this->write($this->teacher, 'moodle_add_database_entry', ['database_cmid' => $data, 'values' => ['Species' => 'Robin',
            'Notes' => 'Red']]);
        $fields = $this->items($this->learner, $data);
        $this->assertSame(['Species', 'Notes'], array_values($fields));
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_delete_activity_item',
            ['cmid' => $data, 'item_id' => array_search('Notes', $fields)]
        );
        $this->assertSame(2, $DB->count_records('data_content'));
        $this->write_confirmed($this->teacher, 'moodle_delete_activity_item', ['cmid' => $data,
            'item_id' => array_search('Notes', $fields)]);
        $this->assertSame(['Species'], array_values($this->items($this->teacher, $data)));
        $this->assertSame(['Robin'], array_values($DB->get_fieldset_select('data_content', 'content', '1 = 1')));

        // Glossary: the author may delete their own entry, another student may not.
        $glossary = $this->write($this->teacher, 'moodle_create_glossary', ['course_id' => $this->id,
            'name' => 'Terms'])['activity']['cmid'];
        $mine = $this->write($this->learner, 'moodle_add_glossary_entry', ['glossary_cmid' => $glossary, 'term' => 'Osmosis',
            'definition' => 'x']);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        assign_capability(
            'local/aiintegration:use',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'student']),
            \context_system::instance()->id
        );
        [, $othertoken] = $this->create_token($other, manager::SCOPE_WRITE);
        $this->assertSame(['Osmosis'], array_values($this->items($othertoken, $glossary)));
        $this->refused('permission_denied', $othertoken, 'moodle_delete_activity_item', ['cmid' => $glossary,
            'item_id' => $mine['entry_id']]);
        $this->assertTrue($DB->record_exists('glossary_entries', ['id' => $mine['entry_id']]));
        $this->write_confirmed($this->learner, 'moodle_delete_activity_item', ['cmid' => $glossary,
            'item_id' => $mine['entry_id']]);
        $this->assertFalse($DB->record_exists('glossary_entries', ['id' => $mine['entry_id']]));

        // Other activity types, and items of other activities.
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->id]);
        $this->refused('activity_type_not_supported', $this->teacher, 'moodle_list_activity_items', ['cmid' => (int) $page->cmid]);
        $this->refused(
            'item_not_found',
            $this->teacher,
            'moodle_delete_activity_item',
            ['cmid' => $book, 'item_id' => (int) $DB->get_field('lesson_pages', 'id', ['title' => 'One'])]
        );
    }

    public function test_office_documents(): void {
        $generator = $this->getDataGenerator();
        $this->setUser($this->teacheruser);
        $folder = $generator->create_module('folder', ['course' => $this->id, 'name' => 'Handouts']);
        $record = ['contextid' => \context_module::instance($folder->cmid)->id, 'component' => 'mod_folder',
            'filearea' => 'content',
            'itemid' => 0, 'filepath' => '/'];
        $zip = function (array $parts): string {
            $path = make_request_directory() . '/doc.zip';
            $archive = new \ZipArchive();
            $archive->open($path, \ZipArchive::CREATE);
            foreach ($parts as $name => $content) {
                $archive->addFromString($name, $content);
            }
            $archive->close();
            return file_get_contents($path);
        };
        $fs = get_file_storage();
        $fs->create_file_from_string($record + ['filename' => 'notes.docx'], $zip(['word/document.xml' =>
            '<w:document><w:body><w:p><w:r><w:t>Cells &amp; tissues</w:t></w:r></w:p><w:p><w:r><w:t>Second</w:t></w:r>'
            . '<w:r><w:tab/><w:t>line</w:t></w:r></w:p></w:body></w:document>', 'word/settings.xml' => '<x>ignored</x>']));
        $fs->create_file_from_string($record + ['filename' => 'slides.pptx'], $zip([
            'ppt/slides/slide2.xml' => '<p:sld><a:p><a:r><a:t>Slide two</a:t></a:r></a:p></p:sld>',
            'ppt/slides/slide10.xml' => '<p:sld><a:p><a:r><a:t>Slide ten</a:t></a:r></a:p></p:sld>',
            'ppt/slides/slide1.xml' => '<p:sld><a:p><a:r><a:t>Slide one</a:t></a:r></a:p></p:sld>',
            'ppt/notesSlides/notesSlide1.xml' => '<a:t>Speaker notes</a:t>']));
        $fs->create_file_from_string($record + ['filename' => 'essay.odt'], $zip(['content.xml' =>
            '<office:document-content><text:h>Title</text:h><text:p>First <text:span>para</text:span></text:p>'
            . '</office:document-content>']));
        $fs->create_file_from_string($record + ['filename' => 'broken.docx'], 'this is not a zip archive');
        $fs->create_file_from_string($record + ['filename' => 'empty.docx'], $zip(['other.xml' => '<x/>']));
        // An archive that is small on disk but enormous when expanded is not read.
        $fs->create_file_from_string($record + ['filename' => 'bomb.docx'], $zip(['word/document.xml' =>
            '<w:p><w:t>' . str_repeat('A', 25 * 1024 * 1024) . '</w:t></w:p>']));
        $fs->create_file_from_string($record + ['filename' => 'sheet.xlsx'], $zip(['xl/workbook.xml' => '<x/>']));
        $this->setUser(null);

        $read = fn(string $name) => $this->call_tool(
            $this->learner,
            'moodle_get_file_text',
            ['cmid' => (int) $folder->cmid, 'file_name' => $name]
        )['structuredContent'];
        $this->assertSame("Cells & tissues\nSecond\tline", $read('notes.docx')['text']);
        $this->assertSame("Slide one\n\nSlide two\n\nSlide ten", $read('slides.pptx')['text']);
        $this->assertSame("Title\nFirst para", $read('essay.odt')['text']);
        foreach (['broken.docx', 'empty.docx', 'bomb.docx', 'sheet.xlsx'] as $name) {
            $result = $read($name);
            $this->assertNull($result['text'], $name);
            $this->assertNotEmpty($result['reason'], $name);
        }
    }

    public function test_match_question_and_social_format(): void {
        global $DB;

        set_config('confirmwrites', 0, 'local_aiintegration');
        $quiz = $this->write($this->teacher, 'moodle_create_quiz', ['course_id' => $this->id,
            'name' => 'Match'])['activity']['cmid'];
        $pairs = [['item' => 'Frog', 'answer' => 'Amphibian'], ['item' => 'Cat', 'answer' => 'Mammal'],
            ['item' => 'Newt', 'answer' => 'Amphibian'], ['item' => 'Ant', 'answer' => 'Insect']];
        $added = $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $quiz, 'type' => 'match',
            'question' => 'Classify the animals.', 'pairs' => $pairs, 'points' => 4]);
        $this->assertSame('match', $DB->get_field('question', 'qtype', ['id' => $added['question_id']]));
        $stored = $DB->get_records_menu(
            'qtype_match_subquestions',
            ['questionid' => $added['question_id']],
            'id',
            'questiontext, answertext'
        );
        $this->assertCount(4, $stored);
        $this->assertContains('Insect', $stored);
        // Moodle's own question engine marks a fully correct and a half correct response.
        $question = \question_bank::load_question($added['question_id']);
        $question->start_attempt(new \question_attempt_step(), 1);
        $this->assertEquals(1, $question->grade_response($question->get_correct_response())[0]);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $quiz, 'type' => 'match',
            'question' => 'Too few answers', 'pairs' => [['item' => 'a', 'answer' => 'x'], ['item' => 'b', 'answer' => 'x']]]);

        // The social format, where the site has it enabled.
        $enabled = get_config('format_social', 'version') && \core\plugininfo\format::get_enabled_plugin('social');
        if ($enabled) {
            $this->write($this->teacher, 'moodle_update_course', ['course_id' => $this->id, 'format' => 'social']);
            $this->assertSame('social', $DB->get_field('course', 'format', ['id' => $this->id]));
        } else {
            $this->refused('invalid_arguments', $this->teacher, 'moodle_update_course', ['course_id' => $this->id,
                'format' => 'social']);
            $this->assertSame('topics', $DB->get_field('course', 'format', ['id' => $this->id]));
        }
    }

    public function test_cohort_enrolment(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');

        $generator = $this->getDataGenerator();
        $cohort = $generator->create_cohort(['name' => 'Year 9', 'idnumber' => 'Y9']);
        $members = [];
        for ($i = 0; $i < 3; $i++) {
            $members[] = $generator->create_user();
            cohort_add_member($cohort->id, end($members)->id);
        }
        $hidden = $generator->create_cohort(['name' => 'Staff only', 'contextid' => \context_coursecat::instance(
            $generator->create_category()->id
        )->id, 'visible' => 0]);
        $context = \context_course::instance($this->id);

        // Moodle lets editing teachers and managers set up cohort sync, with the cohorts each of them may see.
        // A hidden cohort of another category does not exist for the teacher; a student is refused.
        $this->assertNotContains('Staff only', array_column($this->call_tool(
            $this->teacher,
            'moodle_list_cohorts',
            ['course_id' => $this->id]
        )['structuredContent']['cohorts'], 'name'));
        $this->refused(
            'cohort_not_accessible',
            $this->teacher,
            'moodle_add_cohort_enrolment',
            ['course_id' => $this->id, 'cohort_id' => (int) $hidden->id]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_add_cohort_enrolment',
            ['course_id' => $this->id, 'cohort_id' => (int) $cohort->id]
        );
        $this->assertSame(0, $DB->count_records('enrol', ['enrol' => 'cohort']));
        $listed = $this->call_tool($this->manager, 'moodle_list_cohorts', ['course_id' => $this->id])['structuredContent'];
        $byname = array_column($listed['cohorts'], null, 'name');
        $this->assertSame([3, false, 'Y9'], [$byname['Year 9']['members'], $byname['Year 9']['synchronised'],
            $byname['Year 9']['id_number']]);
        $search = $this->call_tool($this->manager, 'moodle_list_cohorts', ['course_id' => $this->id, 'search' => 'year']);
        $this->assertSame(['Year 9'], array_column($search['structuredContent']['cohorts'], 'name'));

        $arguments = ['course_id' => $this->id, 'cohort_id' => (int) $cohort->id];
        $this->refused('role_not_assignable', $this->manager, 'moodle_add_cohort_enrolment', ['role' => 'nosuchrole'] + $arguments);
        $this->refused(
            'cohort_not_accessible',
            $this->manager,
            'moodle_add_cohort_enrolment',
            ['cohort_id' => 99999999] + $arguments
        );
        $confirmation = $this->preview($this->manager, 'moodle_add_cohort_enrolment', $arguments);
        $this->assertStringContainsString('3 members', $confirmation['preview']['action']);
        $this->assertFalse(is_enrolled($context, $members[0]));
        $result = $this->write(
            $this->manager,
            'moodle_add_cohort_enrolment',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(['Year 9', 3], [$result['cohort'], $result['enrolled_users']]);
        foreach ($members as $member) {
            $this->assertTrue(is_enrolled($context, $member));
            $this->assertTrue(user_has_role_assignment(
                $member->id,
                $DB->get_field('role', 'id', ['shortname' => 'student']),
                $context->id
            ));
        }
        // Moodle keeps it in step: someone added to the cohort later is enrolled too.
        $late = $generator->create_user();
        cohort_add_member($cohort->id, $late->id);
        $this->assertTrue(is_enrolled($context, $late));
        $this->refused('already_synchronised', $this->manager, 'moodle_add_cohort_enrolment', $arguments);
        $listed = $this->call_tool($this->manager, 'moodle_list_cohorts', ['course_id' => $this->id])['structuredContent'];
        $this->assertTrue(array_column($listed['cohorts'], null, 'name')['Year 9']['synchronised']);
        $methods = $this->call_tool(
            $this->manager,
            'moodle_list_enrolment_methods',
            ['course_id' => $this->id]
        )['structuredContent'];
        $this->assertContains('cohort', array_column($methods['methods'], 'kind'));
    }

    public function test_learning_plan_and_site_summary(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $framework = $generator->create_framework();
        $competency = $generator->create_competency(['competencyframeworkid' => $framework->get('id'),
            'shortname' => 'Microscopy']);
        $learner = (int) $this->learneruser->id;
        $arguments = ['name' => 'Year one', 'user_id' => $learner, 'description' => 'Aim **high**.',
            'due_date' => '2035-06-30T00:00:00Z',
            'competency_ids' => [(int) $competency->get('id')]];

        // A teacher has no say over another user's learning plans; the answer is the same as for a missing user.
        foreach ([$learner, 99999999] as $userid) {
            $this->refused(
                'user_not_accessible',
                $this->teacher,
                'moodle_create_learning_plan',
                ['user_id' => $userid] + $arguments
            );
        }
        $this->refused('user_not_accessible', $this->manager, 'moodle_create_learning_plan', ['user_id' => 99999999] + $arguments);
        $this->refused(
            'competency_not_found',
            $this->manager,
            'moodle_create_learning_plan',
            ['competency_ids' => [99999999]] + $arguments
        );
        $this->refused(
            'invalid_arguments',
            $this->manager,
            'moodle_create_learning_plan',
            ['due_date' => '2020-01-01T00:00:00Z'] + $arguments
        );
        $this->assertSame(0, $DB->count_records('competency_plan'));
        $result = $this->write($this->manager, 'moodle_create_learning_plan', $arguments);
        $this->assertSame([$learner, 1], [$result['user_id'], $result['competencies']]);
        $plan = $DB->get_record('competency_plan', ['id' => $result['plan_id']], '*', MUST_EXIST);
        $this->assertEquals([$learner, \core_competency\plan::STATUS_ACTIVE], [$plan->userid, $plan->status]);
        $this->assertStringContainsString('<strong>high</strong>', $plan->description);
        // The learner sees it.
        $seen = $this->call_tool($this->learner, 'moodle_list_learning_plans', [])['structuredContent'];
        $this->assertSame(['Year one'], array_column($seen['plans'], 'name'));
        $this->assertSame(['Microscopy'], array_column($seen['plans'][0]['competencies'], 'short_name'));

        // Site summary: figures only, for people who may view site reports.
        $this->refused('permission_denied', $this->teacher, 'moodle_get_site_summary', []);
        $summary = $this->call_tool($this->manager, 'moodle_get_site_summary', [])['structuredContent'];
        $this->assertSame($DB->count_records_select('course', 'id <> 1'), $summary['courses']['total']);
        $this->assertGreaterThanOrEqual(4, $summary['users']['total']);
        $this->assertSame(0, $summary['users']['suspended']);
        $this->assertGreaterThanOrEqual(2, $summary['enrolments']);
        $this->assertNotEmpty($summary['top_level_categories']);
        $this->assertStringNotContainsString($this->teacheruser->email, json_encode($summary));
    }

    public function test_restore_from_a_backup_file(): void {
        global $DB;

        $this->getDataGenerator()->create_module('page', ['course' => $this->id, 'name' => 'Syllabus']);
        $this->write($this->manager, 'moodle_backup_course', ['course_id' => $this->id]);
        $this->write($this->teacher, 'moodle_backup_course', ['course_id' => $this->id]);
        $this->runAdhocTasks('\local_aiintegration\task\run_job');

        // A manager's backup may hold user data, so Moodle keeps it in the course's backup area; a teacher's goes to
        // their private area. Each is listed for the person who may restore from it.
        $this->assertSame([], $this->call_tool($this->manager, 'moodle_list_backup_files', [])['structuredContent']['files']);
        $files = $this->call_tool(
            $this->manager,
            'moodle_list_backup_files',
            ['course_id' => $this->id]
        )['structuredContent']['files'];
        $this->assertCount(1, $files);
        $this->assertSame('course', $files[0]['area']);
        $this->assertStringEndsWith('.mbz', $files[0]['name']);
        $theirs = $this->call_tool($this->teacher, 'moodle_list_backup_files', [])['structuredContent']['files'];
        $this->assertCount(1, $theirs);
        $this->assertSame('private', $theirs[0]['area']);
        $this->assertNotEquals($files[0]['id'], $theirs[0]['id']);
        $this->refused('permission_denied', $this->learner, 'moodle_list_backup_files', ['course_id' => $this->id]);

        $arguments = ['full_name' => 'From a file', 'short_name' => 'FILE1', 'category_id' => (int) $this->course->category];
        // Someone else's backup file, a file that is not a backup, a missing file: all the same answer.
        $other = get_file_storage()->create_file_from_string(['contextid' => \context_course::instance($this->id)->id,
            'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'x.mbz'], 'x');
        foreach ([$theirs[0]['id'], (int) $other->get_id(), 99999999] as $fileid) {
            $this->refused('backup_not_found', $this->manager, 'moodle_restore_course', ['backup_file_id' => $fileid] + $arguments);
        }
        $this->refused('invalid_arguments', $this->manager, 'moodle_restore_course', $arguments);
        $this->refused(
            'invalid_arguments',
            $this->manager,
            'moodle_restore_course',
            ['backup_file_id' => $files[0]['id'], 'backup_job_id' => 1] + $arguments
        );

        [, $queued] = $this->write_confirmed(
            $this->manager,
            'moodle_restore_course',
            ['backup_file_id' => $files[0]['id']] + $arguments
        );
        ob_start();
        $this->runAdhocTasks('\local_aiintegration\task\run_job');
        ob_end_clean();
        $status = $this->call_tool($this->manager, 'moodle_get_job_status', ['job_id' => $queued['job_id']])['structuredContent'];
        $this->assertSame('done', $status['status'], json_encode($status));
        $copy = $DB->get_record('course', ['id' => $status['result']['new_course_id']], '*', MUST_EXIST);
        $this->assertSame(['From a file', 'FILE1'], [$copy->fullname, $copy->shortname]);
        $names = array_map(fn($cm) => $cm->name, get_fast_modinfo($copy->id)->get_cms());
        $this->assertContains('Syllabus', $names);
    }
}
