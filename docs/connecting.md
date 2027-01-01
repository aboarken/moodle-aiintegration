# Connecting an AI client

1. In Moodle, open the user menu, choose *Preferences*, then *AI Integrations*.
2. Generate a token. Choose **Read-only** unless you need more. Copy the token: it is shown once.
3. In your MCP client, add a remote server using the Streamable HTTP transport:
   - URL: `https://YOUR-MOODLE/local/aiintegration/mcp.php`
   - Header: `Authorization: Bearer YOUR_TOKEN`

Many clients accept this configuration:

```json
{
  "mcpServers": {
    "moodle": {
      "type": "http",
      "url": "https://YOUR-MOODLE/local/aiintegration/mcp.php",
      "headers": { "Authorization": "Bearer YOUR_TOKEN" }
    }
  }
}
```

Tokens expire (8 hours by default). When yours does, generate a new one and update the client.

## Connecting by signing in (OAuth)

If your administrator has enabled it, you do not need a token. Add the same URL as a remote MCP server in your
assistant and choose to connect or sign in. Your browser opens Moodle, you sign in as usual, and a page asks whether to
allow the application, read-only or read and write. Connections appear on your *AI Integrations* page as "Connected
app", where you can revoke them.

## Claude Code

Tested with Claude Code 2.1.358 on Moodle 4.5 and 5.3.

```bash
claude mcp add --transport http moodle https://YOUR-MOODLE/local/aiintegration/mcp.php --header "Authorization: Bearer YOUR_TOKEN"
```

```bash
claude mcp list
```

The second command should show `moodle ... Connected`. Then ask in plain language, for example "Which courses do I
teach in Moodle?". Claude Code asks your permission before it uses a Moodle tool for the first time. When your token
expires, remove the server with `claude mcp remove moodle` and add it again with a new token.

## Which clients work

| Client | Status |
|---|---|
| Claude Code 2.1.358 with a personal token | **Tested on Moodle 4.5 and 5.3**: connected, answered questions from Moodle, created a label, and deleted an activity after Moodle's preview and confirmation step. Moodle's audit log recorded the client as `claude-code`. |
| Official MCP TypeScript SDK client (`@modelcontextprotocol/sdk`, Streamable HTTP) with a personal token | Tested on Moodle 4.5 and 5.3 with most built-in tools; the [support matrix](support-matrix.md) says which tools were only covered by automated tests. |
| Official MCP TypeScript SDK client signing in through OAuth | Tested on Moodle 4.5 and 5.3: discovery, registration, sign-in and consent in a real browser, token exchange, automatic token renewal. |
| Claude (claude.ai and desktop apps), ChatGPT, Gemini | **Not tested.** They connect to remote MCP servers by signing in (OAuth), which is implemented and tested with the SDK client, but none of these products was connected, because that needs the Moodle site to be reachable from the internet. No guide is published for a client until it has been tested. |
| Any other client that can send a custom `Authorization` header to a remote MCP server | Expected to work; not individually tested. |
| Other assistants that sign in through OAuth | Expected to work where they follow the MCP authorization specification. Assistants that require a client secret are not supported. |

## If it does not connect

- **401 for every request**: the token expired or was revoked, or the web server strips the `Authorization` header
  (see the installation guide).
- **403**: the site requires HTTPS, or your address or browser origin is not allowed by the administrator.
- **Fewer tools than expected**: tools follow your Moodle permissions, the toolsets your administrator enabled, and the
  access you chose for the token. A read-only token never lists tools that change anything.
- **"confirmation_required"**: not an error. Moodle returned a preview; the assistant should show it to you and call
  again with the confirmation id once you agree.
