# AI Integration (MCP) for Moodle

`local_aiintegration` turns a Moodle site into a [Model Context Protocol](https://modelcontextprotocol.io/) server, so
that staff can work in Moodle through an AI assistant. The assistant acts as the connected Moodle user and can never do
more than that user can do in the Moodle interface.

**Status: alpha, Phase 4 of the plan in [docs/PROJECT_BRIEF.md](docs/PROJECT_BRIEF.md).** Users can connect an MCP
client with a token or by signing in, read with 16 tools and make changes with 23 more.

## What works today

- Personal access tokens: generated on the user's *AI Integrations* page, shown once, stored only as a hash, with
  expiry, read-only or read-and-write scope, optional IP restriction, and immediate revocation.
- Third-party plugins: administrators approve a plugin's web service functions or its adapter, tool by tool. An adapter
  SDK and a worked example are included.
- Sign-in through OAuth 2.1 for assistants that cannot send a pasted token.
- An MCP endpoint over Streamable HTTP at `/local/aiintegration/mcp.php`, serving protocol revisions 2026-07-28,
  2025-11-25, 2025-06-18 and 2025-03-26.
- 39 tools in seven toolsets: 16 read tools (courses, participants, grades, calendar, completion) and 23 that create
  and change courses, sections, activities, enrolments, groups and forum posts. Sensitive changes are previewed and
  confirmed first. Administrators switch toolsets on and off; users can limit a token to some of them.
- Works for users who sign in through single sign-on (OAuth 2, OpenID Connect, SAML), since tokens need no password.
- Per-request authentication and permission checks, rate limiting, origin validation, an audit log, Moodle events, and
  a Privacy API provider.
- Administrator settings for token policy, limits and security.

See [docs/support-matrix.md](docs/support-matrix.md) for exactly what is implemented and tested on which Moodle
version, and [docs/phase-reports/](docs/phase-reports/) for what each phase did and did not verify.

## Requirements

Moodle 4.5 LTS to 5.3, on the PHP and database versions that Moodle release requires.

## Documentation

- [Installation](docs/installation.md)
- [Connecting an AI client](docs/connecting.md)
- [Security and threat model](docs/security.md)
- [Support matrix](docs/support-matrix.md)
- [Adapter developer guide](docs/adapter-guide.md)

## Licence

GNU GPL v3 or later.
