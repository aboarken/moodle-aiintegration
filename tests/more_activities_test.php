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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_quiz_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_quiz_attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_book_chapter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_glossary_entry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\quiz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\book::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\choice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\modules\glossary::class)]
/**
 * Tests for the optional activity types: quiz, book, choice and glossary.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\add_quiz_question
 * @covers     \local_aiintegration\tools\core\list_quiz_questions
 * @covers     \local_aiintegration\tools\core\list_quiz_attempts
 * @covers     \local_aiintegration\tools\core\add_book_chapter
 * @covers     \local_aiintegration\tools\core\add_glossary_entry
 * @covers     \local_aiintegration\tools\modules\quiz
 * @covers     \local_aiintegration\tools\modules\book
 * @covers     \local_aiintegration\tools\modules\choice
 * @covers     \local_aiintegration\tools\modules\glossary
 */
final class more_activities_test extends mcp_testcase {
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
        set_config('confirmwrites', 0, 'local_aiintegration');
        [$this->teacheruser, $this->course] = $this->create_teacher(['fullname' => 'Biology 101']);
        $this->id = (int) $this->course->id;
        [, $this->teacher] = $this->create_token($this->teacheruser, manager::SCOPE_WRITE);
        [$this->learneruser] = $this->create_teacher();
        $this->getDataGenerator()->enrol_user($this->learneruser->id, $this->id, 'student');
        [, $this->learner] = $this->create_token($this->learneruser, manager::SCOPE_WRITE);
    }

    public function test_quiz_with_questions_can_be_attempted(): void {
        global $DB;

        $quiz = $this->write($this->teacher, 'moodle_create_quiz', ['course_id' => $this->id, 'name' => 'Cells quiz',
            'description' => 'Ten minutes.', 'time_limit_minutes' => 10, 'attempts_allowed' => 2, 'max_grade' => 20])['activity'];
        $cmid = $quiz['cmid'];
        $record = $DB->get_record('quiz', ['id' => $DB->get_field('course_modules', 'instance', ['id' => $cmid])], '*', MUST_EXIST);
        $this->assertEquals(600, $record->timelimit);
        $this->assertEquals(2, $record->attempts);
        $this->assertEquals(20, $record->grade);
        $this->assertSame('deferredfeedback', $record->preferredbehaviour);
        // A quiz needs a section and review options, which the module creates with it.
        $this->assertTrue($DB->record_exists('quiz_sections', ['quizid' => $record->id]));
        $this->assertGreaterThan(0, (int) $record->reviewattempt);

        $single = $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'multichoice',
            'question' => 'Which organelle makes **energy**?<script>x</script>', 'points' => 2, 'choices' => [
                ['text' => 'Mitochondrion', 'correct' => true, 'feedback' => 'Yes'],
                ['text' => 'Nucleus'], ['text' => 'Ribosome']]]);
        $this->assertSame(1, $single['position']);
        $this->assertEquals(2, $single['total_marks']);
        $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'multichoice',
            'question' => 'Which are organelles?', 'choices' => [['text' => 'Nucleus', 'correct' => true],
                ['text' => 'Ribosome', 'correct' => true], ['text' => 'Femur'], ['text' => 'Tibia']]]);
        $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'truefalse',
            'question' => 'Plants have cell walls.', 'correct_answer' => true]);
        $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'shortanswer',
            'question' => 'What is the powerhouse of the cell?', 'accepted_answers' => ['mitochondria', 'mitochondrion']]);
        $last = $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'essay',
            'name' => 'Essay on osmosis', 'question' => 'Explain osmosis.', 'points' => 5]);
        $this->assertSame(5, $last['questions_in_quiz']);
        $this->assertEquals(10, $last['total_marks']);

        // What Moodle stored.
        $question = $DB->get_record('question', ['id' => $single['question_id']], '*', MUST_EXIST);
        $this->assertStringContainsString('<strong>energy</strong>', $question->questiontext);
        $this->assertStringNotContainsString('script', $question->questiontext);
        $this->assertSame('Which organelle makes energy?', $question->name);
        $answers = $DB->get_records('question_answers', ['question' => $question->id], 'id');
        $this->assertCount(3, $answers);
        $this->assertEquals([1.0, 0.0, 0.0], array_map(fn($answer) => (float) $answer->fraction, array_values($answers)));
        $this->assertEquals(1, $DB->get_field('qtype_multichoice_options', 'single', ['questionid' => $question->id]));
        // The questions live in the quiz's own question bank, not the course's.
        $category = $DB->get_field_sql('SELECT qbe.questioncategoryid FROM {question_versions} qv
            JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid WHERE qv.questionid = ?', [$question->id]);
        $this->assertEquals(\context_module::instance($cmid)->id, $DB->get_field(
            'question_categories',
            'contextid',
            ['id' => $category]
        ));

        $listed = $this->call_tool($this->teacher, 'moodle_list_quiz_questions', ['quiz_cmid' => $cmid])['structuredContent'];
        $this->assertSame(
            ['multichoice', 'multichoice', 'truefalse', 'shortanswer', 'essay'],
            array_column($listed['questions'], 'type')
        );
        $this->assertSame('Essay on osmosis', $listed['questions'][4]['name']);
        $this->assertSame('Plants have cell walls.', $listed['questions'][2]['text']);
        $this->assertEquals(10, $listed['quiz']['total_marks']);
        $this->assertFalse($listed['quiz']['has_attempts']);
        $this->assertStringNotContainsString('Mitochondrion', json_encode($listed));

        // The proof that the quiz is real: a student takes it and Moodle marks it.
        $quizobj = \mod_quiz\quiz_settings::create($record->id, $this->learneruser->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, time(), false, $this->learneruser->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, time());
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $responses = [];
        foreach ($attemptobj->get_slots() as $slot) {
            $qa = $attemptobj->get_question_attempt($slot);
            $responses[$slot] = match ($qa->get_question()->get_type_name() . $slot) {
                'multichoice1' => ['answer' => 'Mitochondrion'],
                'multichoice2' => ['Nucleus' => 1, 'Ribosome' => 1],
                'truefalse3' => ['answer' => 1],
                'shortanswer4' => ['answer' => 'Mitochondria'],
                default => ['answer' => 'Water moves.', 'answerformat' => FORMAT_HTML],
            };
        }
        $attemptobj->process_submitted_actions(time(), false, $responses);
        if (method_exists($attemptobj, 'process_submit')) {
            // Moodle 5.x: submitting and marking are separate steps.
            $attemptobj->process_submit(time(), false);
            \mod_quiz\quiz_attempt::create($attempt->id)->process_grade_submission(time());
        } else {
            $attemptobj->process_finish(time(), false);
        }
        // Moodle marked everything but the essay, which waits for the teacher, and every answer was right.
        $marked = \mod_quiz\quiz_attempt::create($attempt->id);
        $marks = [];
        foreach ($marked->get_slots() as $slot) {
            $marks[] = $marked->get_question_attempt($slot)->get_mark();
        }
        $this->assertEquals([2, 1, 1, 1, null], $marks);
        $this->assertSame('needsgrading', (string) $marked->get_question_attempt(5)->get_state());

        $results = $this->call_tool($this->teacher, 'moodle_list_quiz_attempts', ['quiz_cmid' => $cmid])['structuredContent'];
        $rows = array_column($results['participants'], null, 'user_id');
        $this->assertSame(1, $rows[(int) $this->learneruser->id]['attempts']);
        $this->assertEquals(20, $results['quiz']['max_grade']);

        // Once attempted, the structure is frozen.
        $this->refused(
            'quiz_has_attempts',
            $this->teacher,
            'moodle_add_quiz_question',
            ['quiz_cmid' => $cmid, 'type' => 'truefalse', 'question' => 'Late.', 'correct_answer' => false]
        );
        $this->assertSame(5, $DB->count_records('quiz_slots', ['quizid' => $record->id]));
    }

    public function test_quiz_tools_refuse(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $quiz = $generator->create_module('quiz', ['course' => $this->id]);
        $cmid = (int) $quiz->cmid;
        $question = ['quiz_cmid' => $cmid, 'type' => 'truefalse', 'question' => 'True?', 'correct_answer' => true];
        $questions = $DB->count_records('question');

        // Students cannot add questions, see them in advance, or see other people's results.
        $this->refused('permission_denied', $this->learner, 'moodle_add_quiz_question', $question);
        $this->refused('permission_denied', $this->learner, 'moodle_list_quiz_questions', ['quiz_cmid' => $cmid]);
        $this->refused('permission_denied', $this->learner, 'moodle_list_quiz_attempts', ['quiz_cmid' => $cmid]);
        $this->refused('permission_denied', $this->learner, 'moodle_create_quiz', ['course_id' => $this->id, 'name' => 'X']);

        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_quiz_question',
            ['correct_answer' => null, 'type' => 'multichoice'] + $question
        );
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_quiz_question',
            ['type' => 'multichoice', 'choices' => [['text' => 'A'], ['text' => 'B']]] + $question
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_add_quiz_question', ['type' => 'shortanswer'] + $question);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_add_quiz_question', ['type' => 'calculated'] + $question);
        $page = $generator->create_module('page', ['course' => $this->id]);
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_quiz_question',
            ['quiz_cmid' => (int) $page->cmid] + $question
        );
        $foreign = $generator->create_module('quiz', ['course' => $generator->create_course()->id]);
        $this->refused(
            'activity_not_accessible',
            $this->teacher,
            'moodle_add_quiz_question',
            ['quiz_cmid' => (int) $foreign->cmid] + $question
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_quiz', ['course_id' => $this->id, 'name' => 'X',
            'open_date' => '2030-02-01T00:00:00Z', 'close_date' => '2030-01-01T00:00:00Z']);
        $this->assertSame($questions, $DB->count_records('question'));
        $this->assertSame(0, $DB->count_records('quiz_slots'));

        // With confirmation switched on, adding a question is previewed first.
        set_config('confirmwrites', 1, 'local_aiintegration');
        $confirmation = $this->preview($this->teacher, 'moodle_add_quiz_question', $question);
        $this->assertSame(['Correct answer: true'], $confirmation['preview']['answers']);
        $this->assertSame($questions, $DB->count_records('question'));
    }

    public function test_book_choice_and_glossary(): void {
        global $DB;

        $book = $this->write($this->teacher, 'moodle_create_book', ['course_id' => $this->id, 'name' => 'Field guide'])['activity'];
        $first = $this->write($this->teacher, 'moodle_add_book_chapter', ['book_cmid' => $book['cmid'], 'title' => 'Birds',
            'content' => "# Birds\n\nThey *fly*.<script>x</script>"]);
        $second = $this->write($this->teacher, 'moodle_add_book_chapter', ['book_cmid' => $book['cmid'], 'title' => 'Owls',
            'content' => 'Night birds.', 'subchapter' => true]);
        $this->assertSame([1, 2], [$first['position'], $second['position']]);
        $chapters = array_values($DB->get_records('book_chapters', [], 'pagenum'));
        $this->assertSame(['Birds', 'Owls'], array_column($chapters, 'title'));
        $this->assertEquals([0, 1], array_column($chapters, 'subchapter'));
        $this->assertStringContainsString('<em>fly</em>', $chapters[0]->content);
        $this->assertStringNotContainsString('script', $chapters[0]->content);
        $empty = $this->write($this->teacher, 'moodle_create_book', ['course_id' => $this->id, 'name' => 'Empty'])['activity'];
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_book_chapter',
            ['book_cmid' => $empty['cmid'], 'title' => 'Sub', 'content' => 'x', 'subchapter' => true]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_add_book_chapter',
            ['book_cmid' => $book['cmid'], 'title' => 'Graffiti', 'content' => 'x']
        );
        $this->assertSame(2, $DB->count_records('book_chapters'));
        // The activity reader shows the chapters.
        $seen = $this->call_tool($this->learner, 'moodle_get_activity', ['cmid' => $book['cmid']]);
        $this->assertSame('book', $seen['structuredContent']['activity']['type']);

        $choice = $this->write($this->teacher, 'moodle_create_choice', ['course_id' => $this->id, 'name' => 'Field trip',
            'description' => 'Where shall we go?', 'options' => ['Zoo', 'Museum', 'Forest'], 'allow_multiple' => true])['activity'];
        $instance = $DB->get_field('course_modules', 'instance', ['id' => $choice['cmid']]);
        $this->assertSame(
            ['Zoo', 'Museum', 'Forest'],
            array_values($DB->get_fieldset_select('choice_options', 'text', 'choiceid = ? ORDER BY id', [$instance]))
        );
        $this->assertEquals(1, $DB->get_field('choice', 'allowmultiple', ['id' => $instance]));
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_create_choice',
            ['course_id' => $this->id, 'name' => 'Bad', 'options' => ['Same', 'Same']]
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_choice', ['course_id' => $this->id, 'name' => 'Bad']);

        $glossary = $this->write($this->teacher, 'moodle_create_glossary', ['course_id' => $this->id, 'name' => 'Terms',
            'students_can_add_entries_without_approval' => false])['activity'];
        $entry = $this->write($this->teacher, 'moodle_add_glossary_entry', ['glossary_cmid' => $glossary['cmid'],
            'term' => 'Osmosis', 'definition' => 'Movement of **water**.', 'aliases' => ['osmotic flow']]);
        $this->assertTrue($entry['approved']);
        $stored = $DB->get_record('glossary_entries', ['id' => $entry['entry_id']], '*', MUST_EXIST);
        $this->assertSame('Osmosis', $stored->concept);
        $this->assertEquals($this->teacheruser->id, $stored->userid);
        $this->assertStringContainsString('<strong>water</strong>', $stored->definition);
        $this->assertSame('osmotic flow', $DB->get_field('glossary_alias', 'alias', ['entryid' => $stored->id]));
        $this->refused(
            'duplicate_entry',
            $this->teacher,
            'moodle_add_glossary_entry',
            ['glossary_cmid' => $glossary['cmid'], 'term' => 'osmosis', 'definition' => 'Again.']
        );
        // A student's entry waits for approval, as the glossary was set up.
        $pending = $this->write(
            $this->learner,
            'moodle_add_glossary_entry',
            ['glossary_cmid' => $glossary['cmid'], 'term' => 'Diffusion', 'definition' => 'Spreading out.']
        );
        $this->assertFalse($pending['approved']);
        $this->assertEquals($this->learneruser->id, $DB->get_field('glossary_entries', 'userid', ['id' => $pending['entry_id']]));

        // Settings of these types are edited in Moodle; renaming and hiding still work.
        $this->refused(
            'settings_not_supported',
            $this->teacher,
            'moodle_update_activity',
            ['cmid' => $choice['cmid'], 'description' => 'Changed']
        );
        $this->write($this->teacher, 'moodle_update_activity', ['cmid' => $choice['cmid'], 'name' => 'Trip vote',
            'visible' => false]);
        $this->assertSame('Trip vote', $DB->get_field('choice', 'name', ['id' => $instance]));
        $this->assertSame(
            ['Zoo', 'Museum', 'Forest'],
            array_values($DB->get_fieldset_select('choice_options', 'text', 'choiceid = ? ORDER BY id', [$instance]))
        );
    }

    public function test_these_tools_need_their_toolset(): void {
        set_config('enabledtoolsets', config::DEFAULTS['enabledtoolsets'], 'local_aiintegration');
        $names = array_column($this->legacy($this->teacher, 'tools/list')->json['result']['tools'], 'name');
        foreach (['moodle_create_quiz', 'moodle_add_quiz_question', 'moodle_create_book', 'moodle_add_glossary_entry'] as $name) {
            $this->assertNotContains($name, $names);
        }
        $this->assertContains('moodle_create_page', $names);
        $response = $this->legacy($this->teacher, 'tools/call', [
            'name' => 'moodle_create_quiz',
            'arguments' => ['course_id' => $this->id, 'name' => 'X'],
        ]);
        $this->assertSame('Unknown tool: moodle_create_quiz', $response->json['error']['message']);
        $this->assertSame(0, $GLOBALS['DB']->count_records('quiz'));
    }
}
