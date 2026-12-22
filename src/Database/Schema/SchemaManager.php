<?php

namespace TCG\Voyager\Database\Schema;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads the database schema through Laravel's schema builder (Doctrine DBAL is no longer used).
 *
 * describeTable() returns the format of Voyager 1.7 expected by the BREAD views: columns keyed by
 * name, "null" set to "YES"/"NO" and "key" set to "PRI"/"UNI"/"IND".
 */
abstract class SchemaManager
{
    /**
     * @param array<int, mixed> $args
     */
    public static function __callStatic(string $method, array $args): mixed
    {
        return static::manager()->$method(...$args);
    }

    public static function manager(): Connection
    {
        return DB::connection();
    }

    public static function getDatabaseConnection(): Connection
    {
        return DB::connection();
    }

    /**
     * @param string|array<int, string> $table
     */
    public static function tableExists(string|array $table): bool
    {
        foreach ((array) $table as $tableName) {
            if (!Schema::hasTable($tableName)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    public static function describeTable(string $tableName): Collection
    {
        $indexes = collect(Schema::getIndexes($tableName))
            ->map(fn (array $index): array => [
                'name' => $index['name'],
                'columns' => $index['columns'],
                'type' => $index['primary'] ? 'PRIMARY' : ($index['unique'] ? 'UNIQUE' : 'INDEX'),
                'isPrimary' => $index['primary'],
                'isUnique' => $index['unique'],
            ])
            ->sortBy(fn (array $index): int => array_search($index['type'], ['PRIMARY', 'UNIQUE', 'INDEX'], true));

        return collect(Schema::getColumns($tableName))->mapWithKeys(function (array $column) use ($indexes): array {
            $columnIndexes = $indexes
                ->filter(fn (array $index): bool => array_map('strtolower', $index['columns']) === [strtolower($column['name'])])
                ->keyBy('name');

            return [$column['name'] => [
                'name' => $column['name'],
                'field' => $column['name'],
                'type' => $column['type_name'],
                'null' => $column['nullable'] ? 'YES' : 'NO',
                'key' => $columnIndexes->isEmpty() ? null : substr($columnIndexes->first()['type'], 0, 3),
                'default' => $column['default'],
                'extra' => $column['auto_increment'] ? 'auto_increment' : '',
                'comment' => $column['comment'],
                'indexes' => $columnIndexes->all(),
            ]];
        });
    }

    /**
     * @return array<int, string>
     */
    public static function listTableColumnNames(string $tableName): array
    {
        return Schema::getColumnListing($tableName);
    }

    /**
     * @return array<int, string>
     */
    public static function listTableNames(): array
    {
        return collect(Schema::getTables())->pluck('name')->values()->all();
    }
}
