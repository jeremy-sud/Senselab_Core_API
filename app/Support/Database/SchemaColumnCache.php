<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Caché por proceso para verificaciones Schema::hasTable() / Schema::hasColumn() en hot-paths (FASE 66.3 — B-07).
 *
 * Evita consultas repetidas a `information_schema` en cada escritura auditada, verificación IA o GDPR,
 * manteniendo aislamiento por nombre de conexión/BD y limpieza explícita vía `flush()`.
 */
final class SchemaColumnCache
{
    /** @var array<string, bool> */
    private static array $tables = [];

    /** @var array<string, bool> */
    private static array $columns = [];

    public static function hasTable(string $table, ?string $connection = null): bool
    {
        $connName = $connection ?? DB::getDefaultConnection();
        $dbName = (string) config("database.connections.{$connName}.database", '');
        $key = "{$connName}:{$dbName}:{$table}";

        if (! array_key_exists($key, self::$tables)) {
            self::$tables[$key] = ($connection !== null ? Schema::connection($connection) : Schema::getFacadeRoot())
                ->hasTable($table);
        }

        return self::$tables[$key];
    }

    public static function hasColumn(string $table, string $column, ?string $connection = null): bool
    {
        $connName = $connection ?? DB::getDefaultConnection();
        $dbName = (string) config("database.connections.{$connName}.database", '');
        $key = "{$connName}:{$dbName}:{$table}.{$column}";

        if (! array_key_exists($key, self::$columns)) {
            self::$columns[$key] = ($connection !== null ? Schema::connection($connection) : Schema::getFacadeRoot())
                ->hasColumn($table, $column);
        }

        return self::$columns[$key];
    }

    public static function flush(): void
    {
        self::$tables = [];
        self::$columns = [];
    }
}
