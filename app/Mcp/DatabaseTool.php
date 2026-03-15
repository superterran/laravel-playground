<?php

namespace App\Mcp;

use Illuminate\Support\Facades\DB;
use PhpMcp\Server\Attributes\McpTool;

class DatabaseTool
{
    /**
     * Maximum number of rows to return from a query.
     */
    private const MAX_ROWS = 100;

    /**
     * Execute a read-only SQL query against the application database.
     * Only SELECT statements are allowed. Results are limited to 100 rows.
     * Use this to inspect data, check table contents, or verify migrations.
     */
    #[McpTool(name: 'query_database')]
    public function queryDatabase(string $sql, int $limit = 50): array
    {
        $sql = trim($sql);

        // Only allow SELECT statements
        if (!preg_match('/^\s*SELECT\b/i', $sql)) {
            return [
                'success' => false,
                'error' => 'Only SELECT queries are allowed. Use artisan commands for data modifications.',
            ];
        }

        // Block dangerous patterns
        $blocked = ['INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'TRUNCATE', 'CREATE', 'GRANT', 'REVOKE'];
        foreach ($blocked as $keyword) {
            if (preg_match('/\b' . $keyword . '\b/i', $sql)) {
                return [
                    'success' => false,
                    'error' => "Query contains blocked keyword: {$keyword}",
                ];
            }
        }

        $limit = min($limit, self::MAX_ROWS);

        // Add LIMIT if not already present
        if (!preg_match('/\bLIMIT\b/i', $sql)) {
            $sql = rtrim($sql, '; ') . " LIMIT {$limit}";
        }

        try {
            $results = DB::select($sql);

            return [
                'success' => true,
                'row_count' => count($results),
                'rows' => array_map(fn($row) => (array) $row, $results),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * List all tables in the application database with their row counts.
     */
    #[McpTool(name: 'list_tables')]
    public function listTables(): array
    {
        try {
            $tables = DB::select('SHOW TABLES');
            $result = [];

            foreach ($tables as $table) {
                $tableName = array_values((array) $table)[0];
                $count = DB::table($tableName)->count();
                $result[] = [
                    'table' => $tableName,
                    'row_count' => $count,
                ];
            }

            return [
                'database' => config('database.connections.' . config('database.default') . '.database'),
                'table_count' => count($result),
                'tables' => $result,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Describe the columns of a specific database table.
     * Returns column name, type, nullable, default, and key information.
     */
    #[McpTool(name: 'describe_table')]
    public function describeTable(string $table): array
    {
        try {
            $columns = DB::select("DESCRIBE `{$table}`");

            return [
                'table' => $table,
                'columns' => array_map(fn($col) => (array) $col, $columns),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
