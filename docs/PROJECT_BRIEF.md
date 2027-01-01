# Project Brief: AI Integration Platform for Moodle

**Component:** `local_aiintegration` (Moodle local plugin)
**Display name:** AI Integration (MCP)
**Integration standard:** Model Context Protocol (MCP), Streamable HTTP transport
**Target clients:** Claude, ChatGPT, Gemini, and any other MCP-compatible client

---

## 0. How to work from this brief

You are building a production Moodle plugin over several phases. This brief describes the whole product, but you build and verify one phase at a time (section 19).

When requirements pull against each other, resolve them in this order:

1. **Security and permission correctness.** An employee must never be able to do through AI what they cannot do in the Moodle interface.
2. **Honesty about what works.** A tool that is not implemented and tested is not exposed and not documented as supported.
3. **Moodle-native implementation.** Supported Moodle APIs, coding standards, and upgrade paths.
4. **Breadth of coverage.** More tools come last, never at the cost of the three above.

Section 2 lists decisions that have recommended defaults. Use the defaults unless the project owner has changed them. If you hit a decision that is not covered here and that would be expensive to reverse (database schema, public adapter interface, authentication model), stop and ask rather than guess.

Verify external facts at build time instead of relying on memory: the current MCP specification revision, what authentication each AI client accepts, current Moodle releases, and the signatures of the Moodle APIs you call. These all change faster than this brief.

At the end of each phase, stop and report (section 19). Do not start the next phase until the project owner confirms.

## 1. Vision and principles

Employees (teachers, course managers, administrators) should be able to do their existing Moodle work by giving natural-language instructions to an external AI assistant, instead of navigating the Moodle interface.

The plugin is an MCP server inside Moodle. It exposes Moodle operations as MCP tools. It does not call any AI model itself, and it is unrelated to Moodle's core AI subsystem (`core_ai`, `aiprovider_*`, `aiplacement_*`).

Principles:

- **The AI acts as the employee, never as more than the employee.** Every request runs as the Moodle user who owns the credential, under that user's real roles, capabilities, contexts, group restrictions, and enrolments.
- **Moodle stays the single source of truth** for users, permissions, courses, activities, and records. The plugin stores only its own tokens, configuration, and audit data.
- **Nothing is exposed by default.** Installing this plugin, or any other plugin, grants no AI access until an administrator enables it and the employee holds the required capability.
- **Administrator approval narrows access; it never widens it.** Approving a tool makes it available to employees who already have the Moodle permission for the underlying operation.
- **This is a native Moodle plugin**, installable from a ZIP, with no external services, daemons, or Composer/Node runtime dependencies beyond what Moodle ships.

## 2. Decisions and defaults

| Decision | Default | Notes |
|---|---|---|
| Supported Moodle versions | 4.5 LTS, 5.0, 5.1, 5.2, and 5.3 | Every version in this range is declared in `version.php` (`$plugin->requires` for 4.5, `$plugin->supported` covering 4.5 to 5.3), tested in CI, and listed in the support matrix. Confirm release details and each version's requirements at moodledev.io. Moodle 5.1+ moved web-served code under `public/`; never hard-code paths or URLs, build them with `moodle_url` and `$CFG`. Where an API differs between versions, branch on the version inside a small wrapper rather than dropping the older version. |
| PHP versions | Whatever each supported Moodle version requires | |
| Licence | GPL v3 or later | The repository currently contains a GPL v2 `LICENSE` file; replace it. |
| Authentication, phase 1 | Personal access token sent as `Authorization: Bearer` | Works with developer-style clients that accept a custom header (for example Claude Code, Gemini CLI, IDE clients, config-file based desktop clients). |
| Authentication, phase 2b | OAuth 2.1 authorization server per the MCP authorization spec | Required in practice for hosted connectors in ChatGPT and Claude web/desktop/mobile, which generally do not accept a pasted token. Verify each client's current requirements before building. |
| Default token validity | 8 hours | With static tokens this means re-pasting a token into the client daily. This is acceptable for phase 1; OAuth with refresh removes the friction. |
| Who may use the integration | Users holding `local/aiintegration:use`; granted by default to the `editingteacher` and `manager` archetypes only | Never guests. Not students by default. |
| Site administrators | Allowed, but controlled by a separate admin setting, off by default | Site admins bypass capability checks, so an admin token is the highest-risk credential. |
| Confirmation of sensitive operations | Two-step preview and confirm inside MCP (section 11), with an optional stricter mode requiring approval in the Moodle UI | |
| Repository layout | Repository root is the plugin root (`version.php` at top level) | |

## 3. Scope tiers

"Comprehensive coverage" is the direction, not a phase-1 promise. Build in tiers and finish each tier before starting the next.

- **Tier 1 (must ship):** tokens, MCP server, permission engine, audit log, admin approval; read tools for courses, categories, sections, activities, participants, grades, calendar, completion; write tools for courses, sections, Page, URL, Label, File, Folder, Assignment, Forum (including announcements), and enrolments, groups.
- **Tier 2:** Quiz and question bank, Book, Lesson, Choice, Feedback, Glossary, Database, Wiki, Workshop, H5P, SCORM and IMS package upload, grade updates, messaging, bulk operations, file management, generic External API bridge for third-party plugins, adapter SDK.
- **Tier 3:** competencies and learning plans, reports and analytics, backup and restore, OAuth-related polish, reference adapters for popular third-party plugins.

Chat and Survey were removed from Moodle core in recent releases; treat them like any other optional plugin and expose them only if installed.

Keep a living **support matrix** (`docs/support-matrix.md`): one row per tool, with columns for Moodle versions tested, the Moodle API used, and status (implemented and tested / implemented, untested / not supported and why).

## 4. Architecture

Keep these as separate namespaced components under `classes/`, with dependencies pointing inward toward the permission engine:

- `auth` — token and OAuth credential verification, user session setup.
- `mcp` — transport (HTTP handling) and protocol (JSON-RPC, lifecycle, tools) as separate layers.
- `registry` — tool definitions, discovery, per-user filtering.
- `execution` — validation, permission checks, confirmation, invocation, result shaping.
- `permission` — the single place capability and context checks are made.
- `tools\core\*` — Moodle core tools, grouped by area.
- `adapter` — the public SDK: interfaces and base classes third parties implement.
- `bridge` — the generic External API bridge (section 10).
- `audit`, `ratelimit`, `privacy`, `task`, `output`, `form`, `external`.

The main plugin must contain no code that references a specific third-party plugin. Everything in `adapter` is a public, versioned API: document it and do not break it without a version bump.

## 5. Authentication and tokens

### 5.1 Personal access tokens

Employees manage their own tokens on the **AI Integrations** page (section 16).

- Generate with `random_bytes` (at least 32 bytes), encoded with a recognisable prefix (for example `mai_`) so leaked tokens can be found by secret scanners.
- Store only a SHA-256 hash (optionally HMAC with a site secret). Tokens are high-entropy, so a fast hash is correct here and allows indexed lookup; do not use a password hash. Compare with `hash_equals`.
- Also store a short non-secret identifier (prefix plus last four characters) for display and audit.
- Show the plaintext once, immediately after creation, with a copy button. It is never retrievable afterwards and never written to logs, audit records, events, or error messages.
- Each token belongs to exactly one user. Users can only create, view, and revoke their own. Generation is blocked during a "log in as" session and for guest, suspended, and deleted users.
- Each token records: name, creation time, expiry, last used time, last client name and IP, and scope.
- **Token scope (new):** the employee chooses read-only or read-write when generating, and optionally limits the token to selected toolsets. The effective permission is the intersection of token scope, admin configuration, and Moodle capabilities.
- Revocation takes effect on the next request. Regenerate means revoke and create.

Admin-configurable: allowed validity options (1, 2, 4, 8, 12, 24, 48, 72 hours, or a custom duration up to an admin-set maximum), default validity, maximum active tokens per user, behaviour at the limit (refuse, or revoke the oldest), optional IP allowlist (site-wide and per token), and a scheduled task that deletes expired tokens after a retention period.

### 5.2 Per-request authentication

On every request, in this order: site and plugin enabled; HTTPS (if required); token present, well-formed, hash found, not revoked, not expired; IP allowed; user exists, is confirmed, not suspended, not deleted, not guest; user's authentication method still permits login; user still holds `local/aiintegration:use`; site policy agreement and forced password change states are respected; maintenance mode blocks non-admins.

Then establish the request as that user the way Moodle's web service layer does (no cookies, no persistent session), so that `$USER`, capability checks, and event attribution are all correct.

Failures return HTTP 401 with a `WWW-Authenticate` header and no detail that helps distinguish "wrong token" from "expired token" to an unauthenticated caller. Record them as security events.

### 5.3 OAuth 2.1 (phase 2b)

Implement the authorization flow defined by the current MCP authorization specification: protected resource metadata, authorization server metadata, authorization code with PKCE, client registration as the spec currently requires, short-lived access tokens, rotating refresh tokens. The employee signs in to Moodle normally (including SSO and MFA) and approves a consent screen showing the client name and requested scope. Access tokens obey the same validity policy, scope model, revocation, and audit as personal tokens, and appear in the same list on the employee page. Employees never give their Moodle password to an AI client.

## 6. MCP server

Implement the server from the official specification at https://modelcontextprotocol.io/ — do not invent protocol behaviour. Do not add a runtime dependency on an SDK that needs Composer unless it is vendored in a way the Moodle plugin directory accepts.

- **Transport:** Streamable HTTP on a single endpoint in the plugin (the URL is fixed by the plugin and shown to admins and employees; it is not configurable). Handle POST with a JSON response. PHP under typical Moodle hosting is poorly suited to long-lived streams, so run stateless: return 405 for GET if server-initiated streams are not offered, and do not depend on session affinity.
- **Protocol:** JSON-RPC 2.0, `initialize` with protocol version negotiation, `ping`, `tools/list` with cursor pagination, `tools/call`. Support the latest stable spec revision and the previous revisions still used by major clients; state the supported revisions in the docs. Honour the `MCP-Protocol-Version` header.
- **Results:** return both human-readable `content` and `structuredContent` conforming to a declared `outputSchema`. Distinguish protocol errors (JSON-RPC error) from tool execution errors (`isError: true` with an actionable message the model can use to correct itself).
- **Tool annotations:** set `readOnlyHint`, `destructiveHint`, `idempotentHint`, and a human-readable title on every tool.
- **Transport security:** validate the `Origin` header, enforce maximum request size before parsing, enforce a per-request time limit, reject malformed JSON-RPC early.
- **Client identification:** record `clientInfo` from `initialize` where the client supplies it, and the user agent. Treat both as untrusted labels.
- **Out of scope unless needed later:** resources, prompts, sampling. Note them as not implemented in server capabilities.

Verify interoperability with the MCP Inspector and with at least two real clients before claiming compatibility with any client by name.

## 7. Tool registry and tool design

### 7.1 Discovery

`tools/list` for a given request returns only tools where all of the following hold: the tool's provider is enabled and approved by an administrator; the tool is supported on this Moodle version; any plugin it depends on is installed, enabled, and adapter-compatible; the token's scope includes it; and the user could plausibly use it (holds the required capability in at least one context).

Listing is a convenience filter. **Authorization is decided again, in full, inside every `tools/call`** against the specific target context. Cached data may speed up listing but is never the basis for allowing a call, and caches are invalidated on configuration, approval, and version changes.

### 7.2 Keeping the tool list usable

AI clients degrade when given hundreds of tools. Design for this:

- Group tools into **toolsets** (for example: courses, content, assessment, grades, users, communication, files, reports, one per approved third-party plugin). Admins enable toolsets; employees may narrow further per token.
- Prefer one well-parameterised tool over many near-duplicates where it stays clear (for example a single `moodle_list_activities` with a type filter). Do not go so far that a tool's schema becomes a union of unrelated shapes.
- Aim for a default-enabled set of roughly 40 tools or fewer.

### 7.3 Tool definition

Every tool declares: a stable name (`moodle_<verb>_<noun>`, and `<component>_<verb>_<noun>` for third-party tools), title, description written for a model (what it does, when to use it, what it returns, important limits), JSON Schema for input and output, operation class (read, write, sensitive), required capabilities and context level, toolset, and minimum Moodle version.

Design rules:

- Accept and return stable identifiers (course id, cmid, user id) and include human-readable names alongside ids in output so the model can talk to the user about them.
- Paginate every list. Enforce an admin-configured maximum page size. Return a cursor or next offset and a total where cheap.
- Keep responses compact: summaries by default, a `fields` or `detail` option for more.
- Validate input against the schema, then with Moodle parameter cleaning (`PARAM_*`), before any permission check that depends on the values.
- A successful result means the Moodle operation completed. Where practical, read back the created or changed object and return it. Never return success for an operation that was only queued, except for async jobs (section 12), which say so explicitly.
- Tool descriptions and schemas are static text written by developers. Never interpolate course content, user input, or database values into them.

## 8. Permission enforcement

All checks go through the `permission` component, using Moodle's Access API and Context API. Every tool call does the following, in order:

1. Authenticate (section 5.2).
2. Confirm the tool is still enabled, approved, in scope, and within rate limits.
3. Validate parameters.
4. Resolve the target object and its context. A missing object and a forbidden object return the same error to avoid leaking existence.
5. Check access the way the Moodle UI would: `require_login`-equivalent course and activity access (visibility, enrolment, availability restrictions), then `require_capability` for the operation, then group mode and group membership where the data is per-user.
6. For sensitive operations, check the confirmation step (section 11).
7. Execute through supported Moodle APIs (section 9).
8. Write the audit record, on success and on failure.

Rules:

- There is no parameter, header, or tool that lets a caller act as another user.
- User data returned by tools follows the same field-level rules Moodle applies (identity fields policy, hidden profile fields, `moodle/user:viewdetails`, `moodle/site:viewuseridentity`, hidden grades and grade items, anonymous or blind marking).
- Prefer calling Moodle code that already performs its own capability checks, and still perform the explicit check first so failures are consistent and auditable.

## 9. Moodle core coverage

Implement the areas below in tier order (section 3). For each operation, use the first available option in this list and record which one in the support matrix:

1. A core External API function (called internally as the current user).
2. A documented core PHP API (for example `create_course`, `add_moduleinfo` / `update_moduleinfo`, `course_delete_module`, enrolment plugin APIs, `groups_*`, `grade_update` and gradebook classes, calendar event API, completion API, competency API, messaging API, File API, backup and restore controllers).
3. A core function that is not formally documented but is the only route the Moodle UI itself uses (question type `save_question`, quiz structure functions, and similar). This is permitted for core only, must be isolated behind a small wrapper, covered by a test on every supported Moodle version, and flagged in the support matrix.

Do not write to core tables directly for anything a Moodle API handles.

**Courses:** search, get, create, update, visibility, format and format options, categories (list, create, update, move), sections (list, create, update, reorder, show/hide, delete).

**Activities and resources, generic:** list in a course, get details, show/hide, move, duplicate, update common settings (name, description, availability dates, completion, group mode), delete.

**Per module type:** create and update type-specific settings for Page, URL, Label, File, Folder, Book (with chapters), IMS content package, Assignment, Forum (plus discussions and posts), Quiz, Lesson, SCORM, H5P, Feedback, Choice, Database, Glossary (plus entries), Workshop, Wiki, and any other installed core module that is feasible. Module types without specific support still work through the generic tools.

**Questions and assessment:** question categories; create, edit, list, and move questions for the question types you have implemented and tested (start with multiple choice, true/false, short answer, numerical, essay, matching); add and reorder questions in a quiz; quiz settings and overrides; read quiz attempts and assignment submissions where authorised.

**Users and enrolments:** search users, get permitted profile fields, list course participants with roles and groups, enrol, unenrol, change enrolment status and dates (through the enrolment plugin's API, manual enrolment first), groups and groupings (create, update, delete, membership).

**Grades:** gradebook structure, grade items and categories, read grades for a course or a user, update grades and feedback, grader and user report data.

**Other:** calendar events, course and activity completion (read; manual override where authorised), competencies and learning plans, messaging and notifications, logs and report data that have a supported API, course backup and restore (async).

Custom Certificate and other non-core plugins belong in section 10.

## 10. Third-party plugins

### 10.1 Discovery

Enumerate installed plugins of every type through `core_plugin_manager`. For each, record component, type, name, version, enabled state, and what integration routes exist. Refresh on a scheduled task and after any upgrade.

### 10.2 Integration routes

1. **Generic External API bridge (primary universal mechanism).** Any plugin that declares external functions in `db/services.php` can be exposed without custom code. The bridge reads each function's declared parameters and return structure, converts them to JSON Schema, takes the read/write class from the declared `type`, treats all `write` functions as at least standard-write, and invokes the function as the current user. External functions validate their own parameters and context; the bridge adds admin approval, scope, rate limiting, confirmation, and audit. Functions marked for AJAX login-free use, or that are deprecated, are excluded.
2. **Adapters.** A plugin (the third-party plugin itself, or a separate small plugin written by anyone) provides a class implementing the adapter interface. Discover adapters through one documented mechanism (a Hooks API callback, or a fixed class name in the component's namespace; choose one and document it). Adapters are always installed as Moodle plugin code by an administrator. There is no feature for uploading, pasting, or evaluating code through the web interface.

A plugin with neither route is shown as "requires an adapter". Never expose arbitrary PHP functions, internal classes, or database tables.

### 10.3 Adapter SDK

An adapter declares: the component it integrates and the version range it supports; its tools (same definition as section 7.3); for each tool, required capabilities, context resolution, operation class, validation, execution callback, and what to record in the audit log. Provide base classes that make the secure path the easy path: the base class performs the permission pipeline, and the adapter supplies only resolution and execution.

Ship, outside the main plugin directory (for example under `examples/`):

- a minimal example adapter plugin with tests, used as the SDK's integration test;
- at least one real reference adapter (suggested: Attendance or Custom Certificate), built in tier 3.

Developer documentation covers the interface, a walkthrough, the testing harness, and versioning policy.

### 10.4 Administrator control

Nothing discovered is exposed until approved. In the **Plugin and Tool Manager**, administrators can, per plugin: approve or reject; enable or disable; enable or disable each tool individually; restrict to specific roles or require an additional capability; override the operation class upward (for example mark a write tool as sensitive); view every registered tool with its full description and schema; run a self-test; view recent errors; revoke.

Administrators must review tool descriptions before approval, because a third-party tool description is text that will be shown to an AI model (a known attack surface). The approval records which version's tool definitions were approved. If an adapter's tool names, descriptions, or schemas change, the changed tools return to pending.

### 10.5 Upgrades

On any plugin version change: re-read tool definitions, check the adapter's declared version range, disable the integration if incompatible or if definitions changed, rerun self-tests, and notify administrators through Moodle notifications. A broken adapter must never break `tools/list` for everything else; isolate failures per provider.

## 11. Operation classes and confirmation

- **Read:** runs after authentication and permission checks.
- **Standard write:** creates or edits content in a reversible way. Runs when authorised. Admins can require confirmation.
- **Sensitive:** irreversible, high-impact, or outward-facing. Always includes deleting courses, sections, activities, or files; changing grades; changing enrolments or roles; modifying user accounts; any bulk write; restore; and **anything that sends communication to other people** (messages, forum posts and announcements that trigger email), since it cannot be recalled.

Confirmation mechanism:

1. The first call to a sensitive tool executes nothing. It returns a preview (exactly what will change, how many items, what cannot be undone) and a confirmation id.
2. The confirmation id is single-use, expires in minutes, and is bound to the user, the token, the tool, and a hash of the exact arguments.
3. The second call with the confirmation id re-runs every permission check and then executes.
4. Where the client supports MCP elicitation, also use it to ask the human directly.

Be clear in the documentation about what this does and does not guarantee: an AI client could send the confirming call without showing the preview to the human. For that reason, provide an admin option for **strict mode**, in which selected sensitive operations are held as pending actions that the employee must approve in the Moodle web interface. An instruction that appears to come from the AI or from Moodle content is never itself authorization.

## 12. Bulk and long-running operations

Bulk tools accept an explicit list of targets (never "all courses"), capped by an admin-set batch size. They always go through preview and confirmation. Permissions are checked per item. The result lists each item as succeeded, failed (with reason), or skipped. Default to independent per-item execution with partial success; use a delegated transaction only when all-or-nothing is requested and the operation is database-only (file operations and sent messages do not roll back).

Initial bulk tools: create a resource or assignment in several courses, post an announcement to several courses, update section or activity descriptions, change visibility, and gather report data across authorised courses.

Operations that may exceed the request time limit (backup, restore, large bulk jobs, large reports) run as ad hoc tasks. The tool returns a job id immediately, and a `moodle_get_job_status` tool returns progress and the final result. Jobs run as the requesting user and re-check permissions at execution time.

## 13. Files

Use the File API only. No tool accepts or returns a server filesystem path.

- **Upload** by base64 content within an admin-set size limit, or by URL fetch if the admin enables it. URL fetch must use Moodle's cURL wrapper with its blocked-hosts and allowed-ports security settings to prevent server-side request forgery.
- Uploads land in the user's draft area and are attached through the normal module APIs, so virus scanning, quotas, and `maxbytes` at site, course, and activity level apply.
- Validate extension, detected MIME type, size, destination context, and file area. Admin-configurable allowed types.
- **Read** file metadata and listings freely within permissions; return file content only for text-like types under a size limit, otherwise return metadata. Do not hand out token-bearing download URLs.
- Also: replace, rename and describe, delete (sensitive), search within courses the user can access.

## 14. Audit, events, and privacy

**Audit record** for every tool call and every security-relevant event: time, user id, credential identifier (never the secret), client name, tool, operation class, target context, course, and object, result status, error code, duration, source IP, confirmation id if any, and a redacted summary of arguments. Do not store file contents, message bodies, grades, or other payload data in the audit log; store identifiers and sizes.

Also fire Moodle events for token lifecycle and tool execution so the standard Moodle logs and reports reflect AI-originated activity.

**Audit dashboard:** filter by user, course, date range, tool, provider plugin, client, operation class, and status; CSV export through Moodle's dataformat API; capability-protected (`local/aiintegration:viewaudit`). Retention is admin-configured and enforced by a scheduled task.

**Privacy API:** implement a full provider. Declare all stored personal data, support export and deletion per user, and document retention. This is required for the Moodle plugins directory and for GDPR.

## 15. Administrator interface

Under Site administration, using admin settings and Moodle forms and templates:

- **General:** enable or disable the integration; endpoint URL (display only); token policy; rate limits (per token, per user, per IP, for reads and writes separately); request timeout; maximum payload; pagination limits; enabled toolsets.
- **Security:** require HTTPS; IP restrictions; allowed origins; site-admin access switch; audit on/off and retention; operation classes that need confirmation; strict mode; file restrictions; URL fetch on/off.
- **Clients:** enable or disable authentication methods; connection instructions per client; a self-test page that exercises the endpoint and reports protocol compatibility.
- **Plugin and Tool Manager:** section 10.4.
- **Dashboard:** integration status; active, expired, and revoked credentials; request volume and error rate over time; active clients; most used tools; most active users; discovery results; approved, pending, and failing integrations; recent security events (failed authentication, rate limiting, denied permissions, rejected confirmations); link to the audit log. Admins can revoke any user's credentials.

Capabilities: `local/aiintegration:use`, `:manage` (configuration and plugin approval), `:viewaudit`, `:managealltokens`. Declare risk bitmasks accurately.

## 16. Employee interface

A responsive **AI Integrations** page, linked from the user menu or preferences, built with Moodle templates and accessible to WCAG AA:

- Whether the integration is available to them, and why not if not.
- Their credentials: name, scope, created, expires (with time remaining), last used, last client; generate, revoke, regenerate.
- The endpoint URL with a copy button.
- Step-by-step connection guides for each supported client, generated with the correct URL filled in. Only list a client once the connection has actually been tested with it, and say which authentication method each needs.
- Which toolsets they currently have access to.
- Their own recent activity.

All state-changing actions require a session key.

## 17. Security requirements

In addition to everything above:

- Rate limiting implemented on Moodle's cache API or a dedicated table, returning HTTP 429 with `Retry-After`.
- Input validation at the schema layer and the Moodle parameter layer. Output passed through Moodle's formatting and external-output handling; HTML fields returned with their format, with a plain-text option.
- Errors returned to clients never include stack traces, SQL, file paths, or other users' data, regardless of the site's debug setting.
- **Prompt injection.** Course content, forum posts, submissions, file contents, and user profile text are untrusted and may contain text aimed at the AI model. The server cannot control the model, so it limits the damage: untrusted content is returned only inside clearly labelled data fields, never in tool descriptions, error messages, or instructions; sensitive operations require confirmation; scope and capability checks do not depend on anything the model says; and the documentation tells administrators and employees about the risk.
- Write a threat model (`docs/security.md`) covering at least: stolen token, malicious or compromised AI client, prompt injection through content, malicious adapter or tool description, privilege escalation through tool parameters, enumeration of hidden objects, denial of service, and server-side request forgery. Map each threat to its mitigation and its test.

## 18. Standards, testing, and tooling

- Follow https://moodledev.io/ and the Moodle coding style. Use the Access, Context, External, File, Database (DML/DDL with `install.xml` and `upgrade.php`), Events, Hooks, Privacy, Forms, Cache, Task, and Output APIs as appropriate. All user-facing text in language strings. Clean uninstall.
- **Development environment:** run a real Moodle (for example with moodle-docker) so tests execute. If the environment cannot run Moodle, say so plainly and mark everything as untested rather than implying otherwise.
- **CI:** GitHub Actions with `moodle-plugin-ci`, running lint, code checker, PHPDoc checker, validation, savepoints, Mustache lint, PHPUnit, and Behat across a matrix of every supported Moodle version (4.5, 5.0, 5.1, 5.2, 5.3), the PHP versions each one supports, and both PostgreSQL and MariaDB/MySQL.
- **PHPUnit:** token lifecycle; authentication failure modes; every tool against several roles (manager, editing teacher, non-editing teacher, student, unenrolled user) and several courses, asserting both the returned result and the resulting Moodle state; group and visibility restrictions; rate limiting; confirmation flow; bulk partial failure; file validation; audit records; privacy provider; plugin discovery; bridge schema conversion; adapter registration, compatibility, and failure isolation.
- **Negative tests are as important as positive ones:** for each write tool, at least one test proving an unauthorised user is refused and nothing changed.
- **Protocol tests:** an end-to-end test that speaks real HTTP JSON-RPC to the endpoint through initialize, list, and call; plus a documented manual check with the MCP Inspector and real clients.
- **Behat:** employee token page and the main admin screens.

## 19. Phases

Each phase is a vertical slice that works end to end.

- **Phase 0 — Foundations.** Confirm section 2 decisions, check current MCP spec and client authentication requirements, set up the development environment and CI, create the plugin skeleton, write the initial support matrix and threat model outline.
- **Phase 1 — Connect.** Tokens, employee page, authentication, MCP server, audit logging, rate limiting, and two or three read tools (for example list my courses, get course contents). A real client can connect and call a tool.
- **Phase 2 — Read.** Permission engine, registry, toolsets, token scopes, all tier-1 read tools, admin settings.
- **Phase 2b — OAuth.** Authorization server flow so hosted clients can connect.
- **Phase 3 — Write.** Tier-1 write tools, operation classes, confirmation flow, file upload.
- **Phase 4 — Third-party.** Plugin discovery, External API bridge, adapter SDK, example adapter, Plugin and Tool Manager, upgrade handling.
- **Phase 5 — Depth.** Tier-2 tools, bulk operations, async jobs, admin dashboard, audit dashboard and export.
- **Phase 6 — Breadth.** Tier-3 tools and reference adapters.
- **Phase 7 — Release.** Full security test pass against the threat model, compatibility matrix run, documentation, packaging.

At the end of every phase, deliver and then stop for review:

- working code committed, with CI passing (or an exact list of what fails and why);
- the test commands that were run and their results;
- the updated support matrix: what is implemented and tested, what is implemented but untested, what is not supported;
- known limitations and open questions.

## 20. Deliverables

1. `local_aiintegration` source with install and upgrade scripts, and an installable ZIP validated by `moodle-plugin-ci`.
2. Employee and administrator interfaces as described.
3. MCP server, core tools, External API bridge, adapter SDK, example adapter.
4. Automated tests and CI configuration.
5. Documentation: installation guide; administrator guide; connection guide per tested client; adapter developer guide; support matrix (Moodle versions and tools); third-party integration matrix (tested plugins only); threat model and security test report; example workflows.

## 21. Acceptance criteria

Each of these is demonstrated by a named automated test or a documented manual test:

- An employee generates a token, connects a real MCP client, and lists and calls tools.
- Administrator token validity settings are enforced; expired, revoked, out-of-scope, and wrong-IP credentials are rejected.
- A read-only token cannot perform any write.
- For every write tool, a user lacking the capability is refused and Moodle state is unchanged.
- A user cannot see or infer courses, activities, users, or grades hidden from them in the Moodle UI.
- Changing a user's role, an admin setting, or a plugin approval changes tool availability on the next request.
- Sensitive operations do not execute without a valid confirmation; a confirmation cannot be reused or applied to different arguments.
- A third-party plugin's external functions can be approved and used through the bridge; an adapter installed as a separate plugin is discovered, approved, and used; neither is exposed before approval.
- An incompatible or failing adapter is disabled without affecting other tools.
- Every tool call and security event appears in the audit log, with no secrets or payload data.
- The privacy provider passes Moodle's privacy tests.
- CI passes on every Moodle and PHP version in the support matrix.
- Every tool listed as supported in the documentation has a passing test.

**Ultimate objective:** an employee can manage, through natural-language instructions, practically everything they are authorised to manage in Moodle, whether the functionality comes from core or from an administrator-approved plugin, with Moodle's own permissions deciding every action.
