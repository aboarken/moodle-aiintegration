# Phase 7 report: release

Phase 7 was the security pass, the compatibility run, the documentation and the package. The result is release 0.7.0,
marked beta.

## What was done

- **Security pass** against the threat model: two sweeps over every built-in tool, five further adversarial tests,
  forged-request and permission probes against the pages on real sites. Two findings, both fixed (the audit log kept
  some free text; used confirmations kept their preview). See the [security test report](../security-test-report.md).
- **Browser tests** (Behat): seven scenarios for the user's token page and the administration pages.
- **A named assistant**: Claude Code 2.1.358 was connected to real Moodle 4.5 and 5.3 sites, answered questions from
  Moodle, created a label and deleted an activity after Moodle's confirmation step. It uses the newest protocol form
  (2026-07-28), which until then had only been tested with the plugin's own requests.
- **Documentation**: administrator guide, example workflows, security test report, a Claude Code connection guide;
  installation guide, threat model, support matrix and README brought up to date.
- **Package**: `bin/build-zip.sh` builds `dist/local_aiintegration-0.7.0.zip`; CI builds it too and keeps it as an
  artifact of every run.

## Verification

| Check | Result |
|---|---|
| PHPUnit, plugin suite, Moodle 5.3 (PHP 8.3, PostgreSQL 17) and 4.5 (PHP 8.3, PostgreSQL 16), local | 146 tests, 4936 assertions pass on each |
| PHPUnit, example adapter and Attendance adapter suites, both versions, local | 2 and 3 tests pass |
| Behat, both versions, local | 7 scenarios, 113 steps pass |
| Moodle code checker, both branch settings | No errors or warnings |
| CI for the release commit: Moodle 4.5 (two rows), 5.0, 5.1, 5.2, 5.3 (two rows); PostgreSQL and MariaDB; PHP 8.1 to 8.4 | All seven jobs pass: lint, code checker, PHPDoc, validation, savepoints, Mustache, PHPUnit, Behat, self-check, example adapter; Attendance adapter on the 4.5 and 5.3 rows; package build |
| Package validated with Moodle's own installer validation, 4.5 and 5.3 | Valid (warnings: beta maturity) |
| Package unzipped in place of the development copy on both real sites, upgraded, suites run from it | 146 tests pass on each; live clients worked against it |

## Acceptance criteria

| Criterion | Shown by |
|---|---|
| A user generates a token, connects a real MCP client, lists and calls tools | Behat `user_tokens.feature`; Claude Code and the SDK client on real sites |
| Validity settings enforced; expired, revoked, out-of-scope and wrong-IP credentials rejected | `token_manager_test::test_validity_policy`, `endpoint_test` |
| A read-only token cannot perform any write | `protocol_test::test_read_only_token_cannot_reach_write_tools` |
| For every write tool, a user without the capability is refused and nothing changes | `security_test::test_a_student_cannot_change_the_course_through_any_tool`, plus each tool's own test |
| A user cannot see or infer hidden courses, activities, users or grades | `security_test::test_no_tool_reaches_into_a_course_the_user_is_not_in`, `tools_test`, `read_tools_test` |
| Role, setting and approval changes take effect on the next request | `registry_test`, `endpoint_test::test_account_state_is_rechecked_on_every_request`, `provider_test` |
| Sensitive operations need a valid confirmation that cannot be reused or moved | `write_activity_test::test_delete_needs_confirmation`, `test_strict_mode_needs_approval_in_moodle` |
| A plugin's web service functions and a separately installed adapter can be approved and used, and neither is exposed before | `provider_test`, `local_aiexample` and `local_aiattendance` suites; Attendance on real sites by both routes |
| A failing or incompatible adapter is disabled without affecting other tools | `provider_test::test_failing_adapter_is_isolated`, `test_incompatible_adapter_is_switched_off_and_reported` |
| Every call and security event is in the audit log, without secrets or payload | `security_test::test_nothing_sensitive_is_recorded`, `report_test` |
| The privacy provider passes Moodle's privacy tests | `privacy/provider_test` |
| CI passes on every Moodle and PHP version in the support matrix | Release commit, all jobs green |
| Every tool listed as supported has a passing test | Support matrix; `registry_test::test_every_tool_is_well_defined` covers all 66 |

## Where the result falls short of the original request

The original request asked for "comprehensive coverage of Moodle Core". This release covers the everyday work of a
teacher and a course manager, and says no to the rest instead of approximating it.

- **Named assistants**: only Claude Code was connected. ChatGPT, Gemini and Claude's web and desktop apps connect by
  signing in (OAuth) to a server they can reach from the internet. OAuth is built and tested with the SDK client, but
  none of those products was tried, because the test sites were not reachable from outside.
- **Activity types**: Lesson, Feedback, Database, Wiki, Workshop, H5P, SCORM and IMS packages can be read, renamed,
  hidden, moved and deleted, but not created or filled. Their own web service functions can be approved through the
  Plugin and Tool Manager where they exist.
- **Questions**: four question types, added to a quiz. No question bank management, no editing or removing questions.
- **Editing**: settings of quiz, book, choice and glossary cannot be changed after creation.
- **Files**: no upload by link, so large files (and therefore SCORM and H5P packages) cannot be added; PDF and Office
  documents are listed but not read.
- **Backups**: backup and course copy, but no restore of a backup file.
- **Users**: no user account changes, no role or permission changes, no enrolment methods other than manual, no
  groupings.
- **Also missing**: calendar changes, badges, certificates, changes to competencies and learning plans, site-wide
  reports and analytics.
- **Third-party plugins**: Attendance is the only one tested. Custom Certificate, BigBlueButton, Zoom, Scheduler,
  Questionnaire and the others named in the request were not installed or tried.

## Not verified

- A production-like setup: Apache or nginx, a reverse proxy, HTTPS termination, a cluster, MySQL.
- Performance with large courses or many simultaneous assistants.
- Single sign-on with a real identity provider; antivirus scanning with a real scanner.
- The Behat scenarios do not use JavaScript, so the "copy" buttons are untested.
- An independent security review. The report in this repository was written by the author of the code.

## Suggested next steps

1. Put it on a staging copy of your real site behind your real web server, with a few volunteer teachers and
   read-only tokens first.
2. Connect the assistants your staff actually use, through OAuth, and record the result in the connecting guide.
3. Have someone other than the author review the security-relevant code before production use.
4. Decide which of the missing areas matter to you; each is a contained piece of work.
