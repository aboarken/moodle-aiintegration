# Installation

1. Copy this directory to `local/aiintegration` in your Moodle code (`public/local/aiintegration` on Moodle 5.1 and
   later), or install the ZIP through *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications* to run the installation.
3. Go to *Site administration > Plugins > Local plugins > AI Integration (MCP)*.
4. Review the settings, then tick **Enable AI integration**. Nothing is reachable until you do.

## Who can use it

A user can generate a token and connect an assistant when all of these hold:

- The integration is enabled.
- The user holds the capability `local/aiintegration:use` in the system context or in at least one course. By default
  the *Manager* and *Teacher* (editing teacher) roles have it. Students and non-editing teachers do not.
- The account is confirmed, not suspended, and uses an enabled sign-in method.
- The user is not a site administrator, unless **Allow site administrators** is on. Site administrators bypass every
  Moodle permission check, so their tokens are the most dangerous ones; the setting is off by default.

How the user signs in does not matter: accounts using OAuth 2, OpenID Connect, SAML or another single sign-on method can
generate tokens like anyone else, because a token never involves a Moodle password.

To give another role access, allow `local/aiintegration:use` for it in *Define roles*.

## Settings worth reviewing

| Setting | Default | Note |
|---|---|---|
| Require HTTPS | On | Turn off only on a development site. |
| Allowed token validity / default | 1 to 72 hours / 8 hours | |
| Maximum active tokens per user | 5 | |
| Enabled toolsets | all | Switch off groups of tools you do not want AI assistants to use. |
| Allowed IP addresses | empty | Restricts where AI clients may connect from. |
| Allowed browser origins | empty | Only needed for browser-based MCP clients hosted on another origin. |
| Requests per minute, per token / per user | 60 / 120 | |
| Audit retention | 180 days | |

## Web server note

The endpoint reads the `Authorization` header. Apache with PHP-FPM or CGI may strip it; if every request is answered
with 401, add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` (or `CGIPassAuth On`) to the site configuration.

## Uninstalling

*Site administration > Plugins > Plugins overview > Uninstall*. This removes the plugin's two tables
(`local_aiintegration_token`, `local_aiintegration_audit`), its settings and its capabilities.
