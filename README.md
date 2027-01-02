# AI Integration (MCP) for Moodle

`local_aiintegration` lets the people who work in Moodle do that work through an AI assistant. A teacher can ask
"add a page about mitosis to week 3 of Biology 101 and tell the class that Thursday's lesson moves to room 12", and
the assistant does it in Moodle, as that teacher, with exactly that teacher's permissions.

It is a Moodle local plugin. It turns the Moodle site into a server for the
[Model Context Protocol](https://modelcontextprotocol.io/) (MCP), the open standard that AI assistants use to reach
outside tools. Nothing runs outside Moodle, and the plugin contacts no AI service itself.

**Release 1.0.0.** It is tested with Moodle 4.5 LTS to 5.3 in CI and on development sites. It has not yet run on a
production site or behind Apache or nginx, and it has had no independent security review. Read
[What is not covered](#what-is-not-covered) before relying on it, and try it on a staging copy of your site first.

## Contents

- [How it works](#how-it-works)
- [What an assistant can do](#what-an-assistant-can-do)
- [The safety model](#the-safety-model)
- [Requirements](#requirements)
- [Installation](#installation)
- [Connecting an assistant](#connecting-an-assistant)
- [For administrators](#for-administrators)
- [Third-party plugins](#third-party-plugins)
- [What is not covered](#what-is-not-covered)
- [How it was tested](#how-it-was-tested)
- [Documentation](#documentation)
- [Development](#development)
- [Releases](#releases)
- [Licence](#licence)

## How it works

```
 Teacher ── asks in plain language ──▶ AI assistant (Claude, ChatGPT, ...)
                                          │  MCP over HTTPS, with the teacher's
                                          │  personal token or OAuth sign-in
                                          ▼
                              Moodle: /local/aiintegration/mcp.php
                                          │
        1. Who is this?           token or OAuth credential ─▶ one Moodle user
        2. Which tools exist?     enabled toolsets, the token's scope, the user's capabilities
        3. May they do this?      Moodle's own access checks on the exact course or activity
        4. Do it                  through Moodle's own functions, never by writing to tables
        5. Record it              audit log and a Moodle event
```

1. A user opens *Preferences > AI Integrations* in Moodle and generates a personal access token, or connects an
   assistant by signing in (OAuth).
2. The user gives the assistant the site's MCP address and the token.
3. The assistant asks Moodle which tools it has. Moodle answers with the tools this user may use: "create a page",
   "list participants", "grade a submission", and so on, each with a description and the arguments it takes.
4. When the user asks for something, the assistant calls the matching tools. Every call is authenticated and checked
   again from scratch. Nothing about a user or a token is cached.
5. Moodle stays the single source of truth. If the user may not do something in the Moodle interface, the tool
   refuses it too.

## What an assistant can do

There are 113 built-in tools, grouped into toolsets that an administrator switches on and off.

**On by default** (47 tools):

| Toolset | Examples |
|---|---|
| Courses and activities | Find and read courses, sections and activities; create, update and delete courses and sections |
| Creating and editing activities | Page, URL, Text and media area, File, Folder, Assignment, Forum; update, move, delete; read course files |
| Participants and groups | List participants, search users, manage groups, enrol and unenrol |
| Posting and messaging | Read forums, post and reply, course announcements, personal messages |
| Grades, Calendar, Completion | Read the gradebook, calendar events, activity and course completion |
| Bulk changes | One change applied to up to 20 items, previewed as a whole |

**Off until an administrator enables them** (66 tools):

| Toolset | Examples |
|---|---|
| Grading and assessment | Read and grade assignment submissions, set gradebook grades, quiz results, gradebook categories and items |
| More activity types | Quiz with questions, Book, Choice, Glossary, Lesson, Feedback, Database, Wiki, Workshop, H5P, SCORM, IMS |
| Course backup, copy and restore | Back up a course, copy it into a new one, restore a backup |
| Competencies and learning plans | Read them, link competencies to a course, rate students |
| Course logs and site summary | The course's Logs report; site-wide figures |
| Course administration | Groupings, calendar events, enrolment methods including cohort sync, awarding badges |
| User accounts and roles | Create, update and suspend accounts; give and take away roles in a course |

The complete list, with the Moodle function each tool uses and how each was tested, is in the
[support matrix](docs/support-matrix.md). Worked examples are in [Example workflows](docs/workflows.md).

## The safety model

The design puts permission correctness first and breadth last.

- **The assistant is the user, never more.** A request runs as the Moodle user who owns the credential. There is no
  argument or header that selects another user. Permissions are checked with Moodle's own access API on the exact
  course or activity, on every call.
- **Nothing is exposed by default.** The integration is off until an administrator enables it. Only managers and
  editing teachers may connect unless you allow other roles. Site administrators cannot have tokens unless a separate
  setting is turned on.
- **Read-only unless asked.** A token or connection is read-only by default. Changing anything needs read-and-write
  access.
- **Sensitive changes are previewed and confirmed.** Deleting, enrolling, grading, bulk changes, messages and posts
  that send email, and account and role changes never run on the first call. Moodle returns a description of what
  would happen and a single-use confirmation, valid for five minutes and only for those exact arguments. Optionally
  the user must approve in Moodle itself, a step the assistant cannot take.
- **Hidden things stay hidden.** A course, activity, user or grade the user may not see is reported exactly like one
  that does not exist.
- **Tokens are handled like passwords.** Shown once, stored only as a hash, short-lived (8 hours by default),
  revocable at once by the user or an administrator, optionally limited to certain IP addresses and toolsets.
- **Everything is recorded.** Each tool call and security event goes to an audit log that administrators can filter
  and export. It records who did what to which object, never what was written.
- **Content is treated as untrusted.** Text from courses, forums and files can be written by anyone, including someone
  trying to mislead an assistant. Tool descriptions are fixed and never contain such text; it is returned only as
  data. This reduces the risk of prompt injection; it cannot remove it, which is why sensitive changes are confirmed.

The full [threat model](docs/security.md) and the [security test report](docs/security-test-report.md) say what was
tested and what risk remains. The report was written by the author of the code, not by an independent reviewer.

## Requirements

- Moodle 4.5 LTS, 5.0, 5.1, 5.2 or 5.3, on the PHP and database versions that Moodle release requires.
- HTTPS. The plugin refuses plain HTTP unless you turn that check off for a development site.
- Moodle's scheduled tasks (cron) running. Backups, course copies, restores and cleanup depend on it.

## Installation

1. Download `local_aiintegration-<version>.zip` from the repository's
   [Releases](https://github.com/aboarken/moodle-aiintegration/releases) page.
2. In Moodle, go to *Site administration > Plugins > Install plugins*, upload the ZIP and follow the steps.
   Alternatively, unpack it to `local/aiintegration` in your Moodle code (`public/local/aiintegration` on Moodle 5.1
   and later) and visit *Site administration > Notifications*.
3. Go to *Site administration > Plugins > Local plugins > AI Integration (MCP)*, review the settings, and tick
   **Enable AI integration**.

Details, web server notes and upgrading are in the [installation guide](docs/installation.md).

## Connecting an assistant

As a user:

1. In Moodle, open the user menu, choose *Preferences*, then *AI Integrations*.
2. Generate a token. Choose read-only unless you need more. Copy it: it is shown once.
3. Add the site to your assistant as a remote MCP server:
   - Address: `https://YOUR-MOODLE/local/aiintegration/mcp.php`
   - Header: `Authorization: Bearer YOUR_TOKEN`

With Claude Code, for example:

```bash
claude mcp add --transport http moodle https://YOUR-MOODLE/local/aiintegration/mcp.php --header "Authorization: Bearer YOUR_TOKEN"
```

Then ask in plain language: "Which courses do I teach in Moodle?"

Assistants that cannot send a pasted token can connect by signing in instead, if the administrator has enabled OAuth:
add the same address, choose to connect, sign in to Moodle as usual and approve the application.

Which assistants have actually been tried is listed in [Connecting an AI client](docs/connecting.md). At the moment
that is Claude Code and the official MCP SDK client. ChatGPT, Gemini and Claude's web and desktop apps have not been
connected yet.

## For administrators

You control, each taking effect on the next request:

- whether the integration is on, and which roles may connect;
- which toolsets exist on your site;
- token lifetime, how many tokens a user may have, and IP restrictions;
- whether every change needs confirmation, and whether sensitive changes must be approved in Moodle;
- limits on requests, request size, uploads and bulk changes;
- which third-party plugins offer tools, tool by tool.

Under *Site administration > Reports* you find a dashboard, the audit log with filters and CSV export, and a page that
lists every active token and lets you revoke any of them.

The [administrator guide](docs/admin-guide.md) explains each control, including the ones to think about before
enabling: fetching files from links, and the "User accounts and roles" toolset.

## Third-party plugins

Installing a plugin never gives an assistant access to it. In the *AI Plugin and Tool Manager* an administrator sees
every installed plugin and can approve, tool by tool:

- the **web service functions** the plugin already declares for Moodle's own web services, or
- an **adapter**: tools written for AI use, shipped as a Moodle plugin. The [adapter developer guide](docs/adapter-guide.md)
  describes the small, versioned API. Two adapters are in `examples/`: a minimal one, and a real one for the
  Attendance activity.

When a plugin is upgraded, tools whose definition changed wait for a new review, and adapters that do not support the
new version are switched off and reported.

Only the Attendance plugin has been tested. Other plugins are expected to work to the extent that they declare web
service functions, but that has not been tried.

## What is not covered

- **A production setup.** Apache, nginx, reverse proxies, clusters and MySQL are untested.
- **Most assistants.** Only Claude Code and the MCP SDK client have been connected.
- **Independent security review.** There has been none.
- **Authoring H5P or SCORM content.** The plugin places existing packages in a course; it does not write them.
- **Reading PDF files, spreadsheets and older Office formats.** Text files and Word, PowerPoint and OpenDocument
  documents are read.
- **Editing most content after it was added**, and the settings of the "more activity types".
- **Role definitions, capability overrides, passwords and deleting accounts.** Left out on purpose.
- **Question bank management, lesson branching, creating badges and competencies, certificates, site-wide reports.**

The [support matrix](docs/support-matrix.md) has the full list with reasons.

## How it was tested

- 174 PHPUnit tests and 7 Behat scenarios, run in GitHub Actions on Moodle 4.5, 5.0, 5.1, 5.2 and 5.3, with PostgreSQL
  and MariaDB and PHP 8.1 to 8.4, together with Moodle's code checker, PHPDoc checker and plugin validation.
- Two sweeps call every tool with the same attack, as a teacher of another course and as a student, and require a
  refusal that reveals nothing and leaves 37 database tables unchanged. A tool added later is covered automatically.
- Running Moodle 4.5 and 5.3 sites were driven through real MCP clients and a real browser: a student took a quiz and
  worked through a lesson built by the tools, a manager copied and restored a course, and so on.

Each phase report under [docs/phase-reports](docs/phase-reports/) says what was verified and, separately, what was not.

## Documentation

- [Installation](docs/installation.md)
- [Administrator guide](docs/admin-guide.md)
- [Connecting an AI client](docs/connecting.md)
- [Example workflows](docs/workflows.md)
- [Support matrix](docs/support-matrix.md): Moodle versions, protocol versions, every tool, tested plugins
- [Security and threat model](docs/security.md), [security test report](docs/security-test-report.md)
- [Adapter developer guide](docs/adapter-guide.md)
- [Changes](CHANGES.md)

## Development

The plugin follows Moodle's coding style and uses Moodle's own APIs throughout. To run the tests, put the repository
at `local/aiintegration` in a Moodle checkout that is set up for PHPUnit, then:

```bash
vendor/bin/phpunit --testsuite local_aiintegration_testsuite
```

To build the installable package from the committed files:

```bash
bin/build-zip.sh
```

This writes `dist/local_aiintegration-<release>.zip`.

## Releases

Releases are published automatically. When `main` carries a `version.php` whose release has no GitHub release yet, the
`Release` workflow builds the ZIP, checks it, and publishes it with a checksum and the notes from `CHANGES.md`. To
make a new release: raise the version and release in `version.php`, add a section to `CHANGES.md`, and merge.

## Licence

GNU GPL v3 or later.
