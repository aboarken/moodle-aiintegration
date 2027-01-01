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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\restore_course::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\add_course_competency::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\remove_course_competency::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\rate_course_competency::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\allocate_workshop_reviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\calculate_workshop_grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\remove_quiz_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_imscp::class)]
/**
 * Tests for course restore, competency changes, finishing a workshop, quiz changes, IMS packages and files by link.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\restore_course
 * @covers     \local_aiintegration\tools\core\add_course_competency
 * @covers     \local_aiintegration\tools\core\remove_course_competency
 * @covers     \local_aiintegration\tools\core\rate_course_competency
 * @covers     \local_aiintegration\tools\core\allocate_workshop_reviews
 * @covers     \local_aiintegration\tools\core\calculate_workshop_grades
 * @covers     \local_aiintegration\tools\core\remove_quiz_question
 * @covers     \local_aiintegration\tools\core\create_imscp
 */
final class advanced_test extends mcp_testcase {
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

    public function test_restore_course(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $generator->create_module('page', ['course' => $this->id, 'name' => 'Syllabus', 'section' => 1]);
        $generator->create_module('assign', ['course' => $this->id, 'name' => 'Essay', 'section' => 2]);
        $category = (int) $this->course->category;

        // The manager backs the course up, then restores the backup into a new course.
        $backup = $this->write($this->manager, 'moodle_backup_course', ['course_id' => $this->id]);
        $arguments = ['backup_job_id' => $backup['job_id'], 'full_name' => 'Biology 101 restored', 'short_name' => 'BIO101R',
            'category_id' => $category];
        // Not before the backup exists.
        $this->refused('backup_not_found', $this->manager, 'moodle_restore_course', $arguments);
        $this->runAdhocTasks('\local_aiintegration\task\run_job');

        $courses = $DB->count_records('course');
        $this->refused('short_name_taken', $this->manager, 'moodle_restore_course', ['short_name' => 'BIO101'] + $arguments);
        $this->refused(
            'category_not_accessible',
            $this->manager,
            'moodle_restore_course',
            ['category_id' => 99999999] + $arguments
        );
        // A teacher may not create courses, so is not offered the tool; another manager cannot use someone else's backup.
        $response = $this->legacy($this->teacher, 'tools/call', ['name' => 'moodle_restore_course', 'arguments' => $arguments]);
        $this->assertSame('Unknown tool: moodle_restore_course', $response->json['error']['message']);
        $second = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $second->id, \context_system::instance()->id);
        [, $secondtoken] = $this->create_token($second, manager::SCOPE_WRITE);
        $this->refused('backup_not_found', $secondtoken, 'moodle_restore_course', $arguments);

        $confirmation = $this->preview($this->manager, 'moodle_restore_course', $arguments);
        $this->assertStringContainsString('Biology 101 restored', $confirmation['preview']['action']);
        $this->assertSame($courses, $DB->count_records('course'));
        $queued = $this->write(
            $this->manager,
            'moodle_restore_course',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame('queued', $queued['job_status']);
        $this->assertSame($courses, $DB->count_records('course'));

        ob_start();
        $this->runAdhocTasks('\local_aiintegration\task\run_job');
        ob_end_clean();
        $status = $this->call_tool($this->manager, 'moodle_get_job_status', ['job_id' => $queued['job_id']])['structuredContent'];
        $this->assertSame('done', $status['status'], json_encode($status));
        $newid = $status['result']['new_course_id'];
        $copy = $DB->get_record('course', ['id' => $newid], '*', MUST_EXIST);
        $this->assertSame(['Biology 101 restored', 'BIO101R', '0'], [$copy->fullname, $copy->shortname, (string) $copy->visible]);
        $this->assertEquals($category, $copy->category);
        $names = [];
        foreach (get_fast_modinfo($newid)->get_cms() as $cm) {
            $names[] = $cm->name;
        }
        $this->assertContains('Syllabus', $names);
        $this->assertContains('Essay', $names);
        $this->assertCount(0, get_enrolled_users(\context_course::instance($newid)));
        $this->assertSame($courses + 1, $DB->count_records('course'));
    }

    public function test_competency_changes(): void {
        global $DB;

        $generator = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $framework = $generator->create_framework();
        $first = $generator->create_competency(['competencyframeworkid' => $framework->get('id'), 'shortname' => 'Microscopy']);
        $second = $generator->create_competency(['competencyframeworkid' => $framework->get('id'),
            'shortname' => 'Micro pipetting']);
        $learner = (int) $this->learneruser->id;

        // An editing teacher manages the competencies of their course; a student does not.
        $this->refused('ambiguous_competency', $this->teacher, 'moodle_add_course_competency', ['course_id' => $this->id,
            'search' => 'micro']);
        $this->refused('competency_not_found', $this->teacher, 'moodle_add_course_competency', ['course_id' => $this->id,
            'search' => 'zzz']);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_add_course_competency', ['course_id' => $this->id]);
        $added = $this->write($this->teacher, 'moodle_add_course_competency', ['course_id' => $this->id, 'search' => 'microsc']);
        $this->assertSame([(int) $first->get('id'), 'Microscopy', 1], [$added['competency_id'], $added['short_name'],
            $added['course_competencies']]);
        $this->write($this->teacher, 'moodle_add_course_competency', ['course_id' => $this->id,
            'competency_id' => (int) $second->get('id')]);
        $this->refused(
            'already_linked',
            $this->teacher,
            'moodle_add_course_competency',
            ['course_id' => $this->id, 'competency_id' => (int) $first->get('id')]
        );
        $listed = $this->call_tool(
            $this->teacher,
            'moodle_list_course_competencies',
            ['course_id' => $this->id]
        )['structuredContent'];
        $this->assertSame(['Microscopy', 'Micro pipetting'], array_column($listed['competencies'], 'short_name'));

        // Rating: by the name of a scale value, previewed first.
        $rate = ['course_id' => $this->id, 'competency_id' => (int) $first->get('id'), 'user_id' => $learner, 'rating' => 'b',
            'note' => 'Focused the slide unaided.'];
        $this->refused('invalid_arguments', $this->teacher, 'moodle_rate_course_competency', ['rating' => 'Brilliant'] + $rate);
        $confirmation = $this->preview($this->teacher, 'moodle_rate_course_competency', $rate);
        $this->assertSame(0, $DB->count_records('competency_usercompcourse', ['userid' => $learner]));
        $rated = $this->write(
            $this->teacher,
            'moodle_rate_course_competency',
            $rate + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        // The test framework's scale is A, B, C, D; the name is matched whatever its case.
        $this->assertSame('B', $rated['rating']);
        $this->assertEquals(2, $DB->get_field('competency_usercompcourse', 'grade', ['userid' => $learner,
            'courseid' => $this->id]));
        $this->assertIsBool($rated['proficient']);
        $seen = $this->call_tool(
            $this->learner,
            'moodle_list_course_competencies',
            ['course_id' => $this->id, 'user_id' => $learner]
        )['structuredContent'];
        $this->assertSame([$rated['proficient'], null], array_column($seen['competencies'], 'proficient'));
        // The note is kept as evidence, in the teacher's name.
        $evidence = $DB->get_records('competency_evidence', null, 'id DESC', '*', 0, 1);
        $this->assertStringContainsString('Focused the slide', reset($evidence)->note);
        $this->assertEquals($this->teacheruser->id, reset($evidence)->actionuserid);

        $this->refused('permission_denied', $this->learner, 'moodle_rate_course_competency', $rate);
        $this->refused(
            'competency_not_linked',
            $this->teacher,
            'moodle_rate_course_competency',
            ['competency_id' => 99999999] + $rate
        );
        $stranger = (int) $this->getDataGenerator()->create_user()->id;
        $this->refused('user_not_accessible', $this->teacher, 'moodle_rate_course_competency', ['user_id' => $stranger] + $rate);

        [$preview] = $this->write_confirmed(
            $this->teacher,
            'moodle_remove_course_competency',
            ['course_id' => $this->id, 'competency_id' => (int) $second->get('id')]
        );
        $this->assertStringContainsString('Micro pipetting', $preview['action']);
        $this->assertSame(1, $DB->count_records('competency_coursecomp', ['courseid' => $this->id]));
        $this->refused(
            'competency_not_linked',
            $this->teacher,
            'moodle_remove_course_competency',
            ['course_id' => $this->id, 'competency_id' => (int) $second->get('id')]
        );
        $this->refused(
            'permission_denied',
            $this->learner,
            'moodle_remove_course_competency',
            ['course_id' => $this->id, 'competency_id' => (int) $first->get('id')]
        );
        $this->assertSame(1, $DB->count_records('competency_coursecomp', ['courseid' => $this->id]));
    }

    public function test_a_complete_workshop(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');

        set_config('confirmwrites', 0, 'local_aiintegration');
        $generator = $this->getDataGenerator();
        $workshopgenerator = $generator->get_plugin_generator('mod_workshop');
        $students = [(int) $this->learneruser->id];
        for ($i = 0; $i < 4; $i++) {
            $students[] = (int) $generator->create_and_enrol($this->course, 'student')->id;
        }
        $created = $this->write($this->teacher, 'moodle_create_workshop', ['course_id' => $this->id, 'name' => 'Peer review',
            'grade_for_submission' => 80, 'grade_for_assessment' => 20])['activity'];
        $cmid = $created['cmid'];
        $workshopid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
        $this->write($this->teacher, 'moodle_add_workshop_criteria', ['workshop_cmid' => $cmid,
            'criteria' => [['description' => 'Clarity', 'max_grade' => 10]]]);
        $this->refused('nothing_to_allocate', $this->teacher, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid]);
        $this->write_confirmed($this->teacher, 'moodle_switch_workshop_phase', ['workshop_cmid' => $cmid, 'phase' => 'submission']);
        $submissions = [];
        foreach ($students as $student) {
            $submissions[$student] = $workshopgenerator->create_submission($workshopid, $student);
        }

        // Allocation: three reviewers each, nobody their own work, evenly spread.
        $this->refused('permission_denied', $this->learner, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid]);
        $result = $this->write($this->teacher, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid,
            'reviews_per_submission' => 3]);
        $this->assertSame([5, 15, 0], [$result['submissions'], $result['allocations_added'],
            $result['submissions_with_too_few_reviewers']]);
        $allocations = $DB->get_records_sql('SELECT a.id, a.reviewerid, s.authorid, a.submissionid FROM {workshop_assessments} a
            JOIN {workshop_submissions} s ON s.id = a.submissionid WHERE s.workshopid = ?', [$workshopid]);
        $this->assertCount(15, $allocations);
        foreach ($allocations as $allocation) {
            $this->assertNotEquals($allocation->authorid, $allocation->reviewerid);
            $this->assertContains((int) $allocation->reviewerid, $students);
        }
        $this->assertSame([3], array_values(array_unique(array_count_values(array_column($allocations, 'reviewerid')))));
        $this->assertSame([3], array_values(array_unique(array_count_values(array_column($allocations, 'submissionid')))));
        // Asking again adds nothing; asking for more tops up.
        $again = $this->write($this->teacher, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid,
            'reviews_per_submission' => 3]);
        $this->assertSame(0, $again['allocations_added']);
        $more = $this->write($this->teacher, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid,
            'reviews_per_submission' => 10]);
        $this->assertSame([5, 5], [$more['allocations_added'], $more['submissions_with_too_few_reviewers']]);

        // The students assess: Moodle's own strategy code stores a grade for each allocation.
        $this->write_confirmed($this->teacher, 'moodle_switch_workshop_phase', ['workshop_cmid' => $cmid, 'phase' => 'assessment']);
        $this->refused('workshop_phase', $this->teacher, 'moodle_calculate_workshop_grades', ['workshop_cmid' => $cmid]);
        $workshop = new \workshop(
            $DB->get_record('workshop', ['id' => $workshopid]),
            get_coursemodule_from_id('workshop', $cmid),
            $this->course
        );
        $strategy = $workshop->grading_strategy_instance();
        $dimension = $DB->get_field('workshopform_accumulative', 'id', ['workshopid' => $workshopid]);
        foreach (
            $DB->get_records_select('workshop_assessments', 'submissionid IN (SELECT id FROM {workshop_submissions}
                WHERE workshopid = ?)', [$workshopid]) as $assessment
        ) {
            $raw = $strategy->save_assessment($assessment, (object) ['nodims' => 1, 'dimensionid__idx_0' => $dimension,
                'gradeid__idx_0' => 0, 'grade__idx_0' => 8, 'peercomment__idx_0' => 'Fine']);
            $workshop->set_peer_grade($assessment->id, $raw);
        }

        $this->write_confirmed($this->teacher, 'moodle_switch_workshop_phase', ['workshop_cmid' => $cmid, 'phase' => 'evaluation']);
        $this->refused('workshop_phase', $this->teacher, 'moodle_allocate_workshop_reviews', ['workshop_cmid' => $cmid]);
        $this->refused('permission_denied', $this->learner, 'moodle_calculate_workshop_grades', ['workshop_cmid' => $cmid]);
        [, $grades] = $this->write_confirmed($this->teacher, 'moodle_calculate_workshop_grades', ['workshop_cmid' => $cmid]);
        $this->assertSame([5, 5], [$grades['submissions_graded'], $grades['reviewers_graded']]);
        $this->assertEquals(80, $DB->get_field('workshop_submissions', 'grade', ['id' => $submissions[$students[0]]]));

        // Nothing is in the gradebook until the workshop is closed.
        $gradebook = fn() => grade_get_grades(
            $this->id,
            'mod',
            'workshop',
            $workshopid,
            $students[0]
        )->items[0]->grades[$students[0]]->grade;
        $this->assertNull($gradebook());
        [$preview] = $this->write_confirmed($this->teacher, 'moodle_switch_workshop_phase', ['workshop_cmid' => $cmid,
            'phase' => 'closed']);
        $this->assertStringContainsString('gradebook', implode(' ', $preview['notes']));
        // 80% of the 80 points for the submission.
        $this->assertEquals(64, $gradebook());
    }

    public function test_quiz_changes(): void {
        global $DB;

        set_config('confirmwrites', 0, 'local_aiintegration');
        $quiz = $this->write($this->teacher, 'moodle_create_quiz', ['course_id' => $this->id, 'name' => 'Numbers'])['activity'];
        $cmid = $quiz['cmid'];
        $quizid = (int) $DB->get_field('course_modules', 'instance', ['id' => $cmid]);
        $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'truefalse',
            'question' => 'First?',
            'correct_answer' => true]);
        $numeric = $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'numerical',
            'question' => 'How many chromosomes has a human cell?', 'correct_number' => 46, 'tolerance' => 0.5, 'points' => 2]);
        $this->write($this->teacher, 'moodle_add_quiz_question', ['quiz_cmid' => $cmid, 'type' => 'essay', 'question' => 'Third?']);
        $this->assertSame('numerical', $DB->get_field('question', 'qtype', ['id' => $numeric['question_id']]));
        $answer = $DB->get_record('question_answers', ['question' => $numeric['question_id']], '*', MUST_EXIST);
        $this->assertEquals([46, 1], [$answer->answer, $answer->fraction]);
        $this->assertEquals(0.5, $DB->get_field('question_numerical', 'tolerance', ['question' => $numeric['question_id']]));
        $this->refused(
            'invalid_arguments',
            $this->teacher,
            'moodle_add_quiz_question',
            ['quiz_cmid' => $cmid, 'type' => 'numerical', 'question' => 'No number?']
        );
        // Moodle's own question engine marks answers to it.
        $question = \question_bank::load_question($numeric['question_id']);
        $this->assertEquals(1, $question->grade_response(['answer' => '46.4'])[0]);
        $this->assertEquals(0, $question->grade_response(['answer' => '47'])[0]);

        // Removing the middle question: previewed, the others move up, the total is recalculated.
        $this->refused('permission_denied', $this->learner, 'moodle_remove_quiz_question', ['quiz_cmid' => $cmid, 'position' => 2]);
        $this->refused('question_not_found', $this->teacher, 'moodle_remove_quiz_question', ['quiz_cmid' => $cmid,
            'position' => 9]);
        $confirmation = $this->preview($this->teacher, 'moodle_remove_quiz_question', ['quiz_cmid' => $cmid, 'position' => 2]);
        $this->assertStringContainsString('How many chromosomes', $confirmation['preview']['action']);
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quizid]));
        $result = $this->write(
            $this->teacher,
            'moodle_remove_quiz_question',
            ['quiz_cmid' => $cmid, 'position' => 2, 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertSame(2, $result['questions_in_quiz']);
        $this->assertEquals(2, $result['total_marks']);
        $listed = $this->call_tool($this->teacher, 'moodle_list_quiz_questions', ['quiz_cmid' => $cmid])['structuredContent'];
        $this->assertSame([[1, 'truefalse'], [2, 'essay']], array_map(
            fn($q) => [$q['position'], $q['type']],
            $listed['questions']
        ));
        // The question is still in the question bank.
        $this->assertTrue($DB->record_exists('question', ['id' => $numeric['question_id']]));
    }

    public function test_ims_package_and_file_from_a_link(): void {
        global $CFG, $DB;

        set_config('confirmwrites', 0, 'local_aiintegration');
        set_config('maxuploadbytes', 1048576, 'local_aiintegration');
        $package = fn(string $path, ?string $name = null) => ['name' => $name ?? basename($path),
            'content_base64' => base64_encode(file_get_contents($CFG->dirroot . $path))];

        // A zip archive without a table of contents is refused and nothing is left behind.
        $modules = $DB->count_records('course_modules');
        $this->refused('invalid_package', $this->teacher, 'moodle_create_imscp', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $package('/mod/scorm/tests/packages/invalid.zip')]);
        $this->refused('permission_denied', $this->learner, 'moodle_create_imscp', ['course_id' => $this->id, 'name' => 'Bad',
            'package' => $package('/mod/imscp/tests/packages/singlescobasic.zip')]);
        $this->assertSame($modules, $DB->count_records('course_modules'));
        $this->assertSame(0, $DB->count_records('imscp'));

        $created = $this->write($this->teacher, 'moodle_create_imscp', ['course_id' => $this->id, 'name' => 'Handbook',
            'package' => $package('/mod/imscp/tests/packages/singlescobasic.zip')])['activity'];
        $record = $DB->get_record('imscp', ['id' => $DB->get_field('course_modules', 'instance', ['id' => $created['cmid']])]);
        $this->assertNotEmpty(unserialize_array($record->structure));
        $files = get_file_storage()->get_area_files(
            \context_module::instance($created['cmid'])->id,
            'mod_imscp',
            'content',
            false,
            'id',
            false
        );
        $this->assertGreaterThan(3, count($files));

        // A File resource from a link: off by default, then within the site's file type and address rules.
        $CFG->curlsecurityblockedhosts = "127.0.0.0/8\n192.168.0.0/16\n10.0.0.0/8\n172.16.0.0/12\n0.0.0.0\nlocalhost\n"
            . "169.254.169.254";
        $CFG->curlsecurityallowedport = "443\n80";
        $arguments = ['course_id' => $this->id, 'name' => 'Handout', 'file_url' => 'https://93.184.216.34/docs/handout.pdf'];
        $this->refused('package_url_not_allowed', $this->teacher, 'moodle_create_file', $arguments);
        set_config('allowpackageurl', 1, 'local_aiintegration');
        $this->refused(
            'invalid_file',
            $this->teacher,
            'moodle_create_file',
            ['file_url' => 'https://93.184.216.34/run.exe'] + $arguments
        );
        $this->refused(
            'package_url_blocked',
            $this->teacher,
            'moodle_create_file',
            ['file_url' => 'https://127.0.0.1/a.pdf'] + $arguments
        );
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_file', $arguments + ['file' => ['name' => 'a.txt',
            'content_base64' => base64_encode('a')]]);
        $this->refused('invalid_arguments', $this->teacher, 'moodle_create_file', ['course_id' => $this->id, 'name' => 'Nothing']);
        \curl::mock_response("#!/bin/sh\nrm -rf /\n");
        $this->refused('invalid_file', $this->teacher, 'moodle_create_file', $arguments);
        $this->assertSame(0, $DB->count_records('resource'));

        \curl::mock_response('%PDF-1.4 handout');
        $file = $this->write($this->teacher, 'moodle_create_file', $arguments)['activity'];
        $stored = current(get_file_storage()->get_area_files(
            \context_module::instance($file['cmid'])->id,
            'mod_resource',
            'content',
            0,
            'id',
            false
        ));
        $this->assertSame(['handout.pdf', '%PDF-1.4 handout'], [$stored->get_filename(), $stored->get_content()]);
        $this->assertEquals($this->teacheruser->id, $stored->get_userid());
    }
}
