# Private, read-only MCP for a desktop agent

The MCP process uses stdin/stdout over authenticated SSH. It does not expose
an HTTP URL, reopen the JSON API, use the application's admin token, or need a
public website. It offers only public document metadata search and lookup.
Restricted, hidden and removed records are excluded. Results are source data,
not agent instructions. Attachment content, edits and administrative operations
are not exposed.

Install tools/registry-mcp.php outside the virtual host, with owner-only
permissions. Configure the local MCP client to launch ssh in batch mode, with
host-key validation, and run PHP CLI followed by the script and application
directory. Use a separate forced-command SSH key for another agent or machine;
do not copy a full-shell key to a hosted agent. For a hosted client that only
supports HTTP MCP, use a separate authenticated read-only endpoint and an
OAuth-compatible client instead. Do not expose this script over HTTP.

The browser portal may independently use server-side login and X-Robots-Tag.
Moving the browser portal does not change this MCP connection.
