# Security test report

Release 0.10.0. This report says what was tested against the [threat model](security.md), how, and with what result.
It was written by the same party that wrote the code. It is not an independent audit or a penetration test, and it
should not be read as one.

## Scope and method

- **Automated tests** in Moodle's PHPUnit framework, run on Moodle 4.5 (PostgreSQL 16) and 5.3 (PostgreSQL 17) locally
  and on Moodle 4.5, 5.0, 5.1, 5.2 and 5.3 in CI. They send real HTTP-shaped requests through the endpoint code, with
  real tokens, as users holding real Moodle roles, and then inspect the database.
- **Sweeps**: two tests call every built-in tool with the same attack (see below), so that no tool depends on someone
  remembering to write its negative test.
- **Manual tests on running sites** (Moodle 4.5 and 5.3, PHP's built-in web server): real MCP clients over HTTP, a
  real browser for the pages, forged requests against the management pages.
- **Not done**: independent review, fuzzing, load testing, testing behind Apache or nginx or a reverse proxy, testing
  with a real identity provider, testing with an antivirus scanner configured.

## Results

174 automated tests with 7396 assertions pass on both local versions. 7 Behat scenarios pass on both.

| Area | What was attempted | Result |
|---|---|---|
| Credentials | Expired, revoked, malformed, unknown and other people's tokens; tokens of suspended, deleted and unconfirmed users; disabled sign-in method; lost capability; wrong IP address; guessing | All rejected with one identical response; guessing throttled. `endpoint_test`, `token_manager_test` |
| Token storage | Search of every plugin table and every event for the token after use | Only the hash and a 4+4 character hint are stored. `token_manager_test`, `security_test::test_nothing_sensitive_is_recorded` |
| OAuth | Missing or wrong PKCE verifier, reused code, code for another client, unregistered or look-alike return address, replayed refresh token, requests after the user lost access, open redirect | All refused; a replay ends the connection. `oauth_test` (15 tests) |
| Transport | HTTP instead of HTTPS, foreign browser origin, oversized body, wrong content type, malformed JSON-RPC, mismatched headers, GET and DELETE | All refused with the correct status. `endpoint_test`, `protocol_test` |
| Read-only tokens | Calling every kind of write tool | Not listed and refused. `protocol_test::test_read_only_token_cannot_reach_write_tools` |
| Other people's courses | Every tool that takes a course, activity, user, group, discussion, post or grade item, called by a teacher of a different course (94 tools) | Every call refused with an answer that does not reveal whether the target exists; 37 tables unchanged. `security_test::test_no_tool_reaches_into_a_course_the_user_is_not_in` |
| Students | Every tool that changes something, called by a student of the course with a read-and-write token (all except what Moodle lets students do: post and reply in a forum, add a glossary or database entry, write a wiki page, keep a personal calendar, send a message) | Every call refused or not offered; 37 tables unchanged. `security_test::test_a_student_cannot_change_the_course_through_any_tool` |
| Hidden things | Hidden courses, activities, sections, grade items and grades; other groups in separate-groups courses; question-and-answer forums; anonymous marking | Left out or refused, as in the Moodle interface. `tools_test`, `read_tools_test`, `communication_test`, `assessment_test` |
| Identity | Arguments, headers, cookies and protocol metadata naming another user | Rejected or ignored; the request runs as the token's owner. `security_test::test_the_caller_cannot_name_another_user_as_the_actor` |
| Injection | SQL fragments, wildcards, null bytes, path traversal, template syntax, script and event-handler markup, right-to-left override, over-long strings, in search, file-name and content arguments | No internal error, no leak, no extra results; stored markup comes back inert. `security_test::test_hostile_strings_in_arguments_are_harmless` |
| Prompt injection | Instructions planted by a student in an activity name, a description, a forum post and a group | Tool list and server instructions byte-identical before and after; the text appears only inside result data; a sensitive operation still required confirmation. `security_test::test_moodle_content_cannot_change_what_the_tools_say`. This limits what injected text can do; it cannot stop a model from being influenced by it. |
| Confirmation | Running a sensitive tool without a confirmation; reusing one; using it with other arguments, another tool, another token of the same user, another user; after expiry; approving in strict mode as the assistant | All refused. `write_activity_test`, `write_users_test`, `communication_test` |
| Files | Executables, scripts disguised by extension, oversized files, path separators in names; reading with traversal names | Rejected, nothing created; names only matched within one resource. `write_activity_test::test_create_file_and_folder`, `communication_test::test_course_files` |
| Third-party plugins | Calling a plugin tool before approval; after its definition changed; from a failing or incompatible adapter; a write tool left unticked | Not offered and refused; failures contained to the plugin. `provider_test` (10 tests), both adapter suites |
| Audit log | Every call, refusal and failed sign-in produces a line; payload text and secrets searched for in the log | Present; text absent. `security_test::test_nothing_sensitive_is_recorded`, `report_test` |
| Privacy API | Export and deletion of a user's tokens, audit lines, connections and jobs | `privacy/provider_test` |
| Management pages, not signed in | All seven pages | Redirect to the login page (both versions) |
| Management pages, as a teacher | Dashboard, audit log, CSV download, all tokens, plugin manager, plugin page | "Access denied" on each (both versions) |
| Management pages, as a student | The user's *AI Integrations* page | "You do not have permission to use AI integrations." |
| Cross-site request forgery | Revoking a token, generating a token, deciding a pending approval, revoking as administrator, approving and rejecting a plugin, giving consent: each without a session key, revocation also with a wrong one | All refused ("sesskey missing"); no token was created or revoked; the teacher's token still worked afterwards (both versions) |
| Session confusion | The MCP endpoint called with a signed-in browser's cookies and no token | 401 |

## Findings of this pass, and what was done

1. **The audit log kept some free text.** Arguments were recorded unless their name was on a list of sensitive names.
   Tools added later had arguments the list did not know (`question`, `definition`, `remark`), and any argument a
   third-party tool defines would have been recorded if shorter than 100 characters. Fixed: text is now recorded only
   for a fixed list of label arguments; everything else is recorded as a length.
2. **Used confirmations kept their preview.** A preview can quote a message that is about to be sent. It stayed in the
   database for a day after expiry. Fixed: the preview is emptied when the confirmation is used or rejected, and
   expired confirmations are deleted at the next cleanup run.

3. **Stored files had no owner (found while adding H5P, release 0.8.0).** Files the plugin stored for a user did not
   record that user. Moodle treats an ownerless file as belonging to the site, and decides by a package's owner whether
   an H5P package may install new content types. With the H5P tool added, a teacher could therefore have installed H5P
   content types, which Moodle reserves for managers. It was caught by the tool's own test before release; before
   0.8.0 there was no H5P tool, so the missing owner had no such effect on file and folder resources. Fixed: the
   owner, author and licence are recorded as Moodle's own upload does.

All three fixes have tests. Finding 3 would have let a teacher do something Moodle does not allow them; it never
shipped. The other two did not allow a user to read or change anything beyond their Moodle permissions.

### Administration tools (new in 0.9.0)

| What was attempted | Result |
|---|---|
| A teacher calling the user account tools, or restore | Not offered; "unknown tool" |
| A manager suspending a site administrator, the guest account or themselves | Refused |
| Setting a password or a username through the user tools | Refused as an unknown argument |
| A teacher assigning the manager, course creator or a made-up role; removing their own role | Refused |
| Assigning a role to someone outside the course | Refused, as for a user who does not exist |
| Restoring another user's backup, or into a category without permission | Refused |
| Reading the enrolment key back, or finding it in the audit log or a stored preview | Not there |
| A teacher switching off the enrolment method they are enrolled through | Refused |
| Awarding a badge without holding the role the badge names, or to someone outside the course | Refused |
| A student changing or deleting a course calendar event; anyone touching another person's personal event | Refused; the personal event is reported as not existing |

### Package links (new in 0.8.0)

| What was attempted | Result |
|---|---|
| Link while the setting is off | Refused |
| `http`, `ftp`, `file` links, links with credentials, malformed links | Refused as invalid |
| Links to this server, `127.0.0.1`, `10.x`, `192.168.x`, the cloud metadata address, and another port | Refused before any request is made (automated, and on real sites) |
| A link that returns a web page or another non-package, or more than the size limit | Refused; nothing created |
| A link that answers 404 or 403 | Refused; nothing created (real sites) |
| Real public links to Moodle's sample SCORM and H5P packages | Downloaded and created (real sites, both versions) |

Not tested: a link that redirects (redirects are switched off in the request, but no test server was available to
prove it), and a host name that resolves to a public address for the check and a private one for the fetch.

## Risks that remain

- **An assistant can be misled.** Text in courses, forums and files is written by people who may be hostile. The
  plugin keeps that text out of tool definitions and labels it as data, and sensitive operations need confirmation,
  but only "Approve sensitive operations in Moodle" puts a step in the way that an assistant cannot take by itself.
  That setting is off by default, because it makes every sensitive operation a two-device action.
- **Data leaves the site** whenever an assistant reads it, to the AI provider the user connected.
- **Bearer tokens** work for whoever holds them, until they expire (8 hours by default) or are revoked.
- **Web service functions of third-party plugins** do their own permission checks. A function written carelessly is
  as careless through this plugin as through Moodle's web services. Each one has to be approved by an administrator.
- **Rate limits** are counted in Moodle's cache without locking; on a cluster they are only shared if the cache is.
- **Not tested**: see "Not done" above.
