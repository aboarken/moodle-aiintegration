# AI Integration (MCP) for Moodle

`local_aiintegration` turns a Moodle site into a [Model Context Protocol](https://modelcontextprotocol.io/) server, so
that staff can work in Moodle through an AI assistant. The assistant acts as the connected Moodle user and can never do
more than that user can do in the Moodle interface.

**Status: alpha, Phase 1 of the plan in [docs/PROJECT_BRIEF.md](docs/PROJECT_BRIEF.md).** Users can generate access
tokens, connect an MCP client, and use three read-only tools. There are no write tools yet.

## What works today

- Personal access tokens: generated on the user's *AI Integrations* page, shown once, stored only as a hash, with
  expiry, read-only or read-and-write scope, optional IP restriction, and immediate revocation.
- An MCP endpoint over Streamable HTTP at `/local/aiintegration/mcp.php`, serving protocol revisions 2026-07-28,
  2025-11-25, 2025-06-18 and 2025-03-26.
- Tools: `moodle_get_current_user`, `moodle_list_my_courses`, `moodle_get_course_contents`.
- Per-request authentication and permission checks, rate limiting, origin validation, an audit log, Moodle events, and
  a Privacy API provider.
- Administrator settings for token policy, limits and security.

See [docs/support-matrix.md](docs/support-matrix.md) for exactly what is implemented and tested on which Moodle
version, and [docs/phase-reports/phase-1.md](docs/phase-reports/phase-1.md) for what is not done yet.

## Requirements

Moodle 4.5 LTS to 5.3, on the PHP and database versions that Moodle release requires.

## Documentation

- [Installation](docs/installation.md)
- [Connecting an AI client](docs/connecting.md)
- [Security and threat model](docs/security.md)
- [Support matrix](docs/support-matrix.md)

## Licence

GNU GPL v3 or later.
