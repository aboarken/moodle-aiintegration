# Security and threat model

Status: outline, covering what exists at the end of Phase 4. It grows with each phase and becomes the security test
report in Phase 7. Every mitigation listed as implemented has an automated test, named in the last column.

## Principles

- A request runs as the Moodle user who owns the token, with that user's real permissions. There is no parameter or
  header that selects another user.
- Every request is authenticated and authorised from scratch. Nothing about a credential or a user is cached.
- The integration is off until an administrator enables it.

## Threats and mitigations

| Threat | Mitigation | Status | Test |
|---|---|---|---|
| Token stolen from the database or a backup | Only a SHA-256 hash is stored. Tokens are 256 bits of randomness, so the hash cannot be reversed by guessing. | Implemented | `token_manager_test::test_create_stores_only_a_hash` |
| Token leaked through logs | The plaintext is returned once to the page that shows it and is never written to the audit log, events or error messages. | Implemented | same, and `endpoint_test::test_unusable_credentials_are_rejected_identically` |
| Token stolen from a user's device | Short validity (8 hours by default), read-only scope by default, optional IP restriction, immediate revocation by the owner or an authorised administrator. | Implemented | `endpoint_test::test_revocation_takes_effect_on_next_request`, `test_ip_restrictions` |
| Token keeps working after the account changes | Suspension, deletion, disabled sign-in method, lost capability, forced password change, unaccepted site policy and maintenance mode are checked on every request. | Implemented | `endpoint_test::test_account_state_is_rechecked_on_every_request` |
| Token guessing | Failed authentications are throttled per IP address. All failures return the same response. | Implemented | `endpoint_test::test_repeated_authentication_failures_are_throttled` |
| Administrator token used as a master key | Site administrators cannot have tokens unless a separate setting is turned on. | Implemented | `token_manager_test::test_who_may_have_a_token` |
| Token created while impersonating a user | Token creation is refused during "log in as". | Implemented | `token_manager_test::test_no_token_while_logged_in_as` |
| Authorization code intercepted | PKCE (S256) is mandatory; codes are single-use, last five minutes, are stored hashed and are bound to the client and the exact return address. A failed exchange burns the code. | Implemented | `oauth_test::test_code_exchange_is_strict` |
| Authorization code or refresh token replayed | A code used twice withdraws the token issued for it. Refresh tokens rotate on every use; a replaced one coming back ends the connection. | Implemented | `oauth_test::test_replayed_code_withdraws_the_token`, `test_refresh_rotates_and_detects_reuse` |
| Malicious application tricking a user into approving | The consent page names the application as unverified, shows where the browser will be sent, preselects read-only, and requires the Moodle session key. Return addresses must be registered in advance and match exactly. | Implemented | `oauth_test::test_authorization_request_validation`, `test_redirect_uri_matching` |
| Open redirect through the authorization endpoint | Errors are only redirected to a registered return address; an unknown client or address gets an error page instead. | Implemented | `oauth_test::test_authorization_request_validation` |
| Server-side request forgery through client metadata documents | Documents are fetched only after the user has signed in, only over https, without following redirects, through Moodle's HTTP client, which refuses hosts and ports blocked by the site's security settings. | Implemented; the blocking itself is Moodle's and is not re-tested here | `oauth_test::test_client_metadata_documents` |
| Abuse of open client registration | Registration is rate limited per address, grants nothing by itself, and unused clients are deleted after a month. It can be switched off. | Implemented | `oauth_test::test_dynamic_registration`, `test_cleanup` |
| Connection outliving the user's access | Every renewal re-checks that the user may still use the integration; every request re-checks it too. | Implemented | `oauth_test::test_refresh_respects_lifetimes_and_account_state` |
| An assistant making a destructive or outward-facing change the user did not intend | Sensitive operations never run on the first call: it returns a preview and a confirmation id that is single-use, expires in five minutes, and is bound to the user, the token, the tool and the exact arguments. Permissions are checked at preview and again at execution. | Implemented | `write_activity_test::test_delete_needs_confirmation` |
| An assistant confirming by itself, for example after prompt injection | Optional strict mode: the operation waits until the user approves it on their Moodle page; the assistant cannot approve. Without strict mode this risk remains and is stated in the settings. | Implemented | `write_activity_test::test_strict_mode_needs_approval_in_moodle`, real-site browser run |
| Stored cross-site scripting through AI-written content | All rich text is purified on the way in, because Moodle shows some teacher-authored content unfiltered. | Implemented | `write_activity_test::test_create_page`, `write_users_test::test_post_forum_discussion_and_announcement` |
| Malicious or oversized file uploads | Extension allowlist, size limit, content sniffing for programs and scripts, plain file names only, antivirus scan through Moodle. Nothing is created when a file is rejected. | Implemented; the antivirus path is not tested because no scanner is configured | `write_activity_test::test_create_file_and_folder` |
| Giving a user a role the caller may not assign | Only roles Moodle lets the caller assign in that course are accepted. | Implemented | `write_users_test::test_enrol_and_unenrol` |
| An update silently resetting settings | Each supported activity type supplies the unchanged values Moodle's update expects. | Implemented | `write_course_test::test_updating_each_supported_type_keeps_untouched_settings` |
| Read-only token used to change data | Write tools are hidden from read-only tokens and refused again at execution. | Implemented | `protocol_test::test_read_only_token_cannot_reach_write_tools` |
| Access to courses or activities hidden from the user | Access is decided by Moodle's own login and visibility checks. Hidden or restricted items are omitted. | Implemented | `tools_test::test_get_course_contents_hides_what_the_user_cannot_see` |
| Reading other people's grades or completion | Own data needs the ordinary student permission; another user's needs the teacher permission in that course, and the target must be a participant the caller's groups allow. | Implemented | `read_tools_test::test_get_user_grades`, `test_completion` |
| Seeing members of other groups in separate-groups courses | Listings are limited to the caller's own groups unless they may access all groups; a user in no group sees nobody. | Implemented | `read_tools_test::test_separate_groups_limit_what_is_listed`, `test_list_item_grades` |
| Exposing email addresses and other identity fields | Moodle's own user-details function decides which fields the caller may see. | Implemented | `read_tools_test::test_list_course_participants` |
| Hidden grade items and hidden grades | Left out unless the caller may view hidden grades; the student report is produced by Moodle's own user report. | Implemented | `read_tools_test::test_list_grade_items`, `test_get_user_grades` |
| A tool the site or the token should not offer | Administrators switch toolsets off; users limit a token to toolsets; tools whose capability the user holds nowhere are not listed; an unlisted tool cannot be called. All of it is evaluated on every request. | Implemented | `registry_test` |
| Discovering that a hidden object exists | Missing and forbidden courses, activities, users, groups and grade items return the same error. | Implemented | `tools_test::test_get_course_contents_denies_without_revealing_existence`, `read_tools_test::test_get_activity` |
| Privilege escalation through tool parameters | Arguments are validated against a strict schema that rejects unknown properties. | Implemented | `components_test::test_schema_validator_rejects` |
| Cross-site requests and DNS rebinding from a browser | The `Origin` header must be the site itself or an administrator-approved origin. No cookies are used. | Implemented | `endpoint_test::test_origin_validation` |
| Denial of service | Per-token and per-user rate limits, request size limit checked before parsing, time limit per request. | Implemented | `endpoint_test::test_request_rate_limits`, `test_size_and_content_type` |
| Information leak through error messages | Internal exceptions are reported as a generic error with a code; details go to the server log only. | Implemented | `protocol_test::test_internal_failures_do_not_leak_details` |
| Prompt injection through Moodle content | Tool names, descriptions and schemas are static. User-written text is returned only in data fields, labelled as untrusted in the schema, and the server instructions tell the model to treat it as data. | Partly implemented. This reduces the risk; it cannot remove it, because the server does not control the model. Confirmation of sensitive operations, and strict mode in particular, is the main defence. | `protocol_test::test_tool_definitions` |
| Malicious AI client | A client can do whatever its token allows. Scope, expiry, rate limits and the audit log bound and record it. Sensitive operations can be made to require approval in the Moodle interface (strict mode). | Implemented | |
| A plugin exposing itself without consent | Installing a plugin offers nothing. An administrator approves each tool; tools that change data start unticked. | Implemented | `provider_test::test_nothing_is_offered_before_approval` |
| Malicious or changed tool description ("tool poisoning") | Administrators review every name, description and schema before approval. A tool whose definition changes afterwards is withheld until approved again. | Implemented | `provider_test::test_changed_definition_needs_new_approval` |
| Adapter calling internals or bypassing permissions | Adapters are ordinary Moodle plugins, installed by an administrator; there is no way to upload or paste code. The SDK makes the checked path the short path, but an installed adapter is trusted code, like any plugin. | Implemented; residual risk stated | |
| A broken or incompatible adapter taking the service down | Failures are contained per plugin and recorded; incompatible versions are switched off, retested, and reported to administrators. | Implemented | `provider_test::test_failing_adapter_is_isolated`, `test_incompatible_adapter_is_switched_off_and_reported` |
| A plugin's web service function doing more than its description says | The function runs as the user and does its own checks; the administrator can require confirmation for it and restrict it with an additional capability. The preview cannot say more than the call itself. | Implemented; residual risk stated | `provider_test::test_external_function_bridge` |
| Server-side request forgery | Not applicable yet: no tool fetches URLs. | Planned (Phase 3) | |

## Known limitations

- The rate limiter uses Moodle's cache without locking. Under heavy concurrency a few requests above the limit can pass.
- Rate limit counters live in the application cache. On a multi-server site they are only shared if that cache is.
- The "last client" label is self-reported by the client and is shown for convenience only.
- Tokens are bearer credentials: anyone holding one can use it until it expires or is revoked.
