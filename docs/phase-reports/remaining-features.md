# Report: remaining features (release 0.9.0)

This release works through the list of things earlier reports named as not available.

## What was built

25 new tools and three extended ones. All new tools are in toolsets that are off until an administrator enables them.

| Area | Tools |
|---|---|
| Groupings | `moodle_create_grouping`, `moodle_set_grouping_groups`, `moodle_delete_grouping` |
| Calendar | `moodle_create_calendar_event`, `moodle_update_calendar_event`, `moodle_delete_calendar_event` |
| Enrolment methods | `moodle_list_enrolment_methods`, `moodle_set_enrolment_method_status`, `moodle_add_self_enrolment` |
| Badges | `moodle_list_badges`, `moodle_award_badge` |
| Gradebook structure | `moodle_create_grade_category`, `moodle_create_grade_item` |
| Restore | `moodle_restore_course` |
| Competencies | `moodle_add_course_competency`, `moodle_remove_course_competency`, `moodle_rate_course_competency` |
| Workshop | `moodle_allocate_workshop_reviews`, `moodle_calculate_workshop_grades` |
| Quiz | `moodle_remove_quiz_question`; numerical questions in `moodle_add_quiz_question` |
| Packages and files | `moodle_create_imscp`; `file_url` in `moodle_create_file` |
| Course format | `format` in `moodle_update_course` |
| User accounts and roles | `moodle_create_user`, `moodle_update_user`, `moodle_assign_role`, `moodle_unassign_role` |

The plugin now has 105 built-in tools; 47 are in toolsets that are on by default, as before.

## Verification

- PHPUnit: 168 tests, 6884 assertions pass on Moodle 5.3 and 4.5. Fourteen are new. The two sweeps (every tool as a
  teacher of another course; every changing tool as a student) cover the new tools and watch 37 database tables.
- Code checker: no errors or warnings on either branch setting.
- A complete workshop in an automated test: created, criteria set, five submissions, random allocation (three
  reviewers each, nobody their own work, everyone equally many), assessments stored by Moodle's strategy code, grades
  calculated, workshop closed, grades found in the gradebook.
- Real 4.5 and 5.3 sites through the MCP SDK client: grouping created and deleted; calendar event created, moved and
  deleted; enrolment methods listed, self enrolment added with a key and switched off; gradebook category and item
  created and graded; course format changed and changed back; numerical question added and a question removed; a role
  given and taken away, and a role above the teacher's own refused; a teacher not offered the user tools; a manager
  creating and suspending an account, and refused for the site administrator; a backup restored into a new course
  with all 27 activities.
- CI: the commit containing these tools passed on all seven jobs (Moodle 4.5, 5.0, 5.1, 5.2 and 5.3; PostgreSQL and
  MariaDB; PHP 8.1 to 8.4), including PHPUnit, Behat, the code checker and the package build.

## Not verified

- Awarding a badge, the competency changes, workshop allocation and grade calculation, IMS packages and File resources
  from a link were tested automatically only, not on the real sites.
- The email with a new user's password was captured by the test framework, not delivered by a mail server.
- Restore was tested with small courses. Large courses, and backups made on another Moodle version, were not tried.

## Still not available

The support matrix lists these with reasons. In short: writing H5P or SCORM content; reading PDF and Office files;
editing most content after it was added and the settings of the extra activity types; question bank management;
lesson branching; database file and picture fields; workshops with groups; role definitions and capability overrides;
deleting accounts and changing passwords; creating badges, competencies and learning plans; certificates; site-wide
reports. Some are deliberate (anything that changes what roles may do, or handles passwords); the rest are work that
was not done.

Also unchanged: only Claude Code and the MCP SDK client have been connected; only the Attendance plugin has been
tested as a third-party plugin; nothing has run behind Apache or nginx.

## Decisions taken that you may want to change

- The user account and role tools exist at all. They are off by default and always ask for confirmation, but they put
  account administration within reach of an assistant. Leave the toolset off if you do not want that.
- A new user's password is always generated and emailed by Moodle; there is no way to set one.
- Self enrolment is added with the site's default role for self enrolment; the role cannot be chosen.
- Restoring and copying never include users or their work.
- Workshop allocation is random; there is no way to allocate specific people.
