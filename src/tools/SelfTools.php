<?php

namespace foundbrand\mcptools\tools;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Schema\ToolAnnotations;
use foundbrand\mcptools\attributes\ToolMeta;
use foundbrand\mcptools\McpTools;
use foundbrand\mcptools\services\Activity;
use foundbrand\mcptools\services\Capabilities;

final class SelfTools
{
    #[McpTool(name: 'found_get_mcp_info', description: 'Found MCP Tools version, write mode, whether dangerous tools are on, and how many of its tools are exposed.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'mcp')]
    public function getMcpInfo(): array
    {
        return Activity::run('found_get_mcp_info', static function () {
            $settings = McpTools::settings();
            $tools = (new Capabilities())->catalog();

            return [
                'name' => 'Found MCP Tools',
                'version' => McpTools::getInstance()?->getVersion() ?? '2.0.0',
                'enabled' => $settings->enabled,
                'environment' => \Craft::$app->env,
                'dangerousTools' => $settings->enableDangerousTools,
                'writeMode' => $settings->entryWriteMode,
                'exposedTools' => \count(array_filter($tools, static fn (array $tool) => $tool['exposed'])),
            ];
        });
    }

    #[McpTool(name: 'found_list_mcp_tools', description: 'List every tool Found MCP Tools ships, including ones its settings hide. access is read, write, or admin; Craft also hides tools your user or token cannot use.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'mcp')]
    public function listMcpTools(): array
    {
        return Activity::run('found_list_mcp_tools', static function () {
            $tools = (new Capabilities())->catalog();

            return ['count' => \count($tools), 'tools' => $tools];
        });
    }
}
