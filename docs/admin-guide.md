# Administrator guide

This guide is for the person who runs the Moodle site. Installation is covered in [installation.md](installation.md).

## What you control

| Control | Where | Effect |
|---|---|---|
| The whole integration | Plugin settings, **Enable AI integration** | Off by default. While off, nothing can connect. |
| Who may connect | Capability `local/aiintegration:use` in *Define roles* | Managers and editing teachers by default. |
| Site administrators | **Allow site administrators** | Off by default, because administrators bypass every permission check. |
| What kinds of tools exist | **Enabled toolsets** | See below. |
| Tokens | Validity options, default, maximum per user, what happens at the limit, IP restriction | |
| Sign-in for assistants (OAuth) | **Enable sign-in for AI assistants**, registration methods, lifetimes | Off by default. |
| Confirmation | **Confirm every change**, **Approve sensitive operations in Moodle** | See "Changes made by assistants". |
| Third-party plugins | *AI Plugin and Tool Manager* | Nothing from a plugin is offered until you approve it, tool by tool. |
| Limits | Requests per minute, request size, page size, time limit, upload size and types, bulk batch size | |
| Records | Audit log on or off, audit retention | |

Every setting takes effect on the next request. Nothing about a user or a token is cached.

## Toolsets

A toolset is a group of tools. A tool is offered to a user only when its toolset is enabled here, the user's token
includes it, and the user holds the Moodle capability the tool needs somewhere on the site. Each call then checks the
capability again on the exact course or activity.

| Toolset | On by default | Tools |
|---|---|---|
| Courses and activities | Yes | Find and read courses, sections and activities; create, update and delete courses and sections; multi-course report |
| Creating and editing activities | Yes | Page, URL, Text and media area, File, Folder, Assignment, Forum; update, move, delete; list and read course files |
| Participants and groups | Yes | Participants, user search, groups, enrol and unenrol (manual enrolment), group membership |
| Posting and messaging | Yes | Read forums, post and reply, announcements, personal messages |
| Grades | Yes | Grade items and grades (read) |
| Calendar | Yes | Calendar events (read) |
| Completion | Yes | Activity and course completion (read) |
| Bulk changes | Yes | One create or update tool applied to up to 20 items |
| Grading and assessment | No | Assignment submissions, grading, gradebook changes, gradebook categories and manual grade items, quiz results |
| More activity types | No | Quiz (questions added and removed), Book, Choice, Glossary, Lesson, Feedback, Database, Wiki, Workshop (criteria, phases, allocation, grade calculation), H5P, SCORM and IMS packages; listing and removing the pieces inside book, lesson, feedback, database and glossary activities |
| Course backup, copy and restore | No | Background course backup, course copy, list backup files, restore a backup into a new course, job status |
| Competencies and learning plans | No | Read; link and unlink course competencies; rate a student; create a learning plan |
| Course logs and site summary | No | The course Logs report, without IP addresses; site-wide figures for people who may view site reports |
| Course administration | No | Groupings, calendar events, enrolment methods (list, switch on and off, add self enrolment, add cohort sync), cohorts (list), badges (list, award by hand) |
| User accounts and roles | No | Create a user (password emailed by Moodle), update or suspend a user, give and take away roles in a course. Every one of them asks for confirmation. |

The complete list of tools, with the Moodle function each one uses and how it was tested, is in the
[support matrix](support-matrix.md).

## Changes made by assistants

- A token or connection must have **read and write** access before any change is possible. Read-only is the default.
- **Sensitive operations** never run on the first call. Moodle returns a description of what would happen and a
  confirmation id; the operation runs when the assistant calls again with that id and the same arguments. The id works
  once, for five minutes, for that user, that token and those arguments only. Sensitive means: deleting anything,
  enrolling and unenrolling, changing grades, bulk changes, forum posts and personal messages (because they send
  email), and any plugin tool you mark as such.
- **Confirm every change** extends this to ordinary changes such as creating a page.
- **Approve sensitive operations in Moodle** makes them wait until the user approves them on their own
  *AI Integrations* page in the browser. An assistant cannot do that step. Use it if you do not want to rely on the
  assistant showing the preview to the user honestly; without it, an assistant that has been misled, for example by
  text planted in a forum post, could confirm by itself.

## H5P and SCORM packages

H5P, SCORM and IMS packages are zip archives made with other tools; the plugin adds existing packages to a course, it does not write them.

- A package sent inside a request is limited by **Maximum uploaded file size** (512 KB by default). Most real packages
  are larger.
- **Fetch files and packages from a link** (off by default) lets an assistant give an https link instead, for
  packages and for File resources, which this server downloads, up to **Maximum size of a fetched file** (20 MB by
  default). Files fetched for File resources must be of an allowed file type. The download uses Moodle's
  own HTTP client, so the hosts and ports blocked under *Site administration > General > Security > HTTP security*
  are refused; by default that covers this server itself, private networks and cloud metadata addresses. Redirects
  are not followed. Turning this on means users can make your server fetch files from public addresses they choose.
- Moodle validates the package before the activity is kept. An invalid SCORM package creates nothing. An H5P package
  that is invalid, or needs a content type that is not on the site and that the user may not install, is removed again
  and reported as an error.
- Installing new H5P content types stays with the people Moodle already trusts with it (the capability
  `moodle/h5p:updatelibraries`, managers by default).

## User accounts and roles

The "User accounts and roles" toolset is for the people who already administer users in Moodle. Think before enabling
it: it lets an assistant, on a manager's behalf and after confirmation, create accounts, suspend accounts and hand out
roles. What it cannot do, by design: set or see a password, change a username or sign-in method, touch a site
administrator, the guest account or the manager's own account, delete an account, assign a role Moodle would not let
that manager assign, or change what a role is allowed to do. Consider turning on **Approve sensitive operations in
Moodle** together with it.

## Releases

Releases are published automatically on the repository's Releases page, each with the installable ZIP and its SHA-256
checksum. The `Release` workflow (`.github/workflows/release.yml`) runs on every push to `main` and publishes a release
when `version.php` names one that does not exist yet; the release notes come from `CHANGES.md`. A version that already
has a release is left alone.

## Oversight

*Site administration > Reports*:

- **AI integration dashboard**: active tokens and connections, requests, clients, most-used tools, most active users,
  failures, security events, and the state of plugin integrations.
- **AI integration audit log**: one line per tool call and security event, with user, credential (first and last
  characters only), client, tool, kind of operation, course, object, result, duration and address. Filter by user,
  course, tool or plugin, result and dates; download as CSV. Text that users or assistants wrote is never recorded;
  only short labels such as a search query or the name of a new activity are.
- **AI integration tokens of all users**: revoke one token or all tokens of a user. This needs the capability
  `local/aiintegration:managealltokens`.

Viewing the dashboard and the log needs `local/aiintegration:viewaudit` (managers by default). Each tool call also
fires a Moodle event, so it appears in the standard site logs.

## Third-party plugins

*Site administration > Plugins > Local plugins > AI Plugin and Tool Manager*. For each installed plugin it shows how it
could be connected:

- **Web service functions**: the functions the plugin declares for Moodle's own web services. They run as the signed-in
  user, and do the permission checks the plugin author wrote.
- **Adapter**: tools written for AI use, by the plugin's author or someone else, installed as a Moodle plugin. See the
  [adapter developer guide](adapter-guide.md). This repository contains two: a small example, and a real one for the
  Attendance activity (`examples/local_aiattendance`).
- **Requires an adapter**: the plugin has neither.

To approve: choose **Review**, read every description (it is shown to the AI model and influences how it behaves),
tick the tools to offer, optionally mark tools as always needing confirmation and name an additional capability, then
**Approve the ticked tools** and **Run self-test**. Tools that change data start unticked.

After a plugin is upgraded: tools whose name, description or arguments changed are withheld until you review them
again; an adapter that does not support the new version is switched off; site administrators get a notification.

There is deliberately no way to upload or paste adapter code in the browser. An adapter is PHP code with the same power
as any plugin, so it is installed the way plugins are.

## Routine

- Make sure cron runs. Backups, course copies, cleanup and the regular plugin compatibility check depend on it.
- After upgrading this plugin, review **Enabled toolsets**: toolsets added by the new version are off.
- After upgrading another plugin you approved, look at the Plugin and Tool Manager for tools waiting for review.
- If a user leaves or changes role, you do not need to do anything here: their tokens stop working, or their tools
  change, on the next request, following their Moodle account.

## Privacy

The plugin stores, per user: tokens (as hashes), the audit log, connections made by signing in, pending confirmations,
plugin approvals they made, and background jobs. All of it is declared to Moodle's privacy subsystem, so it is included
in data export and deletion requests. Content that assistants create in courses is ordinary Moodle content.

What leaves your site: whatever a user's AI assistant reads through the tools is sent to that assistant's provider,
under the user's arrangement with that provider. The plugin itself contacts no AI service. Consider which roles should
be able to connect an assistant at all, and whether toolsets that expose other people's personal data (participants,
grades, submissions, logs) should be enabled.
