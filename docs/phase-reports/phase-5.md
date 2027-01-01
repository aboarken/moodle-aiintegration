# Phase 5 report: depth

Phase 5 added oversight pages for administrators, bulk changes, background jobs, and the tier-2 tools: grading, forum
reading and replying, messaging, course files, and four more activity types.

## What was built

- **Oversight pages** (Site administration > Reports > AI Integration): a dashboard with counts of tokens, requests,
  clients, most-used tools, most active users, failures and security events; the audit log with filters by user,
  course, tool, plugin, status and dates, and CSV export; and a page listing every active token, where a manager can
  revoke any of them.
- **Bulk changes**: `moodle_run_bulk` runs one of the create or update tools for up to 20 items. The whole batch is
  previewed and confirmed once. Each item has its own permission check and its own result; a failed item does not
  stop the others.
- **Background jobs**: `moodle_backup_course` queues a course backup and `moodle_get_job_status` reports on it. The
  job runs as the user who asked, and re-checks their permission when it runs.
- **Multi-course report**: `moodle_get_courses_report` summarises up to 20 courses the user can access.
- **Grading** (toolset "assessment", off by default): list and read assignment submissions, grade a submission with
  feedback, set a gradebook grade, list quiz results.
- **Forums and messages**: list discussions, read a discussion, reply to a post, send a personal message.
- **Course files**: list the files in File and Folder resources, and read text files.
- **More activity types** (toolset "moreactivities", off by default): create quiz, book, choice and glossary; add quiz
  questions of four types; list quiz questions; add book chapters and glossary entries.

The plugin now has 62 built-in tools; 47 are in toolsets that are on by default.

## Verification

- `vendor/bin/phpunit --testsuite local_aiintegration_testsuite`: 136 tests, 4063 assertions pass on Moodle 5.3
  (PostgreSQL 17) and Moodle 4.5 (PostgreSQL 16), PHP 8.3, with `--fail-on-warning` on 5.3.
- Moodle code checker (moodle standard, branches 405 and 503): no errors or warnings.
- The official MCP TypeScript SDK client, against real 4.5 and 5.3 sites, as an editing teacher: graded an assignment
  with feedback and read it back; overrode a gradebook grade; listed and read the announcements; sent a message; listed
  and read a course file; ran a bulk change of three items in which the one aimed at a course the teacher does not
  teach was refused and the other two were made; produced a multi-course report; queued a backup, ran Moodle's task
  runner, and saw the job finish with a backup file.
- Built a quiz with four questions through the client on both sites; then a student took it in a browser. Moodle marked
  the three automatically marked questions correct and left the essay for the teacher.
- Dashboard, audit log (filter and CSV download) and token pages were opened in a browser on both sites.
- Every tool that changes something has a test in which a user without the permission is refused and the database is
  unchanged afterwards.

## Not verified

- Replying to a forum post and adding book chapters, choice and glossary entries were not checked by a person looking
  at the result in a browser; the automated tests read the stored records, and the SDK client created them on real sites.
- The backup file was not restored to check its content.
- Assignment submissions with uploaded files: file names are covered by the code path but only online text was tested
  on real sites.
- Large courses: none of the list tools were measured with thousands of participants or files.
- Email delivery of forum replies and messages was not observed; tests use Moodle's message sink.

## Not built

Named in the original request and left out, with the reason:

- **Lesson, Feedback, Database, Wiki, Workshop, H5P, SCORM and IMS package** creation. The generic tools can read,
  rename, hide, move and delete them. Creating useful ones needs type-specific content tools (lesson pages, feedback
  items, database fields) that were not written. Package types need files of several megabytes, which an AI assistant
  cannot send as tool arguments; that needs an upload-by-link feature, which is also not built.
- **Editing the settings of quiz, book, choice and glossary** after creation.
- **Question bank management** outside a quiz, and question types other than the four listed.
- **Restoring a backup file.**

## Decisions taken that you may want to change

- Grading, the extra activity types and backup are off until an administrator ticks their toolsets.
- Grading through these tools is refused for anonymous marking, marking workflows, scales and rubrics.
- A multiple-answer quiz question takes marks off for wrong choices, so ticking everything scores zero.
- Questions are stored in the quiz's own question bank, not the course's.
- Files over 100 KB and non-text files (PDF, Word) are listed but their content is not returned.
