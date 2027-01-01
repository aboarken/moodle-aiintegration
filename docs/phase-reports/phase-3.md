# Phase 3 report: write tools and confirmation

## What was built

- **23 tools that change Moodle** (see the support matrix): courses, sections, seven activity types, moving and
  deleting activities, manual enrolments, groups and group membership, forum discussions and announcements; plus a
  user search for enrolment.
- **Preview and confirm.** Every write tool builds a plan that performs all checks and describes the change without
  making it. Sensitive tools return that preview with a confirmation id on the first call.
- **Strict mode.** Optionally, sensitive operations wait for the user's approval on their Moodle page.
- **Content safety.** Rich text is purified; uploaded files are validated and scanned.
- **Version differences handled.** Moving and deleting activities and moving sections use the 5.x actions where they
  exist and the older functions on 4.5.

## Verification

| Check | Result |
|---|---|
| PHPUnit on Moodle 5.3 and 4.5 locally | 103 tests pass on both |
| Every write tool has a test that an unauthorised user is refused and nothing changed | Yes |
| Official SDK client on real 4.5 and 5.3 sites: create section, page, assignment, file; update; group and members; announcement and delete with confirmation; tampered and replayed confirmations | Pass on both |
| Strict mode with approval in a real browser | Pass on both |
| Upgrade from the Phase 2b schema on both real sites | Succeeds |

Found on the real sites and handled:

- Updating an activity through Moodle's module update resets settings that are not sent. Each supported type now
  supplies them, and other types can only be renamed and shown or hidden, through dedicated actions.
- New toolsets are off after an upgrade on sites that saved the setting before. Kept as the safe behaviour and
  documented.

## Not verified

- Course creation, update and deletion, enrolment, unenrolment, section moves and group deletion were exercised by
  automated tests only, not on the real sites.
- The antivirus path (no scanner is configured in the test environment).
- Forum posts in forums with group mode (the group handling is implemented but has no test).
- Activity types other than page, URL, text and media area, file, folder, assignment and forum.
- No named AI assistant has been connected, so how well real models follow the confirmation instructions is unknown.

## Decisions taken that you may want to change

- **What counts as sensitive:** deleting anything, enrolling and unenrolling, and posting to forums. Creating and
  editing content, and changing group membership, run at once unless "Confirm every change" is on.
- **Strict mode is off by default.** Without it, a misbehaving assistant could confirm without asking the user.
- **Upload limit 512 KB** and a conservative list of file types, because files travel inside the request.
- **New courses are created hidden** unless asked otherwise.
- **A user cannot unenrol themselves** through the tool.
- **MCP elicitation is not used.** The confirmation flow works with every client; elicitation support varies.
