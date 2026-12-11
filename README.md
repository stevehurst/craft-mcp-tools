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

Every capability this plugin adds is prefixed `craft_` (tools and prompts) or uses `found://` (resources).

## Access

Craft decides who can see what:

- Read-only tools (`readOnlyHint: true`) need the **Read only** access level.
- Write tools need **Read and write**.
- System, database, debug, backup, GraphQL, Commerce, and user-management tools carry Craft’s `#[RequiresAdmin]`, so they need an admin user and **Full access**.
- `craft_list_users` needs the `viewUsers` permission; `craft_list_freeform_submissions` needs access to Freeform.
- Entry and asset writes still check Craft’s per-section and per-volume permissions for the connected user.

On top of that, this plugin’s settings can hide tools:

- **Allow writes and other dangerous tools** (`enableDangerousTools`) — off by default and forced off in production. Write tools are hidden until it’s on.
- **Tools** page — hide individual tools (`disabledTools`, stored without the `craft_` prefix).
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
| `disabledTools` / `disabledPrompts` / `disabledResources` | `[]` | Names to hide, without `craft_` |
| `enableTinker` | `false` | Allow `craft_tinker` when `psy/psysh` is installed (forced off in production) |
| `maxResponseBytes` | `1048576` | Refuse results larger than this |
| `assetUploadMaxBytes` | `20971520` | Largest file `craft_upload_asset` accepts |
| `previewUrls` / `previewTokenDuration` | `true` / Craft default | Preview links on entry writes |
| `additionalInstructions` | `''` | Appended to the instructions Craft’s server sends on connect |

## Control panel

**MCP Tools** shows Craft’s MCP server status, a tool catalog with show/hide toggles, recent drafts with publish buttons, and an activity log of every `craft_*` tool call.

## Tools

Call `craft_list_mcp_tools` for the full catalog with access levels. Highlights:

- **Entries:** `craft_list_entries`, `craft_count_entries`, `craft_get_entry`, `craft_describe_entry_schema`, `craft_create_entry`, `craft_update_entry`, `craft_publish_entry`, `craft_revert_entry`, `craft_delete_entry`, `craft_duplicate_entry`, `craft_copy_entry_to_site`, `craft_create_nested_entry`, `craft_move_nested_entry`, `craft_list_drafts`, `craft_list_revisions`
- **Assets and taxonomy:** `craft_list_volumes`, `craft_list_assets`, `craft_upload_asset`, `craft_update_asset`, `craft_delete_asset`, `craft_list_categories`, `craft_create_category`, `craft_list_tags`, `craft_create_tag`, `craft_update_global_set`
- **Schema and sites:** `craft_list_sections`, `craft_list_fields`, `craft_list_plugins`, `craft_list_sites`, `craft_get_site`
- **System (admin):** `craft_get_system_info`, `craft_get_config`, `craft_read_logs`, `craft_get_last_error`, `craft_clear_caches`, `craft_get_queue_jobs`, `craft_get_deprecations`, database, backup, GraphQL, and debug tools
- **Optional:** Freeform, Calendar, and Commerce tools appear when those plugins are installed

Relations use natural keys: `{section, slug}`, `{volume, filename}`, `{group, slug}`, or `{username}`.

## Extending

Other modules can add classes through `McpTools::EVENT_REGISTER_TOOLS`, `EVENT_REGISTER_PROMPTS`, and `EVENT_REGISTER_RESOURCES`. Prefer registering directly on Craft’s `craft\services\Mcp::EVENT_REGISTER_CAPABILITY_TYPES` for new work.

## License

MIT. Original work © rewi.sh.
