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

## Which clients work

| Client | Status |
|---|---|
| Official MCP TypeScript SDK client (`@modelcontextprotocol/sdk`, Streamable HTTP) | Tested: connect, list tools, call tools, on Moodle 4.5 and 5.3. |
| Any client that can send a custom `Authorization` header to a remote MCP server | Expected to work; not individually tested. |
| ChatGPT, Claude, Gemini and other named assistants | **Not tested yet.** No guide is published for a client until it has been tested. |
| Official MCP TypeScript SDK client signing in through OAuth | Tested on Moodle 4.5 and 5.3: discovery, registration, sign-in and consent in a real browser, token exchange, automatic token renewal. |
| Other assistants that sign in through OAuth | Expected to work where they follow the MCP authorization specification; not individually tested. Assistants that require a client secret are not supported. |
