# Release Notes for Found MCP Tools

## 2.2.0 - 2026-12-11

### Added
- `craft_revert_entry` restores an entry's content from one of its revisions, like the control panel's revert. It changes the live entry right away, and Craft saves the result as a new revision.
- `craft_list_revisions` now returns each revision's `revisionNum`, which `craft_revert_entry` takes.

## 2.1.1 - 2026-12-11

### Fixed
- `craft_update_entry` no longer blanks an entry's title and slug when they aren't passed. The draft it opened got an empty title and a temporary `__temp_…` slug, which publishing would have applied to the live entry.

## 2.1.0 - 2026-12-09

### Changed
- Tool and prompt names now use the `craft_` prefix instead of `found_` (e.g. `craft_list_entries`), so agents read them as Craft tools. Resource URIs stay on `found://`, because Craft’s own resources use `craft://`. Saved `disabledTools` settings are stored without a prefix, so they carry over.

## 2.0.1 - 2026-12-09

### Fixed
- Saving settings no longer throws a server error when `allowAdminChanges` is off (e.g. production). The settings page is read-only there, the dashboard and Tools toggles are hidden, and direct save requests get a 403 explaining to change settings locally or in `config/found-mcp-tools.php`.

## 2.0.0 - 2026-12-08

Forked from rewi.sh/craft-mcp as Found MCP Tools (`foundbrand/craft-mcp-tools`, handle `found-mcp-tools`).

### Changed
- Tools, prompts, and resources now register on Craft’s built-in MCP server (Craft 5.12.1+) instead of a server of their own.
- Tool and prompt names are prefixed `found_`; resource URIs use `found://`.
- Access levels come from Craft: read-only tools need Read only, writes need Read and write, and full-scope tools use `#[RequiresAdmin]`.
- The plugin no longer requires `mcp/sdk` directly; Craft provides it.

### Removed
- The plugin’s own HTTP endpoint, OAuth server, tokens, sessions, IP allowlist, server card, client config installers, and `bin/mcp-server`. Use Craft’s Settings → MCP and `php craft mcp/serve` instead.
- `found_reload_mcp`.

## 1.2.3 - 2026-11-11

### Improved
- **Token prefix and format validation**: Added standardized token format validation (`isValidFormat`), clean prefix extraction helper (`extractPrefix`), and input normalization in `Tokens` service to prevent unnecessary database queries on malformed token strings.

## 1.2.2 - 2026-11-03

### Improved
- **IP allowlist normalization**: Added support for IPv4-mapped IPv6 addresses (e.g. `::ffff:127.0.0.1`) and `localhost` aliases in `IpAllowlist`, ensuring reliable matching behind dual-stack reverse proxies, Docker, and Nginx.

## 1.2.1 - 2026-10-15

### Fixed
- Changelog editor-guide link uses an absolute GitHub URL so it works on the Craft Plugin Store.

## 1.2.0 - 2026-10-15

### Added
- Dashboard ops hub: setup checklist, status cards (Server, Writes, HTTP, OAuth) with quick toggles, slim Connect card, and Activity “View all”.
- Access screen (was Tokens): Connected apps always visible, with an Enable OAuth CTA when the connector is off.
- Setup three-path UI: Local stdio, Remote token, Claude OAuth.
- Settings Essentials vs Advanced disclosure.
- Short [editor guide](https://github.com/rewishapp/craft-mcp/blob/v1.2.0/docs/editor-guide.md): connect, approve, drafts, disconnect.
- `delete_asset` moves an asset to the trash. `update_asset` can rename (`newFilename`) and move (`newFolder`) within a volume, and finds an asset by id or by `volume` + `folder` + `filename`.
- `upload_asset` takes a `folder` path (missing folders are created), `title`, and `alt`. Asset writes return a natural key `{volume, path, filename}`.
- `update_user` (name, groups) and `set_user_status` (`active`, `suspended`, `inactive`). `create_user` takes `firstName`, `lastName`, `groups`, and `sendActivationEmail` (off by default), and checks the Craft edition’s user cap first. User writes need a Full token.
- `assetUploadMaxBytes` setting (default 20 MB) caps URL and base64 uploads.

### Changed
- Nav label **Access** (URL still `craft-mcp/tokens`). **Recent drafts** (was Agent drafts). Access and Settings subnav only when the user has permission.
- Settings **Advanced settings** panel is clearer; TTL and upload fields use human-friendly copy, clickable presets (e.g. 20 MB, 30 days), and a live unit hint.
- Tools search sits on the right with Craft’s search icon. Dashboard metric cards use a link-color hover tint and a corner link icon (no underline).
- `create_user` takes `firstName` and `lastName` instead of `fullName`, and `username` is optional (defaults to the email).

### Security
- Asset upload / update / delete check Craft `Elements::canSave` / `canDelete` for the token’s user (volume permissions), same gate the control panel uses. Stdio with no acting user is unchanged.
- `upload_asset` URL fetches go through SSRF protection: https on port 443 only, no credentials or redirects, every resolved address must be public, the connection is pinned to the checked address, and the download is capped.
- User writes never touch admin accounts or the account the token acts as, and never set a password or change an existing email.

## 1.1.0 - 2026-10-15

### Added
- Entry writes return `previewUrl`: a Craft preview-token link on the section’s first preview target (or the entry URL). `null` when the section has no URL. Covers `create_entry`, `update_entry`, `copy_entry_to_site`, `duplicate_entry`, `create_nested_entry`, and `move_nested_entry`. Settings: `previewUrls` (default on) and optional `previewTokenDuration`. A failing preview-target listener drops the link, never the write. Preview tokens use `userId: null` (anonymous Share link).
- `php craft craft-mcp/install` wizard writes Claude Code (`.mcp.json`) and Cursor (`.cursor/mcp.json`) config. Codex (`.codex/config.toml`) is offered interactively but not preselected; only that server’s `[mcp_servers.<name>]` table (and its subtables) is replaced. Codex configs get an absolute `cwd` and binary paths. Prints a `codex mcp add` command for user-level config, and notes that project config needs a trusted project.
- `allowedIps` accepts CIDR ranges as well as exact addresses (IPv4 and IPv6). A bad entry or client address matches nothing. Useful for allowing Anthropic’s Claude connector egress (`160.79.104.0/21`) without emptying the allowlist.
- `list_console_commands` reports `skippedModules` when a module’s controller path cannot be resolved, and still lists every other command.
- OAuth connector for Claude (web, Desktop, mobile) and other OAuth clients. With `oauth` on (requires HTTP transport), a user pastes the MCP URL, logs in to the control panel, picks a scope, and approves. Discovery (RFC 9728 / RFC 8414), Dynamic Client Registration restricted to `oauthRedirectUris`, PKCE S256, rotating refresh tokens, and Connected Apps with Disconnect on the Tokens screen. Off by default; with it off, hand-minted bearer tokens behave exactly as before. Settings: `oauth`, `oauthRedirectUris`, `oauthAccessTokenTtl`, `oauthRefreshTokenTtl`. Set `httpPublicUrl` on headless installs so OAuth URLs point at Craft.

### Changed
- Docs and README point local setup at the install wizard and remote HTTP at Claude Code / Cursor / Codex (not Claude Desktop’s local-server config file).
- `allowedIps` matching uses Yii `IpHelper::inRange`.
- `list_console_commands` uses Craft’s HelpController listing (with per-module skip on bad controller paths) and detects HTTP via `getIsConsoleRequest()`.
- `list_entries` / `count_entries` treat omitted status or `status: "any"` as every status; pass `status: "live"` for live only.
- Token reveal and Setup show a Claude Code `.mcp.json` HTTP block (`type: http`).
- Token expiry is stored and compared in UTC.

### Security
- OAuth token exchange re-checks that the user may still hold the grant (active account, manage-tokens permission, allowed scope). Standing loss revokes the connection.
- Consent offers only scopes that are both requested and allowed; approve refuses anything else.
- Disconnect wins races with refresh: exchange re-checks the grant after issuing, and every MCP request rejects an OAuth access token whose grant was revoked.

## 1.0.0 - 2026-10-14

### Added
- MCP server for Craft CMS 5 and 6 with stdio and optional HTTP transport
- Control panel: dashboard, agent drafts, tools, tokens, activity, setup, and settings
- Content tools for entries, schema, assets, categories, tags, globals, and sites
- Draft-first writes with scopes (readonly, content, full) and optional section limits
- GraphQL, system, database, and debug tools
- Optional Commerce, Freeform, and Calendar tools when those plugins are installed
- Prompts and `craft://` resources for agents
- Bearer tokens for remote HTTP clients
- Activity log of tool calls
