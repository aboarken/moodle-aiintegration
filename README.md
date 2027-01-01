# AI Integration (MCP) for Moodle

`local_aiintegration` turns a Moodle site into a [Model Context Protocol](https://modelcontextprotocol.io/) server, so
that staff can work in Moodle through an AI assistant. The assistant acts as the connected Moodle user and can never do
more than that user can do in the Moodle interface.

**Status: beta, release 0.9.0.** All seven phases of the plan in [docs/PROJECT_BRIEF.md](docs/PROJECT_BRIEF.md) have
been worked through. What that does and does not cover is listed honestly in the
[support matrix](docs/support-matrix.md) and the [phase reports](docs/phase-reports/). It has been tested on
development sites, not yet on a production site or behind Apache or nginx.

## What it does

- **Personal access tokens**: generated on the user's *AI Integrations* page, shown once, stored only as a hash, with
  expiry, read-only or read-and-write access, optional IP restriction, and immediate revocation.
- **Sign-in through OAuth 2.1** for assistants that cannot send a pasted token.
- **An MCP endpoint** over Streamable HTTP at `/local/aiintegration/mcp.php`, serving protocol revisions 2026-07-28,
  2025-11-25, 2025-06-18 and 2025-03-26.
- **105 built-in tools** in fifteen toolsets. On by default (47 tools): courses and sections, seven resource and
  activity types, participants, groups and enrolment, forums and messages, grades, calendar, completion and bulk
  changes. There to switch on: grading and gradebook structure; twelve more activity types (quiz, book, choice,
  glossary, lesson, feedback, database, wiki, workshop, H5P, SCORM, IMS); backup, copy and restore; competencies;
  course logs; course administration (groupings, calendar events, enrolment methods, badges); user accounts and roles.
- **Preview and confirmation** for sensitive changes, optionally approved by the user in Moodle itself.
- **Third-party plugins**: administrators approve a plugin's web service functions or its adapter, tool by tool.
  Includes an adapter SDK, a small example adapter and a real adapter for the Attendance plugin.
- **Oversight**: a dashboard, a filterable audit log with CSV export, and a page to revoke anyone's tokens.
- **Moodle decides everything**: per-request authentication and permission checks through Moodle's own access API,
  rate limits, origin validation, Moodle events, and a Privacy API provider.

## Tested with

- Moodle 4.5 LTS, 5.0, 5.1, 5.2 and 5.3 in CI; real sites on 4.5 and 5.3.
- Claude Code and the official MCP TypeScript SDK as clients. Other assistants (ChatGPT, Gemini, Claude's apps) have
  not been connected yet; see [Connecting an AI client](docs/connecting.md).

## Requirements

Moodle 4.5 LTS to 5.3, on the PHP and database versions that Moodle release requires. Cron must run.

## Documentation

- [Installation](docs/installation.md)
- [Administrator guide](docs/admin-guide.md)
- [Connecting an AI client](docs/connecting.md)
- [Example workflows](docs/workflows.md)
- [Support matrix](docs/support-matrix.md): Moodle versions, protocol, every tool, tested plugins
- [Security and threat model](docs/security.md) and the [security test report](docs/security-test-report.md)
- [Adapter developer guide](docs/adapter-guide.md)

## Releases

Installable ZIP files are on the repository's Releases page. They are built by the `Release` workflow from a version tag.

## Building the package

```bash
bin/build-zip.sh
```

This writes `dist/local_aiintegration-<release>.zip`, ready for *Site administration > Plugins > Install plugins*.

## Licence

GNU GPL v3 or later.
