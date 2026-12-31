# Support matrix

Last updated at the end of Phase 1. "Tested" means the automated tests pass on that Moodle version.

## Moodle versions

| Moodle | PHPUnit suite, local | PHPUnit suite, CI | Real site over HTTP |
|---|---|---|---|
| 4.5 LTS | Passes (PHP 8.3, PostgreSQL 16) | Passes (PHP 8.1 + PostgreSQL 13; PHP 8.3 + MariaDB 10.6) | Tested |
| 5.0 | Not run | Passes (PHP 8.2 + PostgreSQL 14) | Not run |
| 5.1 | Not run | Passes (PHP 8.2 + MariaDB 10.11) | Not run |
| 5.2 | Not run | Passes (PHP 8.3 + PostgreSQL 16) | Not run |
| 5.3 | Passes (PHP 8.3, PostgreSQL 17) | Passes (PHP 8.3 + PostgreSQL 17; PHP 8.4 + MariaDB 11.4) | Tested |

CI is the GitHub Actions workflow in `.github/workflows/ci.yml`, which also runs PHP lint, the Moodle code checker,
the PHPDoc checker, plugin validation, the savepoint check and the Mustache lint on every row. MySQL, SQL Server and
Aurora are not tested.

## MCP protocol

| Revision | Form | Status |
|---|---|---|
| 2026-07-28 | Per-request metadata, no handshake | Implemented. Tested with the plugin's own tests and hand-built HTTP requests. Not yet tested with a third-party client. |
| 2025-11-25 | `initialize` handshake | Implemented. Tested with the official TypeScript SDK client. |
| 2025-06-18, 2025-03-26 | `initialize` handshake | Implemented. Tested with the plugin's own tests only. |
| 2024-11-05 (HTTP+SSE transport) | | Not supported. |

Implemented methods: `initialize`, `server/discover`, `ping`, `tools/list`, `tools/call`. Responses are single JSON
objects; the server opens no SSE streams. Not implemented: resources, prompts, subscriptions, elicitation, tasks.

## Tools

| Tool | Class | Moodle API used | 4.5 | 5.3 |
|---|---|---|---|---|
| `moodle_get_current_user` | read | Session user, `fullname()` | Tested | Tested |
| `moodle_list_my_courses` | read | `enrol_get_my_courses()`, `core_course_category::get()` | Tested | Tested |
| `moodle_get_course_contents` | read | `external_api::validate_context()`, `get_fast_modinfo()` | Tested | Tested |

Everything else in the project brief is **not implemented yet**: all write tools, the remaining read tools, the
permission engine beyond course access, toolset selection, confirmation of sensitive operations, bulk operations, file
handling, third-party plugin discovery, the adapter SDK, the administrator dashboard and audit dashboard, and OAuth.
