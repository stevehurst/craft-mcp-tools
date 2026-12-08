<?php

namespace foundbrand\mcptools\attributes;

/**
 * Plugin metadata for an MCP tool: its category in the control panel, and
 * whether it is a dangerous write that enableDangerousTools must turn on.
 * Access levels come from Craft's own attributes (RequiresAdmin, etc.).
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class ToolMeta
{
    public function __construct(
        public string $category,
        public bool $dangerous = false,
    ) {}
}
