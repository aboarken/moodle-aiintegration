# Phase 2 report

## What was built

- **Permission engine.** One place for access decisions: course access, activity access, capability checks, which
  groups a user may see, and whether another user is a visible participant. Missing and forbidden targets are reported
  identically.
- **Toolsets.** Tools are grouped into courses, users, grades, calendar and completion, plus an always-on core set.
  Administrators switch toolsets on and off; a user can limit a token to some of them when generating it.
- **Capability-based tool list.** A tool is only offered to users who hold its capability somewhere. This only filters
  the list; every call is still checked against the specific course.
- **Twelve new read tools**, 15 in total (see the support matrix).
- **Single sign-on accounts** confirmed to work, with a test.
- **Self-check script** (`cli/selfcheck.php`), run in CI, that builds every tool definition outside PHPUnit.

## Verification

| Check | Result |
|---|---|
| PHPUnit on Moodle 5.3 and 4.5 locally | 70 tests, all pass on both |
| Moodle coding style for the 4.5 and 5.3 rule sets | No errors or warnings |
| Plugin upgrade from the Phase 1 version on both real sites | Succeeds |
| Official MCP SDK client against real 4.5 and 5.3 sites: all 15 tools listed and every tool called | Pass on both |
| Browser: token form offers the five toolsets | Pass on both |
| GitHub Actions on Moodle 4.5 to 5.3 | See the latest run on the branch |

One defect was found only on the real site and fixed: two tools used completion constants from a Moodle library that
PHPUnit preloads but the web endpoint does not, which broke `tools/list` entirely. The new self-check script reproduces
the web endpoint's starting state and is now a CI step.

## Not verified

- No named AI assistant has been connected; only the official SDK client.
- Single sign-on was tested with accounts of the OAuth 2 and Shibboleth types, not against a real identity provider,
  and not with the third-party SAML2 plugin.
- `moodle_get_activity` was tested with assignment, quiz and page activities only.
- Performance on large courses was not measured. `moodle_list_course_participants` runs Moodle's per-user detail
  lookup for each listed user, and `moodle_list_course_completion` checks course completion per user.
- Moodle 5.0 to 5.2 are covered by CI only.

## Decisions taken that you may want to change

- **A student can list course participants**, because Moodle's default student role may view the participants page.
  Email addresses follow Moodle's rules (the user's own profile setting, or the identity-field permission).
- **Groupings are only returned to users who can manage groups.**
- **Graded users** in `moodle_list_item_grades` are those holding one of the site's gradebook roles, as in the grader
  report, so teachers are not listed as ungraded.
- **In separate-groups courses, a user in several groups must choose one** for the completion overview, because
  Moodle's completion API takes a single group.
- **The settings of a course** (ID number, group mode and so on) are only returned to users who can edit the course.

## Next

Phase 2b (OAuth, so that hosted assistants can connect) or Phase 3 (write tools with confirmation) — see the brief.
