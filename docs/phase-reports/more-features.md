# Report: more of the remaining features (release 0.10.0)

A further pass over the list of things the support matrix named as not available.

## What was built

| Area | Tools |
|---|---|
| The pieces inside activities | `moodle_list_activity_items`, `moodle_delete_activity_item`, `moodle_update_book_chapter`, for book chapters, lesson pages, feedback questions, database fields and glossary entries |
| Office documents | `moodle_get_file_text` now reads the text of `.docx`, `.pptx`, `.odt` and `.odp` files |
| Quiz | Matching questions in `moodle_add_quiz_question` |
| Cohorts | `moodle_list_cohorts`, `moodle_add_cohort_enrolment` |
| Learning plans | `moodle_create_learning_plan` |
| Backup files | `moodle_list_backup_files`; `moodle_restore_course` accepts a backup file that is already in Moodle |
| Site | `moodle_get_site_summary` |
| Course format | `social`, where enabled |

The plugin now has 113 built-in tools; 47 are in toolsets that are on by default, as before.

## Verification

- PHPUnit: 174 tests, 7396 assertions pass on Moodle 5.3 and 4.5. Six are new. The sweeps over every tool cover the
  new tools.
- Code checker: no errors or warnings on either branch setting.
- Real 4.5 and 5.3 sites through the MCP SDK client: book chapters listed, one rewritten, one deleted together with
  its subchapter; lesson pages, survey questions and database fields listed; a matching question added; a learning
  plan created; the site summary returned to a manager and refused to a teacher; backup files listed and a course
  restored from one, with all 27 activities.

## Not verified

- Office documents, cohort enrolment, and deleting lesson pages, survey questions, database fields and glossary
  entries were tested automatically only. The office documents in the tests were built by the tests; real files from
  Word, PowerPoint or LibreOffice were not tried.
- The social course format is disabled on the test sites, so only its refusal was exercised there.

## Still not available

Unchanged in substance: writing H5P or SCORM content; reading PDF files and spreadsheets; changing lesson pages,
survey questions, database fields, workshop criteria and question text in place; the settings of the extra activity
types; question bank management; lesson branching; role definitions, passwords and deleting accounts (on purpose);
creating badges, competencies and frameworks; certificates. The support matrix has the reasons.

Also unchanged: only Claude Code and the MCP SDK client have been connected; only the Attendance plugin has been
tested as a third-party plugin; nothing has run behind Apache or nginx; no independent security review.

## Decisions taken that you may want to change

- Removing a piece of an activity always asks for confirmation and cannot be undone.
- A learning plan is created active, not as a draft.
- Office documents are read as plain text up to 100,000 characters; tables lose their structure.
- The site summary gives totals only, never anything about a person.
