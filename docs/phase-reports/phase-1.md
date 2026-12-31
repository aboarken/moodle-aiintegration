# Phase 0 and Phase 1 report

## What was built

**Phase 0 — foundations**

- Development environment with real Moodle 4.5.17+ (PHP 8.3, PostgreSQL 16) and Moodle 5.3.2+ (PHP 8.3, PostgreSQL 17).
- Plugin skeleton, GPL v3 licence, CI workflow, support matrix, threat model outline.
- Checked the current MCP specification. The latest revision is **2026-07-28**, which removes the `initialize`
  handshake and sessions in favour of per-request metadata, and adds a mandatory `server/discover` method. The server
  was therefore built to serve both that form and the older handshake form.

**Phase 1 — connect**

- Personal access tokens (create, list, revoke, expire, clean up) and the *AI Integrations* page for users.
- Per-request authentication that runs the request as the token's owner.
- MCP server over Streamable HTTP: `initialize`, `server/discover`, `ping`, `tools/list`, `tools/call`.
- Tool framework (definition, registry, argument validation, executor) and three read tools.
- Audit log, Moodle events, rate limiting, origin validation, Privacy API provider, cleanup task, admin settings.

## Verification

| Check | Result |
|---|---|
| PHPUnit, Moodle 5.3, `vendor/bin/phpunit --testsuite local_aiintegration_testsuite` | 53 tests, 647 assertions, all pass |
| PHPUnit, Moodle 4.5, same command | 53 tests, 647 assertions, all pass |
| GitHub Actions (`moodle-plugin-ci`) on Moodle 4.5, 5.0, 5.1, 5.2 and 5.3, PostgreSQL and MariaDB, PHP 8.1 to 8.4 | See the latest run on the branch; PHPUnit passed on all seven combinations in the first run |
| Moodle coding style, `phpcs --standard=moodle` (moodle-cs 3.x) | No errors or warnings |
| Fresh site installation with the plugin present, both versions | Succeeds |
| Browser: user generates a token, token shown once, gone after reload; student is refused; revoke works | Pass on both versions |
| Browser: administrator settings page shows all settings without errors | Pass on both versions |
| Official MCP TypeScript SDK client: connect, list tools, call all three tools, denied course, bad arguments, unknown tool | Pass on both versions (negotiated 2025-11-25) |
| Hand-built 2026-07-28 requests over HTTP: `server/discover`, `tools/call` | Pass on 5.3 |
| Revoked token rejected on the next HTTP request | Pass on both versions |

Two defects were found by installing on a real site rather than by unit tests, and fixed, each with a new test: a type
error in the settings page, and the settings page being registered for users without site configuration access.

## Not verified

- MySQL, SQL Server and Aurora have not been tested; CI uses PostgreSQL and MariaDB.
- Moodle 5.0, 5.1 and 5.2 were tested by the automated suite only, not on a running site.
- No named AI assistant (Claude, ChatGPT, Gemini) has been connected. Only the official SDK client was used.
- The 2026-07-28 protocol form has not been exercised by a third-party client.
- No Behat tests exist yet; the browser checks above were scripted by hand and are not in the repository.
- Not tested behind Apache or nginx; the built-in PHP web server was used.

## Not in this phase

Write tools, the other read tools, toolset selection per token (the column exists, the UI does not), confirmation of
sensitive operations, files, bulk operations, third-party plugins and adapters, OAuth, the administrator dashboard and
audit dashboard with CSV export, administrator revocation UI (the capability and API exist), an installable ZIP.

## Decisions taken that you may want to change

- **Access is by capability in any course.** A user qualifies if they hold `local/aiintegration:use` at site level or
  in at least one course, because teacher roles are normally assigned per course.
- **Tokens are refused for site administrators by default**, and an existing administrator token stops working when
  the setting is turned off.
- **The settings page requires `moodle/site:config` as well as `local/aiintegration:manage`**, because Moodle's local
  plugin settings category only exists for users with site configuration access.
- **Batched JSON-RPC requests are rejected**, although revision 2025-03-26 allowed them. Later revisions removed them.
- **Tool lists are marked non-cacheable** (`ttlMs: 0`) so permission changes apply on the next request.
- **Descriptions are returned as plain text**, truncated to 2000 characters per field.

## Open questions

1. Should non-editing teachers get access by default? They do not today.
2. Should the *AI Integrations* link also appear in the user menu? It is under *Preferences* today.
3. Should a user's tokens be revoked automatically when they change their password?
