# Phase 6 report: breadth

Phase 6 added a reference adapter for a real third-party plugin and the tier-3 built-in tools.

## What was built

- **Attendance adapter** (`examples/local_aiattendance`): a separate plugin that offers the third-party Attendance
  activity to AI assistants with three tools: list sessions, read a session's register, take attendance. It calls only
  the methods the Attendance plugin's own pages use. It shows what an adapter adds over the automatic web service
  route: the Attendance web service lets the caller name who took the attendance; the adapter always records the
  signed-in user, previews the change, and hides other groups' sessions.
- **Course copy** (`moodle_copy_course`): starts Moodle's own course copy into a new, hidden course, without people
  or their data.
- **Competencies and learning plans** (read only): `moodle_list_course_competencies`, `moodle_list_learning_plans`.
- **Course log** (`moodle_list_course_log`): the course Logs report without IP addresses.

The three new toolsets ("Course backup and copy", "Competencies and learning plans", "Course logs") are off by default.
The plugin now has 66 built-in tools; 47 are in toolsets that are on by default.

## Verification

- Plugin suite: 139 tests, 4212 assertions pass on Moodle 5.3 and 4.5.
- Attendance adapter suite (`local_aiattendance_testsuite`): 3 tests, 69 assertions pass on both, against the real
  Attendance plugin (its 4.5 and 5.3 branches). A CI step runs this on the 4.5 and 5.3 jobs.
- Code checker: no errors or warnings on either branch setting.
- SDK client on real 4.5 and 5.3 sites: took attendance through the adapter and read it back; a manager copied a
  course, Moodle's task runner made the copy, and the new course had the 15 activities and no participants; a teacher
  read the course log; a teacher was not offered the course copy tool.

## Not verified

- Competencies and learning plans were called on the real sites only where none were set up (empty results). Their
  content is covered by automated tests only.
- The Attendance adapter was not tested with Attendance's optional features: multiple status sets, temporary users,
  student self-marking, or sessions with automatic marking.
- Attendance branches for Moodle 5.0 and 5.1 exist but were not tested; there is none for 5.2.
- No second reference adapter (for example Custom Certificate) was written.

## Not built

- Restoring an uploaded backup file. Course copy covers reusing a course; restoring arbitrary files is left to Moodle.
- Changing competencies or learning plans, badges, certificates, site-wide reports and analytics.
- Lesson, Feedback, Database, Wiki, Workshop, H5P, SCORM and IMS content tools (see the Phase 5 report).

## Decisions taken that you may want to change

- Taking attendance always asks for confirmation, because attendance can count towards grades.
- The course log leaves out IP addresses and anonymous events.
- The copy never includes user data, even for users who could include it in Moodle.
