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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_lesson_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_feedback_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_database_field::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_database_entry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\save_wiki_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_workshop_criteria::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\switch_workshop_phase::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\lesson::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\wiki::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\workshop::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\h5pactivity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\scorm::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\packages::class)]
/**
 * Tests for lesson, feedback, database, wiki, workshop, H5P and SCORM.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\add_lesson_page
 * @covers     \local_aiintegration\tools\core\add_feedback_question
 * @covers     \local_aiintegration\tools\core\add_database_field
 * @covers     \local_aiintegration\tools\core\add_database_entry
 * @covers     \local_aiintegration\tools\core\save_wiki_page
 * @covers     \local_aiintegration\tools\core\add_workshop_criteria
 * @covers     \local_aiintegration\tools\core\switch_workshop_phase
 * @covers     \local_aiintegration\tools\modules\lesson
 * @covers     \local_aiintegration\tools\modules\feedback
 * @covers     \local_aiintegration\tools\modules\data
 * @covers     \local_aiintegration\tools\modules\wiki
 * @covers     \local_aiintegration\tools\modules\workshop
 * @covers     \local_aiintegration\tools\modules\h5pactivity
 * @covers     \local_aiintegration\tools\modules\scorm
 * @covers     \local_aiintegration\tools\packages
 */
final class activity_types_test extends mcp_testcase {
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

    /** @var string Read and write token of a manager of the course's category. */
    private string $manager;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        set_config('enabledtoolsets', implode(',', registry\registry::OPTIONAL_TOOLSETS), 'local_aiintegration');
        set_config('confirmwrites', 0, 'local_aiintegration');
        set_config('maxuploadbytes', 1048576, 'local_aiintegration');
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$this->learneruser] = $this->create_teacher();
        $this->getDataGenerator()->enrol_user($this->learneruser->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser, manager::SCOPE_WRITE);
        $manager = $this->getDataGenerator()->create_user();
        role_assign(
            $DB->get_field('role', 'id', ['shortname' => 'manager']),
            $manager->id,
            \context_coursecat::instance($this->course->category)->id
        );
        [, $this->manager] = $this->create_token($manager, manager::SCOPE_WRITE);
    }

    /**
     * Create an activity with a tool and return its course module id and instance id.
     *
     * @param string $token Plaintext token.
     * @param string $tool Tool name.
     * @param array $arguments Arguments besides the course.
     * @return int[] [course module id, instance id]
     */
    private function create(string $token, string $tool, array $arguments): array {
        global $DB;
        $activity = $this->write($token, $tool, ['course_id' => $this->id] + $arguments)['activity'];
        return [$activity['cmid'], (int) $DB->get_field('course_modules', 'instance', ['id' => $activity['cmid']])];
    }

    /**
     * A sample package that ships with Moodle, as a tool argument.
     *
     * @param string $path Path below the Moodle code directory.
     * @param string|null $name File name to send, when not the real one.
     * @return array
     */
    private function package(string $path, ?string $name = null): array {
        global $CFG;
        return ['name' => $name ?? basename($path), 'content_base64' => base64_encode(file_get_contents($CFG->dirroot . $path))];
    }

    public function test_lesson(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');

        [$cmid, $lessonid] = $this->create($this->teacher, 'moodle_create_lesson', ['name' => 'Cell division',
            'description' => 'Work through it.', 'allow_retakes' => true, 'time_limit_minutes' => 30]);
        $record = $DB->get_record('lesson', ['id' => $lessonid], '*', MUST_EXIST);
        $this->assertEquals([1, 1800, 0, 100], [$record->retake, $record->timelimit, $record->practice, $record->grade]);

        $page = ['lesson_cmid' => $cmid];
        $first = $this->write($this->teacher, 'moodle_add_lesson_page', $page + ['type' => 'content', 'title' => 'Introduction',
            'content' => "# Mitosis\n\nCells *divide*.<script>x</script>"]);
        $this->assertSame(1, $first['position']);
        $this->write($this->teacher, 'moodle_add_lesson_page', $page + ['type' => 'multichoice', 'title' => 'Phases',
            'content' => 'Which phase comes first?', 'points' => 2, 'choices' => [
                ['text' => 'Prophase', 'correct' => true,
                    'feedback' => 'Right'], ['text' => 'Anaphase'], ['text' => 'Telophase']]]);
        $this->write($this->teacher, 'moodle_add_lesson_page', $page + ['type' => 'truefalse', 'title' => 'Statement',
            'content' => 'Mitosis produces four cells.', 'correct_answer' => false]);
        $this->write($this->teacher, 'moodle_add_lesson_page', $page + ['type' => 'shortanswer', 'title' => 'Name it',
            'content' => 'What divides the cytoplasm?', 'accepted_answers' => ['cytokinesis']]);
        $last = $this->write($this->teacher, 'moodle_add_lesson_page', $page + ['type' => 'essay', 'title' => 'Explain',
            'content' => 'Explain why cells divide.', 'points' => 5]);
        $this->assertSame(5, $last['position']);

        // The pages are linked in the order they were added.
        $titles = [];
        $pages = $DB->get_records('lesson_pages', ['lessonid' => $lessonid]);
        $current = current(array_filter($pages, fn($p) => !$p->prevpageid));
        while ($current) {
            $titles[] = $current->title;
            $current = $pages[$current->nextpageid] ?? null;
        }
        $this->assertSame(['Introduction', 'Phases', 'Statement', 'Name it', 'Explain'], $titles);
        $bytitle = array_column($pages, null, 'title');
        $this->assertEquals([20, 3, 2, 1, 10], array_map(fn($title) => $bytitle[$title]->qtype, $titles));
        $this->assertStringContainsString('<em>divide</em>', $bytitle['Introduction']->contents);
        $this->assertStringNotContainsString('script', $bytitle['Introduction']->contents);

        // Answers: a correct one leads on and scores, a wrong one keeps the student on the page.
        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $bytitle['Phases']->id], 'id'));
        $this->assertEquals([LESSON_NEXTPAGE, LESSON_THISPAGE, LESSON_THISPAGE], array_column($answers, 'jumpto'));
        $this->assertEquals([2, 0, 0], array_column($answers, 'score'));
        $this->assertStringContainsString('Prophase', $answers[0]->answer);
        $this->assertStringContainsString('Right', $answers[0]->response);
        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $bytitle['Statement']->id], 'id'));
        $this->assertStringContainsString('False', $answers[0]->answer);
        $this->assertEquals([LESSON_NEXTPAGE, LESSON_THISPAGE], array_column($answers, 'jumpto'));
        $answers = array_values($DB->get_records('lesson_answers', ['pageid' => $bytitle['Introduction']->id], 'id'));
        $this->assertEquals([LESSON_NEXTPAGE], array_column($answers, 'jumpto'));
        $this->assertSame('cytokinesis', $DB->get_field('lesson_answers', 'answer', ['pageid' => $bytitle['Name it']->id]));

        $count = $DB->count_records('lesson_pages');
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_add_lesson_page',
            $page + ['type' => 'content', 'title' => 'Graffiti', 'content' => 'x']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_lesson_page',
            $page + ['type' => 'multichoice', 'title' => 'Bad', 'content' => 'x', 'choices' => [['text' => 'A'], ['text' => 'B']]]
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_lesson_page',
            $page + ['type' => 'truefalse', 'title' => 'Bad', 'content' => 'x']
        );
        $other = $this->getDataGenerator()->create_module('page', ['course' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_lesson_page',
            ['lesson_cmid' => (int) $other->cmid, 'type' => 'content', 'title' => 'x', 'content' => 'x']
        );
        $this->assertSame($count, $DB->count_records('lesson_pages'));
    }

    public function test_feedback(): void {
        global $DB;

        [$cmid, $feedbackid] = $this->create($this->teacher, 'moodle_create_feedback', ['name' => 'Course evaluation',
            'anonymous' => false, 'thank_you_message' => 'Thanks a lot<script>x</script>', 'close_date' => '2031-01-01T00:00:00Z']);
        $record = $DB->get_record('feedback', ['id' => $feedbackid], '*', MUST_EXIST);
        $this->assertEquals(2, $record->anonymous);
        $this->assertEquals(strtotime('2031-01-01T00:00:00Z'), $record->timeclose);
        $this->assertStringContainsString('Thanks a lot', $record->page_after_submit);
        $this->assertStringNotContainsString('script', $record->page_after_submit);

        $item = ['feedback_cmid' => $cmid];
        $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'label', 'question' => 'About the course']);
        $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'multichoice',
            'question' => 'How was the pace?', 'options' => ['Too slow', 'Right', 'Too fast'], 'required' => true]);
        $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'multichoice',
            'question' => 'Which topics did you like?', 'options' => ['Cells', 'Genes'], 'allow_multiple' => true]);
        $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'number',
            'question' => 'Hours per week?', 'minimum' => 0, 'maximum' => 40]);
        $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'text', 'question' => 'One word?']);
        $last = $this->write($this->teacher, 'moodle_add_feedback_question', $item + ['type' => 'longtext',
            'question' => 'Anything else?']);
        $this->assertSame(6, $last['position']);

        $items = array_values($DB->get_records('feedback_item', ['feedback' => $feedbackid], 'position'));
        $this->assertSame(['label', 'multichoice', 'multichoice', 'numeric', 'textfield', 'textarea'], array_column($items, 'typ'));
        $this->assertEquals([1, 2, 3, 4, 5, 6], array_column($items, 'position'));
        $this->assertSame('r>>>>>Too slow|Right|Too fast', $items[1]->presentation);
        $this->assertSame('c>>>>>Cells|Genes', $items[2]->presentation);
        $this->assertSame('0|40', $items[3]->presentation);
        $this->assertEquals([0, 1, 0, 0, 0, 0], array_column($items, 'required'));
        $this->assertEquals([0, 1, 1, 1, 1, 1], array_column($items, 'hasvalue'));
        $this->assertStringContainsString('About the course', $items[0]->presentation);
        $this->assertSame('How was the pace?', $items[1]->name);

        // Moodle's own completion code accepts a student's answers to these items.
        $cm = get_coursemodule_from_id('feedback', $cmid);
        $this->setUser($this->learneruser);
        $completion = new \mod_feedback_completion($record, $cm, $this->id);
        $this->assertTrue($completion->can_complete());
        $this->assertCount(6, $completion->get_items());
        $this->setUser(null);

        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_add_feedback_question',
            $item + ['type' => 'text', 'question' => 'Graffiti?']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_feedback_question',
            $item + ['type' => 'multichoice', 'question' => 'No options?']
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_feedback_question',
            $item + ['type' => 'multichoice', 'question' => 'Bad', 'options' => ['a|b', 'c']]
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_feedback_question',
            $item + ['type' => 'number', 'question' => 'Bad', 'minimum' => 5, 'maximum' => 1]
        );
        $this->assertSame(6, $DB->count_records('feedback_item'));
    }

    public function test_database(): void {
        global $DB;

        [$cmid, $dataid] = $this->create($this->teacher, 'moodle_create_database', ['name' => 'Species seen',
            'approval_required' => true]);
        $this->assertEquals(1, $DB->get_field('data', 'approval', ['id' => $dataid]));
        $this->refused(
            'no_fields',
            $this->teacher,
            'moodle_add_database_entry',
            ['database_cmid' => $cmid, 'values' => ['Species' => 'Robin']]
        );

        $field = ['database_cmid' => $cmid];
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'text', 'name' => 'Species',
            'required' => true]);
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'number', 'name' => 'Count']);
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'menu', 'name' => 'Habitat',
            'options' => ['Forest', 'Pond', 'Field']]);
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'checkbox', 'name' => 'Seen by',
            'options' => ['Eye', 'Binoculars', 'Camera']]);
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'date', 'name' => 'Date']);
        $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'textarea', 'name' => 'Notes']);
        $result = $this->write($this->teacher, 'moodle_add_database_field', $field + ['type' => 'url', 'name' => 'Link']);
        $this->assertSame(['Species', 'Count', 'Habitat', 'Seen by', 'Date', 'Notes', 'Link'], $result['fields_in_database']);
        $this->assertSame("Forest\nPond\nField", $DB->get_field('data_fields', 'param1', ['dataid' => $dataid,
            'name' => 'Habitat']));
        $this->assertEquals(1, $DB->get_field('data_fields', 'required', ['dataid' => $dataid, 'name' => 'Species']));

        $this->refused('field_exists', $this->teacher, 'moodle_add_database_field', $field + ['type' => 'text',
            'name' => 'Species']);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_add_database_field', $field + ['type' => 'menu',
            'name' => 'Bad']);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_database_field',
            $field + ['type' => 'text', 'name' => 'Bad [[name]]']
        );
        $this->refused('permission_denied', $this->learner, 'moodle_add_database_field', $field + ['type' => 'text',
            'name' => 'Mine']);
        $this->assertSame(7, $DB->count_records('data_fields'));

        // A student adds an entry; it waits for approval as the database requires.
        $entry = $this->write($this->learner, 'moodle_add_database_entry', ['database_cmid' => $cmid, 'values' => [
            'Species' => 'Robin', 'Count' => 3, 'Habitat' => 'Forest', 'Seen by' => ['Eye', 'Camera'], 'Date' => '2030-05-17',
            'Notes' => "Singing.\n<script>x</script>", 'Link' => 'https://example.com/robin']]);
        $this->assertFalse($entry['approved']);
        $this->assertEquals($this->learneruser->id, $DB->get_field('data_records', 'userid', ['id' => $entry['entry_id']]));
        $stored = $DB->get_records_sql_menu('SELECT f.name, c.content FROM {data_content} c JOIN {data_fields} f ON f.id = c.fieldid
            WHERE c.recordid = ?', [$entry['entry_id']]);
        $this->assertSame('Robin', $stored['Species']);
        $this->assertEquals(3, $stored['Count']);
        $this->assertSame('Forest', $stored['Habitat']);
        $this->assertSame('Eye##Camera', $stored['Seen by']);
        $this->assertSame('2030-05-17', gmdate('Y-m-d', (int) $stored['Date']));
        $this->assertStringContainsString('Singing.', $stored['Notes']);
        $this->assertStringNotContainsString('<script', $stored['Notes']);
        $this->assertSame('https://example.com/robin', $stored['Link']);
        // The teacher's own entry is approved at once.
        $mine = $this->write(
            $this->teacher,
            'moodle_add_database_entry',
            ['database_cmid' => $cmid, 'values' => ['Species' => 'Wren']]
        );
        $this->assertTrue($mine['approved']);

        $records = $DB->count_records('data_records');
        $values = fn(array $values) => ['database_cmid' => $cmid, 'values' => $values];
        $this->refused('invalid_arguments', $this->learner, 'moodle_add_database_entry', $values(['Colour' => 'Red']));
        $this->refused(
            'invalid_arguments',
            $this->learner,
            'moodle_add_database_entry',
            $values(['Species' => 'Owl', 'Habitat' => 'Desert'])
        );
        $this->refused(
            'invalid_arguments',
            $this->learner,
            'moodle_add_database_entry',
            $values(['Species' => 'Owl', 'Seen by' => ['Eye', 'Telescope']])
        );
        $this->refused(
            'invalid_arguments',
            $this->learner,
            'moodle_add_database_entry',
            $values(['Species' => 'Owl', 'Count' => 'many'])
        );
        $this->refused(
            'invalid_arguments',
            $this->learner,
            'moodle_add_database_entry',
            $values(['Species' => 'Owl', 'Date' => 'not a date'])
        );
        // The required field is enforced by the Database module itself.
        $this->refused('entry_not_added', $this->learner, 'moodle_add_database_entry', $values(['Count' => 2]));
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        $this->refused('activity_not_accessible', $token, 'moodle_add_database_entry', $values(['Species' => 'Owl']));
        $this->assertSame($records, $DB->count_records('data_records'));
    }

    public function test_wiki(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/wiki/locallib.php');

        [$cmid, $wikiid] = $this->create($this->teacher, 'moodle_create_wiki', ['name' => 'Field notes',
            'first_page_title' => 'Start']);
        $wiki = $DB->get_record('wiki', ['id' => $wikiid], '*', MUST_EXIST);
        $this->assertSame(['Start', 'collaborative', 'html'], [$wiki->firstpagetitle, $wiki->wikimode, $wiki->defaultformat]);

        $first = $this->write($this->teacher, 'moodle_save_wiki_page', ['wiki_cmid' => $cmid, 'title' => 'Start',
            'content' => "Welcome. See [[Birds]].<script>x</script>"]);
        $this->assertTrue($first['created']);
        $this->assertSame(1, $first['version']);
        $page = wiki_get_page($first['page_id']);
        $this->assertStringContainsString('Welcome.', $page->cachedcontent);
        $this->assertStringNotContainsString('<script', $page->cachedcontent);
        // It is the page the wiki opens with.
        $subwiki = wiki_get_subwiki_by_group($wikiid, 0, 0);
        $this->assertEquals($first['page_id'], wiki_get_first_page($subwiki->id)->id);

        // A student writes the linked page and improves the first; the history keeps the earlier text.
        $birds = $this->write($this->learner, 'moodle_save_wiki_page', ['wiki_cmid' => $cmid, 'title' => 'Birds',
            'content' => 'Robins and wrens.']);
        $this->assertTrue($birds['created']);
        $this->assertEquals($this->learneruser->id, $DB->get_field(
            'wiki_versions',
            'userid',
            ['pageid' => $birds['page_id'], 'version' => 1]
        ));
        $again = $this->write($this->learner, 'moodle_save_wiki_page', ['wiki_cmid' => $cmid, 'title' => 'Start',
            'content' => 'Welcome to our notes. See [[Birds]].']);
        $this->assertFalse($again['created']);
        $this->assertSame($first['page_id'], $again['page_id']);
        $this->assertSame(2, $again['version']);
        $versions = $DB->get_records('wiki_versions', ['pageid' => $first['page_id']], 'version', 'version, content');
        $this->assertStringContainsString('Welcome. See', $versions[1]->content);
        $this->assertStringContainsString('our notes', $versions[2]->content);
        $this->assertSame(2, $DB->count_records('wiki_pages', ['subwikiid' => $subwiki->id]));

        $pages = $DB->count_records('wiki_pages');
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        $this->refused(
            'activity_not_accessible',
            $token,
            'moodle_save_wiki_page',
            ['wiki_cmid' => $cmid, 'title' => 'Start', 'content' => 'Spam']
        );
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/wiki:createpage', CAP_PROHIBIT, $role, \context_module::instance($cmid)->id);
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_save_wiki_page',
            ['wiki_cmid' => $cmid, 'title' => 'New page', 'content' => 'x']
        );
        $grouped = $this->getDataGenerator()->create_module('wiki', ['course' => $this->id, 'groupmode' => SEPARATEGROUPS]);
        $this->refused(
            'wiki_not_supported',
            $this->teacher,
            'moodle_save_wiki_page',
            ['wiki_cmid' => (int) $grouped->cmid, 'title' => 'x', 'content' => 'x']
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_wiki', ['course_id' => $this->id,
            'name' => 'No first page']);
        $this->assertSame($pages, $DB->count_records('wiki_pages'));

        // In an individual wiki each user writes their own.
        [$owncmid, $ownid] = $this->create($this->teacher, 'moodle_create_wiki', ['name' => 'Journal',
            'first_page_title' => 'Journal', 'mode' => 'individual']);
        $mine = $this->write($this->learner, 'moodle_save_wiki_page', ['wiki_cmid' => $owncmid, 'title' => 'Journal',
            'content' => 'Day one.']);
        $this->assertEquals($this->learneruser->id, $DB->get_field_sql('SELECT s.userid FROM {wiki_subwikis} s
            JOIN {wiki_pages} p ON p.subwikiid = s.id WHERE p.id = ?', [$mine['page_id']]));
    }

    public function test_workshop(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');

        [$cmid, $workshopid] = $this->create($this->teacher, 'moodle_create_workshop', ['name' => 'Peer review',
            'instructions_for_submission' => 'Submit your **essay**.', 'instructions_for_assessment' => 'Be fair.',
            'submissions_end' => '2031-01-10T00:00:00Z', 'assessments_end' => '2031-01-20T00:00:00Z',
            'grade_for_submission' => 70, 'grade_for_assessment' => 30]);
        $record = $DB->get_record('workshop', ['id' => $workshopid], '*', MUST_EXIST);
        $this->assertEquals([70, 30, \workshop::PHASE_SETUP], [(int) $record->grade, (int) $record->gradinggrade, $record->phase]);
        $this->assertSame('accumulative', $record->strategy);
        $this->assertStringContainsString('<strong>essay</strong>', $record->instructauthors);
        $this->assertEquals(strtotime('2031-01-20T00:00:00Z'), $record->assessmentend);
        // Two grade items, as for a workshop made in Moodle.
        $this->assertCount(2, \grade_item::fetch_all(['itemmodule' => 'workshop', 'iteminstance' => $workshopid]));
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_workshop', ['course_id' => $this->id, 'name' => 'Bad',
            'submissions_end' => '2031-02-01T00:00:00Z', 'assessments_start' => '2031-01-01T00:00:00Z']);

        $criteria = ['workshop_cmid' => $cmid, 'criteria' => [
            ['description' => 'Is the **argument** clear?<script>x</script>', 'max_grade' => 10, 'weight' => 2],
            ['description' => 'Are sources cited?'],
        ]];
        $this->refused('permission_denied', $this->learner, 'moodle_add_workshop_criteria', $criteria);
        $this->assertSame(0, $DB->count_records('workshopform_accumulative'));
        $result = $this->write($this->teacher, 'moodle_add_workshop_criteria', $criteria);
        $this->assertSame(2, $result['criteria']);
        $this->assertTrue($result['form_ready']);
        $stored = array_values($DB->get_records('workshopform_accumulative', ['workshopid' => $workshopid], 'sort'));
        $this->assertEquals([[1, 10, 2], [2, 10, 1]], array_map(fn($row) => [$row->sort, $row->grade, $row->weight], $stored));
        $this->assertStringContainsString('<strong>argument</strong>', $stored[0]->description);
        $this->assertStringNotContainsString('script', $stored[0]->description);
        $this->refused('criteria_exist', $this->teacher, 'moodle_add_workshop_criteria', $criteria);
        // Moodle's own code builds the assessment form from them.
        $cm = get_coursemodule_from_id('workshop', $cmid);
        $workshop = new \workshop($record, $cm, $this->course);
        $this->assertTrue($workshop->grading_strategy_instance()->form_ready());

        // Switching phase is previewed first, with a warning when nothing has been allocated.
        $switch = ['workshop_cmid' => $cmid, 'phase' => 'submission'];
        $this->refused('permission_denied', $this->learner, 'moodle_switch_workshop_phase', $switch);
        $confirmation = $this->preview($this->teacher, 'moodle_switch_workshop_phase', $switch);
        $this->assertStringContainsString('from the setup phase to the submission phase', $confirmation['preview']['action']);
        $this->assertEquals(\workshop::PHASE_SETUP, $DB->get_field('workshop', 'phase', ['id' => $workshopid]));
        $result = $this->write(
            $this->teacher,
            'moodle_switch_workshop_phase',
            $switch + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(['submission', 'setup'], [$result['phase'], $result['previous_phase']]);
        $this->assertEquals(\workshop::PHASE_SUBMISSION, $DB->get_field('workshop', 'phase', ['id' => $workshopid]));
        $this->refused('already_in_phase', $this->teacher, 'moodle_switch_workshop_phase', $switch);
        [$preview] = $this->write_confirmed(
            $this->teacher,
            'moodle_switch_workshop_phase',
            ['workshop_cmid' => $cmid, 'phase' => 'assessment']
        );
        $this->assertStringContainsString('No submissions have been allocated', implode(' ', $preview['notes']));

        // Once out of setup, the form is no longer defined here.
        [$othercmid] = $this->create($this->teacher, 'moodle_create_workshop', ['name' => 'Second']);
        $this->write_confirmed($this->teacher, 'moodle_switch_workshop_phase', ['workshop_cmid' => $othercmid,
            'phase' => 'submission']);
        $this->refused(
            'workshop_not_in_setup',
            $this->teacher,
            'moodle_add_workshop_criteria',
            ['workshop_cmid' => $othercmid] + $criteria
        );
    }

    public function test_scorm(): void {
        global $DB;

        $modules = $DB->count_records('course_modules');
        // Not a zip archive, the wrong extension, and archives that are not SCORM packages.
        $this->refused('invalid_file', $this->teacher, 'moodle_create_scorm', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => ['name' => 'course.zip', 'content_base64' => base64_encode('<?php echo 1;')]]);
        $this->refused('invalid_file', $this->teacher, 'moodle_create_scorm', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $this->package('/mod/scorm/tests/packages/validscorm.zip', 'course.exe')]);
        $this->refused('invalid_package', $this->teacher, 'moodle_create_scorm', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $this->package('/mod/scorm/tests/packages/invalid.zip')]);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_scorm', ['course_id' => $this->id, 'name' => 'Bad']);
        $this->refused('permission_denied', $this->learner, 'moodle_create_scorm', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $this->package('/mod/scorm/tests/packages/singlescobasic.zip')]);
        $this->assertSame($modules, $DB->count_records('course_modules'));
        $this->assertSame(0, $DB->count_records('scorm'));

        [$cmid, $scormid] = $this->create($this->teacher, 'moodle_create_scorm', ['name' => 'Safety training',
            'package' => $this->package('/mod/scorm/tests/packages/singlescobasic.zip')]);
        $scorm = $DB->get_record('scorm', ['id' => $scormid], '*', MUST_EXIST);
        $this->assertSame('singlescobasic.zip', $scorm->reference);
        $this->assertNotEmpty($scorm->launch);
        // Moodle unpacked the package and found something to play.
        $this->assertGreaterThan(0, $DB->count_records_select('scorm_scoes', "scorm = ? AND launch <> ''", [$scormid]));
        $files = get_file_storage()->get_area_files(\context_module::instance($cmid)->id, 'mod_scorm', 'content', 0, 'id', false);
        $this->assertGreaterThan(5, count($files));
        $seen = $this->call_tool($this->learner, 'moodle_get_activity', ['cmid' => $cmid]);
        $this->assertSame('scorm', $seen['structuredContent']['activity']['type']);
    }

    public function test_package_from_a_link(): void {
        global $CFG, $DB;

        // The blocked hosts and allowed ports a new Moodle site starts with.
        $CFG->curlsecurityblockedhosts = "127.0.0.0/8\n192.168.0.0/16\n10.0.0.0/8\n172.16.0.0/12\n0.0.0.0\nlocalhost\n"
            . "169.254.169.254\n0000::1";
        $CFG->curlsecurityallowedport = "443\n80";
        $arguments = ['course_id' => $this->id, 'name' => 'From a link', 'package_url' => 'https://93.184.216.34/card.h5p'];
        // Off unless the administrator allows it.
        $this->refused('package_url_not_allowed', $this->manager, 'moodle_create_h5p', $arguments);
        set_config('allowpackageurl', 1, 'local_aiintegration');

        // Only plain https links to a package, and never to an address the site blocks.
        foreach (
            ['http://93.184.216.34/card.h5p', 'ftp://93.184.216.34/card.h5p', 'file:///etc/passwd.h5p',
                'https://user:pw@93.184.216.34/card.h5p', 'card.h5p', 'https:///card.h5p'] as $url
        ) {
            $this->refused('invalid_arguments', $this->manager, 'moodle_create_h5p', ['package_url' => $url] + $arguments);
        }
        foreach (['https://93.184.216.34/card.zip', 'https://93.184.216.34/', 'https://93.184.216.34/x.php'] as $url) {
            $this->refused('invalid_file', $this->manager, 'moodle_create_h5p', ['package_url' => $url] + $arguments);
        }
        foreach (
            ['https://localhost/card.h5p', 'https://127.0.0.1/card.h5p', 'https://10.1.2.3/card.h5p',
                'https://192.168.1.10/card.h5p', 'https://169.254.169.254/card.h5p', 'https://93.184.216.34:8443/card.h5p'] as $url
        ) {
            $this->refused('package_url_blocked', $this->manager, 'moodle_create_h5p', ['package_url' => $url] + $arguments);
        }
        $this->refused(
            'invalid_arguments',
            $this->manager,
            'moodle_create_h5p',
            $arguments + ['package' => $this->package('/h5p/tests/fixtures/greeting-card.h5p')]
        );
        $this->assertSame(0, $DB->count_records('h5pactivity'));

        // What comes back has to be a package, within the size limit.
        \curl::mock_response('<html>Please sign in</html>');
        $this->refused('invalid_file', $this->manager, 'moodle_create_h5p', $arguments);
        set_config('maxpackagebytes', 1000, 'local_aiintegration');
        \curl::mock_response(file_get_contents($CFG->dirroot . '/h5p/tests/fixtures/greeting-card.h5p'));
        $this->refused('invalid_file', $this->manager, 'moodle_create_h5p', $arguments);
        $this->assertSame(0, $DB->count_records('h5pactivity'));
        set_config('maxpackagebytes', 20971520, 'local_aiintegration');

        \curl::mock_response(file_get_contents($CFG->dirroot . '/h5p/tests/fixtures/greeting-card.h5p'));
        [$cmid] = $this->create($this->manager, 'moodle_create_h5p', array_diff_key($arguments, ['course_id' => 1]));
        $files = get_file_storage()->get_area_files(
            \context_module::instance($cmid)->id,
            'mod_h5pactivity',
            'package',
            0,
            'id',
            false
        );
        $this->assertSame('card.h5p', reset($files)->get_filename());
        $this->assertSame(1, $DB->count_records('h5p'));

        \curl::mock_response(file_get_contents($CFG->dirroot . '/mod/scorm/tests/packages/singlescobasic.zip'));
        $this->create(
            $this->teacher,
            'moodle_create_scorm',
            ['name' => 'Linked training', 'package_url' => 'https://93.184.216.34/training.zip']
        );
        $this->assertSame(1, $DB->count_records('scorm'));
        // The link is in the audit log, as a length only.
        $this->assertStringNotContainsString('93.184.216.34', json_encode($DB->get_records('local_aiintegration_audit')));
    }

    /**
     * This test comes last on purpose: within one PHP process, Moodle's H5P code refuses a package with a not yet
     * installed content type once another package has been refused. Separate web requests are not affected.
     */
    public function test_h5p(): void {
        global $DB;

        $card = ['name' => 'Greeting', 'package' => $this->package('/h5p/tests/fixtures/greeting-card.h5p')];
        $modules = $DB->count_records('course_modules');

        $this->refused('invalid_file', $this->teacher, 'moodle_create_h5p', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $this->package('/h5p/tests/fixtures/unzippable.h5p')]);
        $this->refused('invalid_file', $this->teacher, 'moodle_create_h5p', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $this->package('/h5p/tests/fixtures/greeting-card.h5p', 'card.zip')]);
        $this->refused('permission_denied', $this->learner, 'moodle_create_h5p', ['course_id' => $this->id] + $card);
        $this->assertSame($modules, $DB->count_records('course_modules'));

        // A manager may install the content type a package brings; after that a teacher can use it too.
        [$cmid, $instance] = $this->create($this->manager, 'moodle_create_h5p', $card);
        $this->assertSame('Greeting', $DB->get_field('h5pactivity', 'name', ['id' => $instance]));
        $this->assertSame(1, $DB->count_records('h5p'));
        $this->assertTrue($DB->record_exists('h5p_libraries', ['machinename' => 'H5P.GreetingCard']));
        $file = current(get_file_storage()->get_area_files(
            \context_module::instance($cmid)->id,
            'mod_h5pactivity',
            'package',
            0,
            'id',
            false
        ));
        $this->assertSame('greeting-card.h5p', $file->get_filename());
        // The package is recorded as uploaded by the caller: Moodle trusts a package according to who owns it.
        $this->assertNotEmpty($file->get_userid());
        $this->assertEquals(
            $DB->get_field('local_aiintegration_token', 'userid', ['tokenhash' => hash('sha256', $this->manager)]),
            $file->get_userid()
        );
        $this->create($this->teacher, 'moodle_create_h5p', ['name' => 'Second greeting'] + $card);
        $this->assertSame(2, $DB->count_records('h5pactivity'));

        // A teacher may not install a content type, so a package that needs a new one is refused and nothing is left behind.
        $libraries = $DB->count_records('h5p_libraries');
        $modules = $DB->count_records('course_modules');
        $message = $this->refused('invalid_package', $this->teacher, 'moodle_create_h5p', ['course_id' => $this->id,
            'name' => 'Blanks', 'package' => $this->package('/h5p/tests/fixtures/filltheblanks.h5p')]);
        $this->assertStringContainsString('no activity was created', $message);
        $this->assertSame($libraries, $DB->count_records('h5p_libraries'));
        $this->assertSame($modules, $DB->count_records('course_modules'));
        $this->assertSame(2, $DB->count_records('h5pactivity'));
    }
}
