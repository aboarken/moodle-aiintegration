# Support matrix

Last updated at the end of Phase 2b. "Tested" means the automated tests pass on that Moodle version.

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

## Authorization

| Method | Status |
|---|---|
| Personal access token in the `Authorization` header | Implemented and tested. |
| OAuth 2.1 authorization code with PKCE, public clients | Implemented. Tested by automated tests and end to end with the official SDK and a real browser on 4.5 and 5.3. |
| Client ID metadata documents | Implemented. Tested with simulated HTTP responses only, not against a real hosted document. |
| Dynamic client registration | Implemented and tested end to end. |
| Refresh tokens with rotation, token revocation endpoint | Implemented and tested; renewal also tested end to end. |
| Discovery through the `401` response and below the issuer URL | Implemented and tested end to end. |
| Discovery documents at the site root (`/.well-known/...`) | Needs a web server rule, documented but not tested on Apache or nginx. |
| Confidential clients (client secrets), step-up authorization, OpenID Connect ID tokens | Not supported. |

## Sign-in methods

Tokens do not depend on a Moodle password. A user can generate and use one whatever way they sign in to Moodle.

| Account type | Status |
|---|---|
| Manual accounts | Tested, automated and on real sites. |
| OAuth 2 / OpenID Connect (`auth_oauth2`) | Tested by the automated suite with accounts of this type. Not tested with a real identity provider. |
| Shibboleth, which is SAML-based (`auth_shibboleth`) | Tested by the automated suite with accounts of this type. Not tested with a real identity provider. |
| SAML2 plugin (`auth_saml2`, third-party) and other SSO plugins | Expected to work the same way, because only the account's sign-in method being enabled is checked. Not tested: the plugin is not part of Moodle. |

When an administrator disables a sign-in method, tokens of its users stop working on the next request.

## Tools

All tools are read-only. "Tested" means automated tests pass on Moodle 4.5 and 5.3 locally and on 4.5 to 5.3 in CI, and
the tool was called through the official MCP SDK client on real 4.5 and 5.3 sites.

| Tool | Toolset | Moodle API used | Status |
|---|---|---|---|
| `moodle_get_current_user` | core | Session user | Tested |
| `moodle_list_my_courses` | courses | `enrol_get_my_courses()` | Tested |
| `moodle_search_courses` | courses | `core_course_category::search_courses()` | Tested |
| `moodle_get_course` | courses | Course record after Moodle's course access check | Tested |
| `moodle_get_course_contents` | courses | `get_fast_modinfo()` | Tested |
| `moodle_list_categories` | courses | `core_course_category::make_categories_list()` | Tested |
| `moodle_get_activity` | courses | `get_fast_modinfo()`, `core\activity_dates`, `core_availability\info_module` | Tested with assign, quiz and page. Works generically for other types; those are not individually tested. |
| `moodle_list_course_participants` | users | `get_enrolled_users()`, Moodle's user details function for field visibility | Tested |
| `moodle_list_course_groups` | users | `groups_get_all_groups()`, `groups_get_all_groupings()` | Tested |
| `moodle_list_grade_items` | grades | `grade_item::fetch_all()` | Tested |
| `moodle_get_user_grades` | grades | External function `gradereport_user_get_grade_items` | Tested |
| `moodle_list_item_grades` | grades | `grade_grade::fetch_users_grades()` | Tested |
| `moodle_list_calendar_events` | calendar | `core_calendar\local\api::get_events()` | Tested |
| `moodle_get_activity_completion` | completion | `completion_info` | Tested |
| `moodle_list_course_completion` | completion | `completion_info::get_progress_all()` | Tested |

Known gaps in these tools:

- `moodle_list_course_participants` has no name search and lists active enrolments only.
- `moodle_list_calendar_events` is capped by a limit instead of being paginated.
- Course completion criteria details are not returned, only whether the course is complete.
- Group visibility settings introduced in Moodle 4.2 are applied by Moodle's group API but have no dedicated test here.

Everything else in the project brief is **not implemented yet**: all write tools, confirmation of sensitive operations,
bulk operations, file handling, quiz attempts and assignment submissions, competencies, messaging, reports, backup,
third-party plugin discovery, the adapter SDK, and the administrator dashboard and audit dashboard.
