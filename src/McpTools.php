<?php

namespace foundbrand\mcptools;

use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\mcp\AdminInstructions;
use craft\mcp\events\DiscoveringCapability;
use craft\services\Mcp as CraftMcp;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use Mcp\Capability\Attribute\McpPrompt;
use Mcp\Capability\Attribute\McpResource;
use Mcp\Capability\Attribute\McpResourceTemplate;
use foundbrand\mcptools\models\Settings;
use foundbrand\mcptools\services\Capabilities;
use yii\base\Event;

class McpTools extends BasePlugin
{
    /** Every tool and prompt name this plugin registers starts with this. */
    public const PREFIX = 'craft_';

    public const EVENT_REGISTER_TOOLS = 'registerTools';

    public const EVENT_REGISTER_PROMPTS = 'registerPrompts';

    public const EVENT_REGISTER_RESOURCES = 'registerResources';

    public const EVENT_REGISTER_FIELD_TRANSLATORS = 'registerFieldTranslators';

    public string $schemaVersion = '2.0.0';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = false;

    public function init(): void
    {
        parent::init();

        \Craft::setAlias('@found-mcp-tools', $this->getBasePath());
        $this->controllerNamespace = 'foundbrand\mcptools\controllers';

        $this->registerPermissions();
        $this->registerCpRoutes();
        $this->registerCapabilities();
    }

    public static function settings(): Settings
    {
        $plugin = self::getInstance();
        if (!$plugin instanceof self) {
            return new Settings();
        }

        $settings = $plugin->getSettings();

        return $settings instanceof Settings ? $settings : new Settings();
    }

    public function getCpNavItem(): ?array
    {
        $user = \Craft::$app->getUser()->getIdentity();
        if ($user === null || !$user->can('found-mcp-tools:access')) {
            return null;
        }

        $item = parent::getCpNavItem();
        $item['label'] = 'MCP Tools';
        $item['url'] = 'found-mcp-tools';
        $subnav = [
            'dashboard' => ['label' => 'Dashboard', 'url' => 'found-mcp-tools'],
            'drafts' => ['label' => 'Recent drafts', 'url' => 'found-mcp-tools/drafts'],
            'tools' => ['label' => 'Tools', 'url' => 'found-mcp-tools/tools'],
            'activity' => ['label' => 'Activity', 'url' => 'found-mcp-tools/activity'],
        ];
        if ($user->can('found-mcp-tools:manageSettings')) {
            $subnav['settings'] = ['label' => 'Settings', 'url' => 'found-mcp-tools/settings'];
        }
        $item['subnav'] = $subnav;

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    private function registerPermissions(): void
    {
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, static function (RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => 'Found MCP Tools',
                'permissions' => [
                    'found-mcp-tools:access' => ['label' => 'Open the MCP Tools dashboard'],
                    'found-mcp-tools:manageSettings' => ['label' => 'Change MCP Tools settings'],
                ],
            ];
        });
    }

    private function registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function (RegisterUrlRulesEvent $event) {
            $event->rules['found-mcp-tools'] = 'found-mcp-tools/cp/index';
            $event->rules['found-mcp-tools/drafts'] = 'found-mcp-tools/cp/drafts';
            $event->rules['found-mcp-tools/tools'] = 'found-mcp-tools/cp/tools';
            $event->rules['found-mcp-tools/activity'] = 'found-mcp-tools/cp/activity';
            $event->rules['found-mcp-tools/settings'] = 'found-mcp-tools/cp/settings';
        });
    }

    /**
     * Hands this plugin's tool, prompt, and resource classes to Craft's MCP
     * server, then hides the ones this plugin's settings turn off.
     */
    private function registerCapabilities(): void
    {
        Event::on(CraftMcp::class, CraftMcp::EVENT_REGISTER_CAPABILITY_TYPES, static function (RegisterComponentTypesEvent $event): void {
            if (!self::settings()->enabled) {
                return;
            }
            $capabilities = new Capabilities();
            foreach ([...$capabilities->toolClasses(), ...$capabilities->promptClasses(), ...$capabilities->resourceClasses()] as $class) {
                $event->types[] = $class;
            }
        });

        Event::on(CraftMcp::class, CraftMcp::EVENT_DISCOVERING_CAPABILITY, static function (DiscoveringCapability $event): void {
            if ($event->allowed && !(new Capabilities())->allows($event->reference)) {
                $event->allowed = false;
            }
        });

        Event::on(AdminInstructions::class, AdminInstructions::EVENT_COLLECT_SERVER_INSTRUCTIONS, static function (Event $event): void {
            if (!self::settings()->enabled) {
                return;
            }
            $event->instructions[] = (new Capabilities())->serverInstructions();
        });
    }
}
