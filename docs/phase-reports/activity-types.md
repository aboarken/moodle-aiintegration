# Report: Lesson, Feedback, Database, Wiki, Workshop, H5P and SCORM (release 0.8.0)

These seven activity types were listed as not built in the Phase 5 and Phase 7 reports. This release adds them.

## What was built

Fourteen tools, all in the "More activity types" toolset, which is off until an administrator ticks it.

| Activity | Create | Fill |
|---|---|---|
| Lesson | `moodle_create_lesson` | `moodle_add_lesson_page`: content pages and multichoice, true/false, short answer and essay question pages |
| Feedback | `moodle_create_feedback` | `moodle_add_feedback_question`: multichoice, short text, long text, number, label |
| Database | `moodle_create_database` | `moodle_add_database_field` (nine field types), `moodle_add_database_entry` |
| Wiki | `moodle_create_wiki` | `moodle_save_wiki_page`: new pages and new versions of existing pages |
| Workshop | `moodle_create_workshop` | `moodle_add_workshop_criteria`, `moodle_switch_workshop_phase` |
| H5P | `moodle_create_h5p` | From an existing `.h5p` package |
| SCORM | `moodle_create_scorm` | From an existing SCORM `.zip` package |

Also new: an administrator setting that lets H5P and SCORM packages be fetched from an https link, because most
packages are too large to send inside a request. It is off by default.

The plugin now has 80 built-in tools; 47 are in toolsets that are on by default, as before.

## Verification

- PHPUnit: 154 tests, 5681 assertions pass on Moodle 5.3 (PostgreSQL 17) and 4.5 (PostgreSQL 16). Eight of them are
  new and cover each activity type, including what is refused, with the database checked to be unchanged afterwards.
  The sweeps over every tool (a teacher of another course; a student) now include the new tools.
- Code checker: no errors or warnings on either branch setting.
- On real 4.5 and 5.3 sites, through the official MCP SDK client: one of each activity was created and filled.
- Then, as a student in a real browser on both sites:
  - Lesson: worked through a content page and two question pages; Moodle recorded both answers correct and a grade
    of 100.
  - Feedback: filled in and submitted the survey; the thank-you message appeared.
  - Database: saw the entry with all six field values; the entry form showed all fields.
  - Wiki: saw the start page and followed its link to the second page.
  - Workshop: saw the submission phase, the instructions and the button to add a submission.
  - SCORM: the player launched and loaded the package's content.
  - H5P: the content rendered.
- H5P permissions on real sites: a teacher's package needing a new content type was refused and left nothing behind;
  the same package from a manager was accepted; after that the teacher could use it.
- Package links on real sites: Moodle's sample SCORM (385 KB) and H5P (737 KB) packages were downloaded from public
  links and created. Links to this server, private networks, the cloud metadata address and another port were
  refused; a missing file was refused.
- CI: the commit containing these tools passed on all seven jobs (Moodle 4.5, 5.0, 5.1, 5.2 and 5.3; PostgreSQL and
  MariaDB; PHP 8.1 to 8.4), including PHPUnit, Behat, the code checker and the package build.

## A security problem found and fixed on the way

Files the plugin stored for a user did not record who they belonged to. Moodle treats an ownerless file as the site's
own, and for H5P that decides whether a package may install new content types. With the new H5P tool, a teacher could
have installed content types, which Moodle reserves for managers. The test written for the tool caught it; the owner
is now recorded for every stored file, including those of the existing file and folder tools. It was never in a
release that had an H5P tool.

## Not verified

- A complete workshop: submissions, allocation, peer assessment, grade calculation and closing were not run.
- Lesson short answer and essay pages, and Database radio button and multi-select fields, in a browser.
- AICC packages; SCORM 2004 packages; large packages near the 20 MB limit.
- A package link that redirects. Redirects are switched off in the request, but this was not demonstrated.
- H5P content that reports scores back to the gradebook.

## Limits, by design

- Content added by these tools cannot be changed or removed through them; that is done in Moodle. Wiki pages are the
  exception: saving a page again replaces its text and keeps the old version.
- Lessons are linear: a correct answer goes on, a wrong one stays. Branching and clusters are done in Moodle.
- Workshops use accumulative grading, and the criteria can be set once, in the setup phase. Allocation and grade
  calculation are done in Moodle.
- Wikis that use groups or a format other than HTML are refused.
- Database file, picture and location fields, and custom templates, are not supported.
- The plugin places existing H5P and SCORM packages; it does not write them. IMS content packages are not supported.
- Settings of all these activities cannot be edited after creation.

## Decisions taken that you may want to change

- Fetching packages from links is off by default, because it lets users make your server download from addresses they
  choose (within Moodle's blocked-host rules).
- Switching a workshop's phase always asks for confirmation.
- An H5P package is deployed when the activity is created, so a broken package is reported at once instead of when
  the first student opens it.
