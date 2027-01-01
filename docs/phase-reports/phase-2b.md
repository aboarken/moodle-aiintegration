# Phase 2b report: sign-in for AI assistants (OAuth)

## What was built

An OAuth 2.1 authorization server inside the plugin, following the MCP authorization specification (2026-07-28):

- Discovery: the MCP endpoint's `401` names the protected resource metadata, which names the authorization server.
- Client registration by client ID metadata document or by dynamic registration. Public clients only.
- Authorization endpoint: normal Moodle sign-in, then a consent page where the user chooses read-only or read and write.
- Token endpoint: authorization code with mandatory PKCE, rotating refresh tokens, revocation endpoint.
- Connections are rows in the same token table as personal tokens, so the same per-request checks, scopes, audit log and
  revocation apply, and they appear on the user's *AI Integrations* page.
- Off by default; administrators enable it and set the access token and connection lifetimes.

## Verification

| Check | Result |
|---|---|
| PHPUnit on Moodle 5.3 and 4.5 locally | 85 tests pass on both |
| Official MCP SDK client, full sign-in through a real browser, on real 4.5 and 5.3 sites | Pass: discovery, registration, login, consent, code exchange, tool calls, automatic renewal |
| Upgrade from the Phase 2 database schema on both real sites | Succeeds |
| GitHub Actions on Moodle 4.5 to 5.3 | See the latest run on the branch |

The end-to-end run showed that clients request exactly the scopes the server advertises in its `401`. The server now
advertises both scopes and the user chooses on the consent page, where read-only is preselected.

## Not verified

- No hosted assistant (Claude, ChatGPT, Gemini) has been connected. They may differ from the SDK, for example by
  requiring a client secret or discovery documents at the site root.
- Client ID metadata documents were tested with simulated HTTP responses only.
- The web server rules for root-level discovery documents were not tested on Apache or nginx.
- Behaviour behind a reverse proxy or load balancer was not tested.

## Decisions taken that you may want to change

- **A connection lasts 30 days** with 60-minute access tokens, instead of the 8-hour policy for personal tokens,
  because the purpose of signing in is not having to reconnect daily. Both values are settings.
- **Dynamic registration is on** when OAuth is enabled, because most assistants need it.
- **Native application return addresses** (custom URI schemes and loopback addresses) are accepted.
- **Connections are not counted** against the maximum number of personal tokens.
