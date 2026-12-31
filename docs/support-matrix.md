# Support matrix

Last updated at the end of Phase 1. "Tested" means the automated tests pass on that Moodle version.

## Moodle versions

| Moodle | PHP | Database | PHPUnit suite | Real site over HTTP |
|---|---|---|---|---|
| 4.5 LTS (4.5.17+) | 8.3 | PostgreSQL 16 | Passes | Tested |
| 5.0 | | | Not run yet | Not run yet |
| 5.1 | | | Not run yet | Not run yet |
| 5.2 | | | Not run yet | Not run yet |
| 5.3 (5.3.2+) | 8.3 | PostgreSQL 17 | Passes | Tested |

The CI workflow in `.github/workflows/ci.yml` covers all five versions, including MariaDB and the minimum PHP version
of each. It has not run yet, so 5.0 to 5.2, MariaDB/MySQL, and PHP 8.1, 8.2 and 8.4 are unverified.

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
