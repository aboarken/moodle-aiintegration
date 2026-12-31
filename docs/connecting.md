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

## Which clients work

| Client | Status |
|---|---|
| Official MCP TypeScript SDK client (`@modelcontextprotocol/sdk`, Streamable HTTP) | Tested: connect, list tools, call tools, on Moodle 4.5 and 5.3. |
| Any client that can send a custom `Authorization` header to a remote MCP server | Expected to work; not individually tested. |
| ChatGPT, Claude, Gemini and other named assistants | **Not tested yet.** No guide is published for a client until it has been tested. |
| Clients that can only sign in through OAuth | Not supported yet. OAuth is planned as Phase 2b. |
