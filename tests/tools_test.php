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

use local_aiintegration\execution\schema_validator;
use local_aiintegration\registry\registry;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/mcp_testcase.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_current_user::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\list_my_courses::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\get_course_contents::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\permission\engine::class)]
/**
 * Tests for the built-in tools, run through the endpoint as different users.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\get_current_user
 * @covers     \local_aiintegration\tools\core\list_my_courses
 * @covers     \local_aiintegration\tools\core\get_course_contents
 * @covers     \local_aiintegration\permission\engine
 */
final class tools_test extends mcp_testcase {
    /**
     * Call a tool, expect success and check the result against the tool's output schema.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The structured content.
     */
    private function call_ok(string $token, string $name, array $arguments = []): array {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertFalse($result['isError'], $result['content'][0]['text']);
        $data = $result['structuredContent'];
        $this->assertSame($data, json_decode($result['content'][0]['text'], true));
        schema_validator::validate($data, registry::all()[$name]->output_schema(), 'result');
        return $data;
    }

    /**
     * Call a tool and expect it to fail.
     *
     * @param string $token Plaintext token.
     * @param string $name Tool name.
     * @param array $arguments Tool arguments.
     * @return array The error, with error and message members.
     */
    private function call_error(string $token, string $name, array $arguments = []): array {
        $result = $this->call_tool($token, $name, $arguments);
        $this->assertTrue($result['isError']);
        return json_decode($result['content'][0]['text'], true);
    }

    public function test_get_current_user(): void {
        global $CFG;

        [$user] = $this->create_teacher();
        [$other] = $this->create_teacher();
        [, $token] = $this->create_token($user);
        [, $othertoken] = $this->create_token($other, token\manager::SCOPE_WRITE);

        $data = $this->call_ok($token, 'moodle_get_current_user');
        $this->assertSame((int) $user->id, $data['user']['id']);
        $this->assertSame($user->username, $data['user']['username']);
        $this->assertSame(fullname($user), $data['user']['full_name']);
        $this->assertSame($CFG->wwwroot, $data['site']['url']);
        $this->assertSame('read', $data['access_token']['scope']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $data['access_token']['expires']);

        // Each token acts as its own owner, never as the user of the previous request.
        $data = $this->call_ok($othertoken, 'moodle_get_current_user');
        $this->assertSame((int) $other->id, $data['user']['id']);
        $this->assertSame('write', $data['access_token']['scope']);

        $error = $this->call_error($token, 'moodle_get_current_user', ['userid' => $other->id]);
        $this->assertSame('invalid_arguments', $error['error']);
    }

    public function test_list_my_courses(): void {
        $generator = $this->getDataGenerator();
        $category = $generator->create_category(['name' => 'Science & <b>Maths</b>']);
        [$user, $first] = $this->create_teacher(['fullname' => 'Alpha <i>course</i>', 'shortname' => 'A1',
            'category' => $category->id, 'startdate' => 1767225600, 'enddate' => 0]);
        $second = $generator->create_course(['fullname' => 'Beta course', 'visible' => 0]);
        $generator->enrol_user($user->id, $second->id, 'editingteacher');
        $third = $generator->create_course(['fullname' => 'Gamma course']);
        $generator->enrol_user($user->id, $third->id, 'student');
        // Hidden course in which the user is only a student: must not be listed.
        $hidden = $generator->create_course(['fullname' => 'Delta hidden', 'visible' => 0]);
        $generator->enrol_user($user->id, $hidden->id, 'student');
        // A course the user is not enrolled in.
        $generator->create_course(['fullname' => 'Epsilon other']);
        [, $token] = $this->create_token($user);

        $data = $this->call_ok($token, 'moodle_list_my_courses');
        $this->assertSame(['Alpha course', 'Beta course', 'Gamma course'], array_column($data['courses'], 'full_name'));
        $this->assertSame(3, $data['total']);
        $this->assertNull($data['next_offset']);
        $alpha = $data['courses'][0];
        $this->assertSame((int) $first->id, $alpha['id']);
        $this->assertSame('A1', $alpha['short_name']);
        $this->assertSame((int) $category->id, $alpha['category_id']);
        $this->assertSame('Science & Maths', $alpha['category_name']);
        $this->assertTrue($alpha['visible']);
        $this->assertSame('2026-01-01T00:00:00Z', $alpha['start_date']);
        $this->assertNull($alpha['end_date']);
        $this->assertStringContainsString('/course/view.php?id=' . $first->id, $alpha['url']);
        $this->assertFalse($data['courses'][1]['visible']);

        // Pagination.
        $page = $this->call_ok($token, 'moodle_list_my_courses', ['limit' => 2]);
        $this->assertSame(['Alpha course', 'Beta course'], array_column($page['courses'], 'full_name'));
        $this->assertSame(2, $page['next_offset']);
        $page = $this->call_ok($token, 'moodle_list_my_courses', ['limit' => 2, 'offset' => 2]);
        $this->assertSame(['Gamma course'], array_column($page['courses'], 'full_name'));
        $this->assertNull($page['next_offset']);
        $this->assertSame([], $this->call_ok($token, 'moodle_list_my_courses', ['offset' => 10])['courses']);

        // The administrator's page size limit wins over the requested one.
        set_config('maxpagesize', 1, 'local_aiintegration');
        $page = $this->call_ok($token, 'moodle_list_my_courses', ['limit' => 50]);
        $this->assertCount(1, $page['courses']);
        $this->assertSame(1, $page['next_offset']);

        foreach ([['limit' => 0], ['limit' => 101], ['offset' => -1], ['limit' => 'ten']] as $arguments) {
            $this->assertSame('invalid_arguments', $this->call_error($token, 'moodle_list_my_courses', $arguments)['error']);
        }
    }

    public function test_get_course_contents_as_teacher(): void {
        $generator = $this->getDataGenerator();
        [$user, $course] = $this->create_teacher(['fullname' => 'Biology', 'shortname' => 'BIO', 'numsections' => 2]);
        $page = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Welcome & intro',
            'intro' => '<p>Read <strong>this</strong> first.</p>']);
        $assign = $generator->create_module('assign', ['course' => $course->id, 'section' => 1, 'name' => 'Essay',
            'visible' => 0]);
        $label = $generator->create_module('label', ['course' => $course->id, 'section' => 2, 'intro' => 'A note']);
        [, $token] = $this->create_token($user);

        $data = $this->call_ok($token, 'moodle_get_course_contents', ['course_id' => (int) $course->id]);
        $this->assertSame((int) $course->id, $data['course']['id']);
        $this->assertSame('Biology', $data['course']['full_name']);
        $this->assertSame('topics', $data['course']['format']);
        $this->assertSame([0, 1, 2], array_column($data['sections'], 'number'));

        $sectionone = $data['sections'][1];
        $this->assertSame([(int) $page->cmid, (int) $assign->cmid], array_column($sectionone['activities'], 'cmid'));
        $this->assertSame(['page', 'assign'], array_column($sectionone['activities'], 'type'));
        $this->assertSame('Welcome & intro', $sectionone['activities'][0]['name']);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $page->cmid, $sectionone['activities'][0]['url']);
        // A teacher sees the hidden assignment, flagged as hidden.
        $this->assertTrue($sectionone['activities'][0]['visible']);
        $this->assertFalse($sectionone['activities'][1]['visible']);
        $this->assertArrayNotHasKey('description', $sectionone['activities'][0]);
        $this->assertArrayNotHasKey('summary', $sectionone);
        $this->assertSame((int) $label->cmid, $data['sections'][2]['activities'][0]['cmid']);
        $this->assertNull($data['sections'][2]['activities'][0]['url']);

        $data = $this->call_ok(
            $token,
            'moodle_get_course_contents',
            ['course_id' => (int) $course->id, 'include_descriptions' => true]
        );
        $this->assertSame('Read this first.', $data['sections'][1]['activities'][0]['description']);
        $this->assertArrayHasKey('summary', $data['sections'][1]);

        $rows = $this->audit(['eventtype' => 'tool_call', 'status' => 'success']);
        $this->assertEquals($course->id, end($rows)->courseid);
        $this->assertEquals(\context_course::instance($course->id)->id, end($rows)->contextid);
        $this->assertSame('{"course_id":' . $course->id . ',"include_descriptions":true}', end($rows)->argsummary);
    }

    public function test_get_course_contents_hides_what_the_user_cannot_see(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        // The user teaches one course, which gives access to the integration, and is a student in another.
        [$user] = $this->create_teacher();
        $course = $generator->create_course(['numsections' => 3]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $visible = $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Visible page']);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Hidden page',
            'visible' => 0]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 1, 'name' => 'Future page',
            'availability' => json_encode(\core_availability\tree::get_root_json(
                [\availability_date\condition::get_json('>=', time() + DAYSECS)],
                '&',
                false
            ))]);
        $generator->create_module('page', ['course' => $course->id, 'section' => 2, 'name' => 'In hidden section']);
        $DB->set_field('course_sections', 'visible', 0, ['course' => $course->id, 'section' => 2]);
        rebuild_course_cache($course->id, true);
        [, $token] = $this->create_token($user);

        $data = $this->call_ok(
            $token,
            'moodle_get_course_contents',
            ['course_id' => (int) $course->id, 'include_descriptions' => true]
        );
        $text = json_encode($data);
        $this->assertStringContainsString('Visible page', $text);
        foreach (['Hidden page', 'Future page', 'In hidden section'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
        $this->assertSame([0, 1, 3], array_column($data['sections'], 'number'));
        $this->assertSame([(int) $visible->cmid], array_column($data['sections'][1]['activities'], 'cmid'));

        // The teacher of that course sees all of it.
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        [, $teachertoken] = $this->create_token($teacher);
        $text = json_encode($this->call_ok($teachertoken, 'moodle_get_course_contents', ['course_id' => (int) $course->id]));
        foreach (['Visible page', 'Hidden page', 'Future page', 'In hidden section'] as $name) {
            $this->assertStringContainsString($name, $text);
        }
    }

    public function test_get_course_contents_denies_without_revealing_existence(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        [$user, $own] = $this->create_teacher();
        $notenrolled = $generator->create_course(['fullname' => 'Secret project']);
        $generator->create_module('page', ['course' => $notenrolled->id, 'name' => 'Secret page']);
        $hidden = $generator->create_course(['fullname' => 'Hidden course', 'visible' => 0]);
        $generator->enrol_user($user->id, $hidden->id, 'student');
        $suspended = $generator->create_course(['fullname' => 'Suspended enrolment']);
        $generator->enrol_user($user->id, $suspended->id, 'editingteacher', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $missing = $DB->get_field_sql('SELECT MAX(id) FROM {course}') + 100;
        [, $token] = $this->create_token($user);

        $messages = [];
        foreach ([$notenrolled->id, $hidden->id, $suspended->id, $missing, SITEID] as $courseid) {
            $courseid = (int) $courseid;
            $error = $this->call_error(
                $token,
                'moodle_get_course_contents',
                ['course_id' => $courseid, 'include_descriptions' => true]
            );
            $this->assertSame('course_not_accessible', $error['error']);
            $this->assertStringNotContainsString('Secret', json_encode($error));
            $messages[] = str_replace((string) $courseid, 'N', $error['message']);
        }
        $this->assertCount(1, array_unique($messages), 'Missing and forbidden courses must be indistinguishable.');
        $this->assertCount(5, $this->audit(['eventtype' => 'tool_call', 'status' => 'denied']));

        // Access follows enrolment changes immediately.
        $this->call_ok($token, 'moodle_get_course_contents', ['course_id' => (int) $own->id]);
        $other = $generator->create_and_enrol($notenrolled, 'editingteacher');
        [, $othertoken] = $this->create_token($other);
        $this->call_error($othertoken, 'moodle_get_course_contents', ['course_id' => (int) $own->id]);
        $generator->enrol_user($other->id, $own->id, 'student');
        $this->call_ok($othertoken, 'moodle_get_course_contents', ['course_id' => (int) $own->id]);

        foreach ([[], ['course_id' => '5'], ['course_id' => 0], ['course_id' => (int) $own->id, 'extra' => 1]] as $arguments) {
            $this->assertSame(
                'invalid_arguments',
                $this->call_error($token, 'moodle_get_course_contents', $arguments)['error']
            );
        }
    }
}
