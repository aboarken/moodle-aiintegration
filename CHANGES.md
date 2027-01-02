# Changes

## 1.0.0

The first release marked stable. It has 113 built-in tools; compared with 0.9.0 it adds 8, all in toolsets that are off
until an administrator enables them.

- List what an activity contains (book chapters, lesson pages, feedback questions, database fields, glossary entries)
  and remove one of them; change a book chapter.
- Read the text of Word, PowerPoint and OpenDocument files in File and Folder resources.
- Matching questions in quizzes.
- Cohorts: list the cohorts available to a course and enrol a cohort in it (cohort sync).
- Create a learning plan, for oneself or for a user whose plans one may manage.
- List the backup files one can restore from, and restore from one of them.
- A summary of site figures for people who may view site reports.
- The social course format, where the site has it enabled.
- Releases are published as normal GitHub releases, so the repository shows the latest one.

Tested in CI on Moodle 4.5, 5.0, 5.1, 5.2 and 5.3 and on development sites. Not yet run on a production site or behind
Apache or nginx, and not independently reviewed: try it on a staging copy of your site first.

## 0.9.0 (beta)

25 new tools (105 in total), all in toolsets that are off until an administrator enables them.

- New toolset "Course administration": groupings; course, group and personal calendar events; enrolment methods
  (list, switch on and off, add self enrolment); badges (list, award by hand).
- New toolset "User accounts and roles": create a user (Moodle generates and emails the password), update or suspend a
  user, give and take away roles in a course. All of them ask for confirmation.
- Gradebook: create categories and manual grade items.
- Backup: restore one's own backup into a new, hidden course, in the background.
- Competencies: link and unlink course competencies, rate a student.
- Workshop: allocate submissions to reviewers at random, calculate the grades.
- Quiz: numerical questions; remove a question.
- IMS content packages; File resources fetched from a link (when the administrator allows fetching from links).
- Course format (topics or weeks) can be set when updating a course.
- A `Release` workflow publishes the installable ZIP automatically when `main` carries a new version.

## 0.8.0 (beta)

- New tools, in the "More activity types" toolset: create Lesson, Feedback, Database, Wiki, Workshop, H5P and SCORM
  activities; add lesson pages, feedback questions, database fields and entries, wiki pages and workshop assessment
  criteria; switch a workshop's phase. 80 built-in tools in total.
- H5P and SCORM packages can be fetched from an https link when the administrator allows it (off by default).
- Security fix: files stored on behalf of a user (file and folder resources, and now packages) did not record their
  owner. Moodle treats ownerless files as the site's own; for H5P that would have let a teacher install new H5P
  content types, which Moodle reserves for managers. The owner is now recorded.
- The JSON Schema validator now checks values of object properties that are not named in the schema.

## 0.7.0 (beta)

First release that covers all seven phases of the project plan.

- Personal access tokens and OAuth 2.1 sign-in for AI assistants.
- MCP endpoint over Streamable HTTP (protocol revisions 2026-07-28, 2025-11-25, 2025-06-18, 2025-03-26).
- 66 built-in tools in thirteen toolsets, eight of them enabled by default.
- Preview and confirmation of sensitive changes, optionally approved in Moodle.
- Third-party plugins through their web service functions or through adapters, approved tool by tool.
- Adapter SDK, an example adapter, and a reference adapter for the Attendance activity.
- Dashboard, audit log with CSV export, and administration of all users' tokens.
- Supported on Moodle 4.5 LTS to 5.3.

Upgrading from a development version: toolsets that are new to your site stay switched off until you tick them in the
plugin settings.
