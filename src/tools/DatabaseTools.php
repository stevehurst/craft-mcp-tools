<?php

namespace foundbrand\mcptools\tools;

use craft\db\Table;
use craft\mcp\attributes\RequiresAdmin;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use foundbrand\mcptools\attributes\ToolMeta;
use foundbrand\mcptools\services\Activity;
use foundbrand\mcptools\support\SqlGuard;

final class DatabaseTools
{
    #[McpTool(name: 'found_get_database_info', description: 'Database driver and server version. Credentials are not included.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'database')]
    #[RequiresAdmin]
    public function getDatabaseInfo(): array
    {
        return Activity::run('found_get_database_info', static function () {
            $db = \Craft::$app->getDb();
            $version = null;

            try {
                $version = $db->getMasterPdo()?->getAttribute(\PDO::ATTR_SERVER_VERSION);
            } catch (\Throwable) {
                $version = null;
            }

            return [
                'driver' => $db->getDriverName(),
                'serverVersion' => $version,
            ];
        });
    }

    #[McpTool(name: 'found_get_database_schema', description: 'List tables, or columns for one table when table is passed.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'database')]
    #[RequiresAdmin]
    public function getDatabaseSchema(?string $table = null): array
    {
        return Activity::run('found_get_database_schema', static function () use ($table) {
            $schema = \Craft::$app->getDb()->getSchema();
            if ($table === null || $table === '') {
                $names = $schema->getTableNames();
                sort($names);

                return ['count' => \count($names), 'tables' => $names];
            }

            $tableSchema = $schema->getTableSchema($table);
            if ($tableSchema === null) {
                throw new ToolCallException("Unknown table {$table}.");
            }

            $columns = [];
            foreach ($tableSchema->columns as $column) {
                $columns[] = [
                    'name' => $column->name,
                    'type' => $column->type,
                    'allowNull' => $column->allowNull,
                    'primaryKey' => (bool) $column->isPrimaryKey,
                ];
            }

            return ['table' => $tableSchema->name, 'columns' => $columns];
        });
    }

    #[McpTool(name: 'found_get_table_counts', description: 'Row counts for the core Craft tables.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'database')]
    #[RequiresAdmin]
    public function getTableCounts(): array
    {
        return Activity::run('found_get_table_counts', function () {
            $db = \Craft::$app->getDb();
            $schema = $db->getSchema();
            $counts = [];
            foreach ([Table::ELEMENTS, Table::ENTRIES, Table::USERS, Table::ASSETS, Table::CATEGORIES, Table::TAGS] as $token) {
                $name = $schema->getRawTableName($token);
                if ($schema->getTableSchema($name) === null) {
                    continue;
                }
                $counts[$name] = (int) $db->createCommand("SELECT COUNT(*) FROM {{%{$this->bare($token)}}}")->queryScalar();
            }

            return ['counts' => $counts];
        });
    }

    #[McpTool(name: 'found_run_query', description: 'Run one read-only SELECT. Results are capped at 200 rows.', annotations: new ToolAnnotations(readOnlyHint: true))]
    #[ToolMeta(category: 'database', dangerous: true)]
    #[RequiresAdmin]
    public function runQuery(string $sql, int $limit = 50): array
    {
        return Activity::run('found_run_query', static function () use ($sql, $limit) {
            try {
                $safe = SqlGuard::select($sql, $limit);
            } catch (\Throwable $e) {
                throw new ToolCallException($e->getMessage());
            }

            $rows = \Craft::$app->getDb()->createCommand($safe)->queryAll();

            return ['count' => \count($rows), 'rows' => $rows];
        });
    }

    private function bare(string $token): string
    {
        return trim($token, '{}%');
    }
}
