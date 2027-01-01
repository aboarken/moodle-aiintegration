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
| Enabled toolsets | Eight of thirteen | See the [administrator guide](admin-guide.md#toolsets). Grading, extra activity types, backup and copy, competencies and logs are off until you tick them. |
| Allowed IP addresses | empty | Restricts where AI clients may connect from. |
| Allowed browser origins | empty | Only needed for browser-based MCP clients hosted on another origin. |
| Requests per minute, per token / per user | 60 / 120 | |
| Audit retention | 180 days | |

## Changes made by assistants

A token or connection must have read and write access before any change is possible, and every change is checked
against the user's Moodle permissions.

- **Sensitive operations** (deleting a course, section, activity or group; enrolling and unenrolling; grades; bulk
  changes; forum posts and personal messages) always return a preview first and only run when the assistant calls again with the confirmation it was given.
- **Confirm every change** extends that to ordinary changes such as creating a page.
- **Approve sensitive operations in Moodle** makes them wait until the user approves on their *AI Integrations* page.
  Use this if you do not want to rely on the assistant showing the preview to the user honestly.
- Uploads are limited by **Maximum uploaded file size** and **Allowed file types for uploads**. H5P and SCORM packages
  can also be fetched from a link if you allow it; see the [administrator guide](admin-guide.md#h5p-and-scorm-packages).

## Third-party plugins

*Site administration > Plugins > Local plugins > AI Plugin and Tool Manager* lists installed plugins and how each could
be connected: through its own web service functions, through an adapter, or not at all ("Requires an adapter").
Plugins that ship with Moodle are hidden unless you ask for them.

1. Choose **Review** for a plugin.
2. Read each tool's description and arguments. They are shown to the AI model, so treat them like code you are
   approving. Read tools are ticked by default; tools that change data are not.
3. Optionally tick **Always confirm** for tools that should be previewed and confirmed, and name an **Additional
   capability** users must hold.
4. **Approve the ticked tools**, then **Run self-test**.

Approval never gives a user more than their Moodle permissions allow. After a plugin is upgraded, tools whose
definition changed wait for a new review, incompatible adapters are switched off, and administrators are notified.
Adapters are installed like any other plugin; see the [adapter developer guide](adapter-guide.md).

## Cron

Course backups, course copies and large background jobs are carried out by Moodle's scheduled task runner (cron), like
Moodle's own asynchronous backups. Expired tokens, used confirmations and old audit records are also removed by a
scheduled task. Make sure cron runs on the site.

## Upgrading

Toolsets added by a new version stay switched off on sites that already saved their toolset setting, so an upgrade
never exposes new kinds of tools by itself. After upgrading, review **Enabled toolsets**.

## Sign-in for AI assistants (OAuth)

Hosted assistants usually cannot send a pasted token; they expect the user to sign in and approve. To allow that, tick
**Enable sign-in for AI assistants (OAuth)** in the plugin settings. Users then add the MCP endpoint URL in their
assistant, are sent to Moodle to sign in the usual way (including single sign-on), and approve the application on a
consent page. They can end a connection at any time on their *AI Integrations* page.

- Applications identify themselves by a client metadata document or by dynamic registration; both can be switched off.
  Registering grants nothing: a user must still sign in and approve.
- Access tokens last 60 minutes and are renewed by the application; a connection lasts 30 days. Both are settings.
- Only public clients with PKCE are supported. Client secrets are not issued.

Applications find the authorization server from the MCP endpoint's `401` response. Some older applications instead look
for discovery documents at the root of the site, which a plugin cannot serve by itself. If an application fails to
discover the server, add one rule to the web server:

```apache
# Apache
RewriteRule ^\.well-known/oauth-(authorization-server|protected-resource)(/.*)?$ /local/aiintegration/oauth.php/.well-known/oauth-$1 [L]
```

```nginx
# nginx
location ~ ^/\.well-known/oauth-(authorization-server|protected-resource) {
    rewrite ^ /local/aiintegration/oauth.php/.well-known/oauth-$1 last;
}
```

These rules have not been tested on a real Apache or nginx server.

## Web server note

The endpoint reads the `Authorization` header. Apache with PHP-FPM or CGI may strip it; if every request is answered
with 401, add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` (or `CGIPassAuth On`) to the site configuration.

## Uninstalling

*Site administration > Plugins > Plugins overview > Uninstall*. This removes the plugin's seven tables (tokens, audit
log, OAuth clients and codes, confirmations, plugin approvals and jobs), its settings and its capabilities. Content
that assistants created in courses is ordinary Moodle content and stays.
