<?php

namespace foundbrand\mcptools\controllers;

use craft\elements\Entry;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use foundbrand\mcptools\McpTools;
use foundbrand\mcptools\records\ActivityRecord;
use foundbrand\mcptools\services\Capabilities;
use foundbrand\mcptools\support\PreviewLinks;
use yii\base\NotSupportedException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class CpController extends Controller
{
    private const READ_ONLY_MESSAGE = 'Settings are stored in project config, which can’t be changed in this environment. Change them locally and deploy, or override them in config/found-mcp-tools.php.';

    public function actionIndex(): Response
    {
        $this->requirePermission('found-mcp-tools:access');
        $settings = McpTools::settings();
        $catalog = new Capabilities();
        $tools = $catalog->catalog();
        $craftMcp = \Craft::$app->get('mcp')->getSettings();
        $hasActivity = false;

        try {
            $hasActivity = $this->callsToday() > 0 || ActivityRecord::find()->exists();
        } catch (\Throwable) {
        }
        $checklist = [
            'server' => $settings->enabled,
            'writes' => $settings->enableDangerousTools,
            'connect' => $craftMcp->enabled,
            'activity' => $hasActivity,
            'ready' => false,
        ];
        $checklist['ready'] = $checklist['server'] && $checklist['connect'] && $checklist['activity'];

        return $this->renderTemplate('found-mcp-tools/dashboard/index', [
            'settings' => $settings,
            'toolCount' => \count(array_filter($tools, static fn (array $tool) => $tool['exposed'])),
            'toolTotal' => \count($tools),
            'callsToday' => $this->callsToday(),
            'draftCount' => (int) Entry::find()->drafts()->status(null)->count(),
            'activity' => $this->activity(8),
            'craftMcpEnabled' => $craftMcp->enabled,
            'craftMcpUrl' => $craftMcp->enabled ? $craftMcp->url($craftMcp->route) : null,
            'craftMcpSettingsUrl' => UrlHelper::cpUrl('settings/mcp'),
            'canManage' => $this->canManage(),
            'checklist' => $checklist,
        ]);
    }

    public function actionToggleSetting(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('found-mcp-tools:manageSettings');
        $this->requireAdminChanges();
        $key = (string) $this->request->getRequiredBodyParam('key');
        $allowed = ['enabled', 'enableDangerousTools'];
        if (!\in_array($key, $allowed, true)) {
            $this->setFailFlash('That setting cannot be toggled here.');

            return $this->redirect('found-mcp-tools');
        }

        $raw = $this->request->getBodyParam('value');
        $value = $raw === true || $raw === 1 || $raw === '1';
        $overrides = [$key => $value];
        if ($this->persist($overrides)) {
            $this->setSuccessFlash('Setting updated.');
        }

        $return = (string) $this->request->getBodyParam('redirect', 'found-mcp-tools');
        if (!\in_array($return, ['found-mcp-tools', 'found-mcp-tools/tools', 'found-mcp-tools/settings'], true)) {
            $return = 'found-mcp-tools';
        }

        return $this->redirect($return);
    }

    public function actionDrafts(): Response
    {
        $this->requirePermission('found-mcp-tools:access');
        $drafts = Entry::find()->drafts()->status(null)->orderBy(['dateUpdated' => \SORT_DESC])->limit(40)->all();
        $previewUrls = [];
        foreach ($drafts as $draft) {
            $url = PreviewLinks::forEntry($draft);
            if ($url !== null) {
                $previewUrls[$draft->id] = $url;
            }
        }

        return $this->renderTemplate('found-mcp-tools/drafts/index', [
            'drafts' => $drafts,
            'previewUrls' => $previewUrls,
        ]);
    }

    public function actionPublishDraft(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('found-mcp-tools:access');
        $id = (int) $this->request->getRequiredBodyParam('entryId');
        $entry = Entry::find()->id($id)->drafts()->status(null)->one();
        if (!$entry instanceof Entry) {
            $this->setFailFlash('That draft is gone.');

            return $this->redirect('found-mcp-tools/drafts');
        }

        $user = \Craft::$app->getUser()->getIdentity();
        $section = $entry->getSection();
        if ($user && $section && !$user->can('saveEntries:'.$section->uid)) {
            $this->setFailFlash('You cannot publish that draft.');

            return $this->redirect('found-mcp-tools/drafts');
        }

        \Craft::$app->getDrafts()->applyDraft($entry);
        $this->setSuccessFlash('Draft published.');

        return $this->redirect('found-mcp-tools/drafts');
    }

    public function actionTools(): Response
    {
        $this->requirePermission('found-mcp-tools:access');

        return $this->renderTemplate('found-mcp-tools/tools/index', [
            'tools' => (new Capabilities())->catalog(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function actionToggleTool(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('found-mcp-tools:manageSettings');
        $this->requireAdminChanges();
        $name = (string) $this->request->getRequiredBodyParam('tool');
        $settings = McpTools::settings();
        $disabled = $settings->disabledTools;
        if (\in_array($name, $disabled, true)) {
            $disabled = array_values(array_diff($disabled, [$name]));
        } else {
            $disabled[] = $name;
        }
        if ($this->persist(['disabledTools' => $disabled])) {
            $this->setSuccessFlash('Tool list updated.');
        }

        return $this->redirect('found-mcp-tools/tools');
    }

    public function actionActivity(): Response
    {
        $this->requirePermission('found-mcp-tools:access');

        return $this->renderTemplate('found-mcp-tools/activity/index', [
            'rows' => $this->activity(80),
        ]);
    }

    public function actionSettings(): Response
    {
        $this->requirePermission('found-mcp-tools:manageSettings');

        return $this->renderTemplate('found-mcp-tools/settings/index', [
            'settings' => McpTools::settings(),
            'readOnly' => !$this->allowAdminChanges(),
        ]);
    }

    public function actionSaveSettings(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('found-mcp-tools:manageSettings');
        $this->requireAdminChanges();
        $posted = (array) $this->request->getBodyParam('settings', []);
        $bools = ['enabled', 'enableDangerousTools', 'enableTinker', 'previewUrls'];
        foreach ($bools as $key) {
            $posted[$key] = !empty($posted[$key]);
        }
        $duration = $posted['previewTokenDuration'] ?? null;
        $posted['previewTokenDuration'] = is_numeric($duration) && (int) $duration > 0 ? (int) $duration : null;
        if (isset($posted['assetUploadMaxBytes']) && is_numeric($posted['assetUploadMaxBytes'])) {
            $posted['assetUploadMaxBytes'] = (int) $posted['assetUploadMaxBytes'];
        }
        if ($this->persist($posted)) {
            $this->setSuccessFlash('Settings saved.');
        }

        return $this->redirect('found-mcp-tools/settings');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function persist(array $overrides): bool
    {
        $plugin = McpTools::getInstance();
        if (!$plugin instanceof McpTools) {
            return false;
        }
        $settings = McpTools::settings();
        $data = $settings->toArray();
        foreach ($overrides as $key => $value) {
            $data[$key] = $value;
        }
        $settings->setAttributes($data, false);
        if (!$settings->validate()) {
            $this->setFailFlash(implode(' ', $settings->getFirstErrors()));

            return false;
        }
        try {
            \Craft::$app->getPlugins()->savePluginSettings($plugin, $settings->toArray());
        } catch (NotSupportedException) {
            // Project config is read-only (allowAdminChanges is off).
            $this->setFailFlash(self::READ_ONLY_MESSAGE);

            return false;
        }

        return true;
    }

    /**
     * Plugin settings live in project config, which is read-only when
     * allowAdminChanges is off (typically production).
     */
    private function allowAdminChanges(): bool
    {
        return (bool) \Craft::$app->getConfig()->getGeneral()->allowAdminChanges;
    }

    private function canManage(): bool
    {
        return $this->allowAdminChanges()
            && (\Craft::$app->getUser()->getIdentity()?->can('found-mcp-tools:manageSettings') ?? false);
    }

    private function requireAdminChanges(): void
    {
        if (!$this->allowAdminChanges()) {
            throw new ForbiddenHttpException(self::READ_ONLY_MESSAGE);
        }
    }

    private function callsToday(): int
    {
        try {
            return (int) ActivityRecord::find()->where(['>=', 'dateCreated', date('Y-m-d 00:00:00')])->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return list<ActivityRecord>
     */
    private function activity(int $limit): array
    {
        try {
            return ActivityRecord::find()->orderBy(['id' => \SORT_DESC])->limit($limit)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function lines(mixed $value): array
    {
        if (\is_array($value)) {
            return array_values(array_filter(array_map('strval', $value)));
        }

        $lines = preg_split('/\R/', (string) $value) ?: [];

        return array_values(array_filter(array_map('trim', $lines)));
    }
}
