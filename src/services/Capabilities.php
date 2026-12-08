<?php

namespace foundbrand\mcptools\services;

use Mcp\Capability\Attribute\McpPrompt;
use Mcp\Capability\Attribute\McpResource;
use Mcp\Capability\Attribute\McpResourceTemplate;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Registry\ElementReference;
use foundbrand\mcptools\attributes\ToolMeta;
use foundbrand\mcptools\events\RegisterClassesEvent;
use foundbrand\mcptools\McpTools;

/**
 * The tool, prompt, and resource classes this plugin hands to Craft's MCP
 * server, and the plugin-level rules that hide some of them.
 */
final class Capabilities
{
    /** @var array<string, list<class-string>> */
    private static array $classes = [];

    /**
     * @return list<class-string>
     */
    public function toolClasses(): array
    {
        return array_values(array_filter(
            $this->classes('tools', McpTools::EVENT_REGISTER_TOOLS),
            static fn (string $class) => !method_exists($class, 'isAvailable') || (bool) $class::isAvailable(),
        ));
    }

    /**
     * @return list<class-string>
     */
    public function promptClasses(): array
    {
        return $this->classes('prompts', McpTools::EVENT_REGISTER_PROMPTS);
    }

    /**
     * @return list<class-string>
     */
    public function resourceClasses(): array
    {
        return $this->classes('resources', McpTools::EVENT_REGISTER_RESOURCES);
    }

    /**
     * Whether this plugin's settings let a capability through. Capabilities
     * that belong to Craft or other plugins are always allowed.
     */
    public function allows(ElementReference $reference): bool
    {
        $method = $this->method($reference->handler);
        if ($method === null || !$this->ours($method->getDeclaringClass()->getName())) {
            return true;
        }

        $settings = McpTools::settings();
        if (!$settings->enabled) {
            return false;
        }

        if (($tool = $this->attribute($method, McpTool::class)) !== null) {
            $meta = $this->attribute($method, ToolMeta::class);

            return $this->toolAllowed((string) ($tool->name ?? $method->getName()), $meta);
        }

        if (($prompt = $this->attribute($method, McpPrompt::class)) !== null) {
            return !\in_array(self::bare((string) $prompt->name), $settings->disabledPrompts, true);
        }

        $resource = $this->attribute($method, McpResource::class) ?? $this->attribute($method, McpResourceTemplate::class);
        if ($resource !== null) {
            return !\in_array(self::bare((string) $resource->name), $settings->disabledResources, true);
        }

        return true;
    }

    public function toolAllowed(string $name, ?ToolMeta $meta): bool
    {
        $settings = McpTools::settings();
        if (\in_array(self::bare($name), $settings->disabledTools, true)) {
            return false;
        }

        return !($meta?->dangerous ?? false) || $settings->enableDangerousTools;
    }

    /**
     * Every tool this plugin ships, for the control panel and found_list_mcp_tools.
     *
     * @return list<array<string, mixed>>
     */
    public function catalog(): array
    {
        $rows = [];
        foreach ($this->classes('tools', McpTools::EVENT_REGISTER_TOOLS) as $class) {
            $available = !method_exists($class, 'isAvailable') || (bool) $class::isAvailable();
            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || $method->isStatic()) {
                    continue;
                }
                $tool = $this->attribute($method, McpTool::class);
                $meta = $this->attribute($method, ToolMeta::class);
                if ($tool === null || $meta === null) {
                    continue;
                }
                $name = (string) ($tool->name ?? $method->getName());
                $rows[] = [
                    'name' => $name,
                    'handle' => self::bare($name),
                    'description' => (string) ($tool->description ?? ''),
                    'category' => $meta->category,
                    'access' => $this->access($method, $tool),
                    'dangerous' => $meta->dangerous,
                    'available' => $available,
                    'exposed' => $available && McpTools::settings()->enabled && $this->toolAllowed($name, $meta),
                ];
            }
        }

        usort($rows, static fn (array $a, array $b) => [$a['category'], $a['name']] <=> [$b['category'], $b['name']]);

        return $rows;
    }

    public function serverInstructions(): string
    {
        $p = McpTools::PREFIX;
        $lines = [
            "Found MCP Tools adds {$p}* tools to this server.",
            "Read {$p}describe_entry_schema before writing a section. {$p}create_entry and {$p}update_entry save drafts unless entry write mode is live.",
            'Relations in those tools use natural keys: {section, slug}, {volume, filename}, {group, slug}, or {username}.',
            "Matrix blocks use {$p}create_nested_entry and {$p}move_nested_entry.",
            'Do not publish, delete, or run dangerous tools unless the user asked for that.',
        ];

        $extra = trim(McpTools::settings()->additionalInstructions);
        if ($extra !== '') {
            $lines[] = $extra;
        }

        return implode("\n", $lines);
    }

    /** A capability name without this plugin's prefix, as settings store it. */
    public static function bare(string $name): string
    {
        return str_starts_with($name, McpTools::PREFIX) ? substr($name, \strlen(McpTools::PREFIX)) : $name;
    }

    private function access(\ReflectionMethod $method, McpTool $tool): string
    {
        if ($method->getAttributes(\craft\mcp\attributes\RequiresAdmin::class) !== []) {
            return 'admin';
        }

        return $tool->annotations?->readOnlyHint === true ? 'read' : 'write';
    }

    /**
     * @return list<class-string>
     */
    private function classes(string $directory, string $eventName): array
    {
        if (isset(self::$classes[$directory])) {
            return self::$classes[$directory];
        }

        $classes = [];
        foreach (glob(\dirname(__DIR__).'/'.$directory.'/*.php') ?: [] as $file) {
            $classes[] = 'foundbrand\mcptools\\'.$directory.'\\'.basename($file, '.php');
        }

        $plugin = McpTools::getInstance();
        if ($plugin !== null && $plugin->hasEventHandlers($eventName)) {
            $event = new RegisterClassesEvent(['classes' => $classes]);
            $plugin->trigger($eventName, $event);
            $classes = $event->classes;
        }

        return self::$classes[$directory] = array_values(array_filter($classes, 'class_exists'));
    }

    private function ours(string $class): bool
    {
        foreach (['tools' => McpTools::EVENT_REGISTER_TOOLS, 'prompts' => McpTools::EVENT_REGISTER_PROMPTS, 'resources' => McpTools::EVENT_REGISTER_RESOURCES] as $dir => $event) {
            if (\in_array($class, $this->classes($dir, $event), true)) {
                return true;
            }
        }

        return false;
    }

    private function method(mixed $handler): ?\ReflectionMethod
    {
        if (!\is_array($handler) || \count($handler) !== 2) {
            return null;
        }

        [$class, $name] = $handler;
        $class = \is_object($class) ? $class::class : $class;

        try {
            return new \ReflectionMethod((string) $class, (string) $name);
        } catch (\ReflectionException) {
            return null;
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $attribute
     *
     * @return null|T
     */
    private function attribute(\ReflectionMethod $method, string $attribute): ?object
    {
        $found = $method->getAttributes($attribute)[0] ?? null;

        return $found?->newInstance();
    }
}
