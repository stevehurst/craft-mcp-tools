<?php

namespace foundbrand\mcptools\tools;

use Mcp\Capability\Attribute\McpTool;
use craft\mcp\attributes\RequiresAdmin;
use Mcp\Schema\ToolAnnotations;
use foundbrand\mcptools\attributes\ToolMeta;
use foundbrand\mcptools\services\Activity;

final class BackupTools
{
    #[McpTool(name: 'found_list_backups', description: 'List database backup files in storage/backups.', annotations: new ToolAnnotations(readOnlyHint: true))]
    #[ToolMeta(category: 'backup')]
    #[RequiresAdmin]
    public function listBackups(): array
    {
        return Activity::run('found_list_backups', static function () {
            $dir = \Craft::$app->getPath()->getDbBackupPath();
            $files = glob($dir.'/*') ?: [];
            $rows = [];
            foreach ($files as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $rows[] = [
                    'name' => basename($file),
                    'bytes' => filesize($file),
                    'modified' => date(\DATE_ATOM, (int) filemtime($file)),
                ];
            }

            return ['count' => \count($rows), 'backups' => $rows];
        });
    }

    #[McpTool(name: 'found_create_backup', description: 'Create a database backup in storage/backups.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'backup', dangerous: true)]
    #[RequiresAdmin]
    public function createBackup(): array
    {
        return Activity::run('found_create_backup', static function () {
            $path = \Craft::$app->getDb()->backup();

            return ['success' => true, 'file' => basename($path)];
        });
    }
}
