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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\create_user::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\update_user::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\assign_role::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aiintegration\tools\core\unassign_role::class)]
/**
 * Tests for user accounts and roles.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiintegration\tools\core\create_user
 * @covers     \local_aiintegration\tools\core\update_user
 * @covers     \local_aiintegration\tools\core\assign_role
 * @covers     \local_aiintegration\tools\core\unassign_role
 */
final class user_admin_test extends mcp_testcase {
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

    public function test_create_user(): void {
        global $DB;

        $arguments = ['username' => 'nina.new', 'first_name' => 'Nina', 'last_name' => 'New', 'email' => 'nina@example.com'];
        $users = $DB->count_records('user');
        // A teacher is not offered the tool at all.
        $response = $this->legacy($this->teacher, 'tools/call', ['name' => 'moodle_create_user', 'arguments' => $arguments]);
        $this->assertSame('Unknown tool: moodle_create_user', $response->json['error']['message']);

        $this->refused('invalid_arguments', $this->manager, 'moodle_create_user', ['username' => 'Nina New'] + $arguments);
        $this->refused('invalid_arguments', $this->manager, 'moodle_create_user', ['email' => 'not an address'] + $arguments);
        $this->refused(
            'username_taken',
            $this->manager,
            'moodle_create_user',
            ['username' => $this->teacheruser->username] + $arguments
        );
        $this->refused('email_taken', $this->manager, 'moodle_create_user', ['email' => $this->teacheruser->email] + $arguments);

        $sink = $this->redirectEmails();
        $confirmation = $this->preview($this->manager, 'moodle_create_user', $arguments);
        $this->assertSame($users, $DB->count_records('user'));
        $this->assertCount(0, $sink->get_messages());
        $result = $this->write(
            $this->manager,
            'moodle_create_user',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $user = $DB->get_record('user', ['id' => $result['user_id']], '*', MUST_EXIST);
        $this->assertSame(
            ['nina.new', 'Nina', 'New', 'nina@example.com', 'manual'],
            [$user->username, $user->firstname, $user->lastname, $user->email, $user->auth]
        );
        $this->assertEquals(1, $user->confirmed);
        // Moodle generated a password, mailed it to the new user, and will make them change it.
        $mails = $sink->get_messages();
        $this->assertCount(1, $mails);
        $this->assertSame('nina@example.com', $mails[0]->to);
        $this->assertNotEmpty($user->password);
        $this->assertEquals(1, get_user_preferences('auth_forcepasswordchange', 0, $user->id));
        // The password is not in the answer, and the account has no access to anything yet.
        $this->assertSame('sent to the user by email', $result['password']);
        $this->assertCount(0, enrol_get_all_users_courses($user->id));
        $this->assertFalse($DB->record_exists('role_assignments', ['userid' => $user->id]));
        $this->assertSame($users + 1, $DB->count_records('user'));
    }

    public function test_update_user(): void {
        global $DB;

        $target = $this->getDataGenerator()->create_user(['firstname' => 'Olaf', 'lastname' => 'Old',
            'email' => 'olaf@example.com']);
        $id = (int) $target->id;
        $response = $this->legacy($this->teacher, 'tools/call', ['name' => 'moodle_update_user',
            'arguments' => ['user_id' => $id, 'suspended' => true]]);
        $this->assertSame('Unknown tool: moodle_update_user', $response->json['error']['message']);

        [$preview, $result] = $this->write_confirmed(
            $this->manager,
            'moodle_update_user',
            ['user_id' => $id, 'last_name' => 'Older', 'email' => 'olaf.older@example.com']
        );
        $this->assertSame(['last_name' => 'Older', 'email' => 'olaf.older@example.com'], $preview['changes']);
        $this->assertSame(['Olaf Older', 'olaf.older@example.com', false], [$result['full_name'], $result['email'],
            $result['suspended']]);
        $stored = $DB->get_record('user', ['id' => $id]);
        $this->assertSame(['Olaf', 'Older', $target->username], [$stored->firstname, $stored->lastname, $stored->username]);

        // Suspending: previewed, and the user's own token stops working at once.
        assign_capability(
            'local/aiintegration:use',
            CAP_ALLOW,
            $DB->get_field('role', 'id', ['shortname' => 'user']),
            \context_system::instance()->id
        );
        [, $token] = $this->create_token($target);
        $this->assertSame(200, $this->legacy($token, 'tools/list')->status);
        $confirmation = $this->preview($this->manager, 'moodle_update_user', ['user_id' => $id, 'suspended' => true]);
        $this->assertStringContainsString('signed out', $confirmation['preview']['effect']);
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $id]));
        $this->write(
            $this->manager,
            'moodle_update_user',
            ['user_id' => $id, 'suspended' => true, 'confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $id]));
        $this->assertSame(401, $this->legacy($token, 'tools/list')->status);
        $this->refused('nothing_to_change', $this->manager, 'moodle_update_user', ['user_id' => $id, 'suspended' => true]);
        $this->write_confirmed($this->manager, 'moodle_update_user', ['user_id' => $id, 'suspended' => false]);
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $id]));

        // Accounts that are off limits, and values that are not acceptable.
        $self = $DB->get_field('local_aiintegration_token', 'userid', ['tokenhash' => hash('sha256', $this->manager)]);
        foreach ([(int) $self, (int) get_admin()->id, (int) guest_user()->id] as $protected) {
            $this->refused('account_protected', $this->manager, 'moodle_update_user', ['user_id' => $protected,
                'suspended' => true]);
        }
        $this->refused('user_not_found', $this->manager, 'moodle_update_user', ['user_id' => 99999999, 'suspended' => true]);
        $this->refused('email_taken', $this->manager, 'moodle_update_user', ['user_id' => $id,
            'email' => $this->teacheruser->email]);
        $this->refused('invalid_arguments', $this->manager, 'moodle_update_user', ['user_id' => $id, 'email' => 'nope']);
        $this->refused('invalid_arguments', $this->manager, 'moodle_update_user', ['user_id' => $id, 'password' => 'x']);
        $this->refused('invalid_arguments', $this->manager, 'moodle_update_user', ['user_id' => $id, 'username' => 'root']);
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => get_admin()->id]));
        $this->assertSame('olaf.older@example.com', $DB->get_field('user', 'email', ['id' => $id]));
    }

    public function test_roles(): void {
        global $DB;

        $context = \context_course::instance($this->id);
        $learner = (int) $this->learneruser->id;
        $arguments = ['course_id' => $this->id, 'user_id' => $learner, 'role' => 'teacher'];
        $has = fn(string $shortname) => user_has_role_assignment(
            $learner,
            $DB->get_field('role', 'id', ['shortname' => $shortname]),
            $context->id
        );

        // An editing teacher may give the non-editing teacher role, previewed first.
        $this->refused('permission_denied', $this->learner, 'moodle_assign_role', $arguments);
        $confirmation = $this->preview($this->teacher, 'moodle_assign_role', $arguments);
        $this->assertFalse($has('teacher'));
        $result = $this->write(
            $this->teacher,
            'moodle_assign_role',
            $arguments + ['confirmation_id' => $confirmation['confirmation_id']]
        );
        $this->assertEqualsCanonicalizing(['student', 'teacher'], $result['roles']);
        $this->assertTrue($has('teacher'));
        $this->refused('already_assigned', $this->teacher, 'moodle_assign_role', $arguments);

        // Not a role above their own, not a made-up role, not for someone outside the course.
        foreach (['manager', 'coursecreator', 'admin', 'nosuchrole'] as $role) {
            $this->refused('role_not_assignable', $this->teacher, 'moodle_assign_role', ['role' => $role] + $arguments);
        }
        $this->assertFalse($has('manager'));
        $stranger = (int) $this->getDataGenerator()->create_user()->id;
        $this->refused('user_not_accessible', $this->teacher, 'moodle_assign_role', ['user_id' => $stranger] + $arguments);
        [$outsider] = $this->create_teacher();
        [, $token] = $this->create_token($outsider, manager::SCOPE_WRITE);
        $this->refused('course_not_accessible', $token, 'moodle_assign_role', $arguments);

        // Taking it away again: only roles given by hand, and not one's own.
        [, $result] = $this->write_confirmed($this->teacher, 'moodle_unassign_role', $arguments);
        $this->assertSame(['student'], $result['roles']);
        $this->assertFalse($has('teacher'));
        $this->assertTrue(is_enrolled($context, $learner));
        $this->refused('role_not_assigned', $this->teacher, 'moodle_unassign_role', $arguments);
        $this->refused(
            'account_protected',
            $this->teacher,
            'moodle_unassign_role',
            ['course_id' => $this->id, 'user_id' => (int) $this->teacheruser->id, 'role' => 'teacher']
        );
        $this->assertTrue(user_has_role_assignment(
            $this->teacheruser->id,
            $DB->get_field('role', 'id', ['shortname' => 'editingteacher']),
            $context->id
        ));
    }

    public function test_these_toolsets_are_off_by_default(): void {
        set_config('enabledtoolsets', config::DEFAULTS['enabledtoolsets'], 'local_aiintegration');
        $names = array_column($this->legacy($this->manager, 'tools/list')->json['result']['tools'], 'name');
        foreach (
            ['moodle_create_user', 'moodle_update_user', 'moodle_assign_role', 'moodle_delete_grouping',
                'moodle_add_self_enrolment', 'moodle_award_badge', 'moodle_restore_course'] as $name
        ) {
            $this->assertNotContains($name, $names);
        }
    }
}
