# Found MCP Tools for Craft CMS

Adds content, schema, site, and system tools to **Craft’s built-in MCP server** (Craft 5.12.1+). Agents get natural-key relations, draft-first entry writes, schema descriptions, and debugging tools, while Craft handles connecting, OAuth sign-in, user permissions, and access levels.

Forked from [rewi.sh/craft-mcp](https://github.com/rewishapp/craft-mcp) (MIT, abandoned), which ran its own MCP server. This fork drops that server and plugs into Craft’s instead, so it never pins `mcp/sdk` and never blocks Craft updates.

Package: `foundbrand/craft-mcp-tools`  
Handle: `found-mcp-tools`  
Craft: 5.12.1+  
PHP: 8.2+

## Install

Add the repository and require the plugin:

```bash
composer config repositories.craft-mcp-tools vcs https://github.com/stevehurst/craft-mcp-tools
composer require foundbrand/craft-mcp-tools
php craft plugin/install found-mcp-tools
```

The plugin does not require `mcp/sdk` itself. Craft does, so the SDK version always matches Craft.

## Connect a client

Use Craft’s own MCP server:

- **HTTP (OAuth):** turn it on under **Settings → MCP**, then add the endpoint shown there (by default `/<cpTrigger>/mcp`) as a connector in Claude, Cursor, etc. Run `php craft oauth/generate-keys` first if Craft asks for signing keys.
- **Stdio:** `php craft mcp/serve --user=<username or email>`. Restart it after changing that user’s permissions.

Every capability this plugin adds is prefixed `found_` (tools and prompts) or uses `found://` (resources).

## Access

Craft decides who can see what:

- Read-only tools (`readOnlyHint: true`) need the **Read only** access level.
- Write tools need **Read and write**.
- System, database, debug, backup, GraphQL, Commerce, and user-management tools carry Craft’s `#[RequiresAdmin]`, so they need an admin user and **Full access**.
- `found_list_users` needs the `viewUsers` permission; `found_list_freeform_submissions` needs access to Freeform.
- Entry and asset writes still check Craft’s per-section and per-volume permissions for the connected user.

On top of that, this plugin’s settings can hide tools:

- **Allow writes and other dangerous tools** (`enableDangerousTools`) — off by default and forced off in production. Write tools are hidden until it’s on.
- **Tools** page — hide individual tools (`disabledTools`, stored without the `found_` prefix).
- **Found tools enabled** (`enabled`) — hide everything this plugin adds.

## Settings

Set them in the control panel (**MCP Tools → Settings**) or override in `config/found-mcp-tools.php`:

```php
<?php

use craft\helpers\App;

return [
    'enableDangerousTools' => App::env('CRAFT_ENVIRONMENT') === 'dev',
    'entryWriteMode' => 'draft', // or 'live'
];
```

| Setting | Default | |
| --- | --- | --- |
| `enabled` | `true` | Offer this plugin’s capabilities on Craft’s server |
| `enableDangerousTools` | `false` | Show write tools (forced off in production) |
| `entryWriteMode` | `draft` | `draft` saves reviewable drafts; `live` saves directly |
| `disabledTools` / `disabledPrompts` / `disabledResources` | `[]` | Names to hide, without `found_` |
| `enableTinker` | `false` | Allow `found_tinker` when `psy/psysh` is installed (forced off in production) |
| `maxResponseBytes` | `1048576` | Refuse results larger than this |
| `assetUploadMaxBytes` | `20971520` | Largest file `found_upload_asset` accepts |
| `previewUrls` / `previewTokenDuration` | `true` / Craft default | Preview links on entry writes |
| `additionalInstructions` | `''` | Appended to the instructions Craft’s server sends on connect |

## Control panel

**MCP Tools** shows Craft’s MCP server status, a tool catalog with show/hide toggles, recent drafts with publish buttons, and an activity log of every `found_*` tool call.

## Tools

Call `found_list_mcp_tools` for the full catalog with access levels. Highlights:

- **Entries:** `found_list_entries`, `found_count_entries`, `found_get_entry`, `found_describe_entry_schema`, `found_create_entry`, `found_update_entry`, `found_publish_entry`, `found_delete_entry`, `found_duplicate_entry`, `found_copy_entry_to_site`, `found_create_nested_entry`, `found_move_nested_entry`, `found_list_drafts`, `found_list_revisions`
- **Assets and taxonomy:** `found_list_volumes`, `found_list_assets`, `found_upload_asset`, `found_update_asset`, `found_delete_asset`, `found_list_categories`, `found_create_category`, `found_list_tags`, `found_create_tag`, `found_update_global_set`
- **Schema and sites:** `found_list_sections`, `found_list_fields`, `found_list_plugins`, `found_list_sites`, `found_get_site`
- **System (admin):** `found_get_system_info`, `found_get_config`, `found_read_logs`, `found_get_last_error`, `found_clear_caches`, `found_get_queue_jobs`, `found_get_deprecations`, database, backup, GraphQL, and debug tools
- **Optional:** Freeform, Calendar, and Commerce tools appear when those plugins are installed

Relations use natural keys: `{section, slug}`, `{volume, filename}`, `{group, slug}`, or `{username}`.

## Extending

Other modules can add classes through `McpTools::EVENT_REGISTER_TOOLS`, `EVENT_REGISTER_PROMPTS`, and `EVENT_REGISTER_RESOURCES`. Prefer registering directly on Craft’s `craft\services\Mcp::EVENT_REGISTER_CAPABILITY_TYPES` for new work.

## License

MIT. Original work © rewi.sh.
