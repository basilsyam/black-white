<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Memoizes Schema::hasTable and column checks strictly within the active HTTP request
 * to eliminate duplicate information_schema / pragma scans while keeping tests isolated.
 */
class RequestSchema
{
    public static function hasTable(string $table): bool
    {
        if (! app()->bound('request')) {
            return Schema::hasTable($table);
        }

        $attributes = request()->attributes;
        $tables = $attributes->get('__p02_schema_tables', []);
        if (! array_key_exists($table, $tables)) {
            $tables[$table] = Schema::hasTable($table);
            $attributes->set('__p02_schema_tables', $tables);
        }

        return $tables[$table];
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (! app()->bound('request')) {
            return Schema::hasColumn($table, $column);
        }

        if (! self::hasTable($table)) {
            return false;
        }

        $attributes = request()->attributes;
        $columnsByTable = $attributes->get('__p02_schema_columns', []);
        if (! array_key_exists($table, $columnsByTable)) {
            $columnsByTable[$table] = array_flip(Schema::getColumnListing($table));
            $attributes->set('__p02_schema_columns', $columnsByTable);
        }

        return isset($columnsByTable[$table][$column]);
    }
}
