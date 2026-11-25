<?php

namespace Database\Migrations\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class MigrationSafety
{
    public static function assertTableCanBeDropped(string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $rowCount = DB::table($table)->count();

        if ($rowCount > 0) {
            throw new RuntimeException(
                "No se puede revertir la migración: la tabla [{$table}] contiene {$rowCount} registro(s).",
            );
        }

        $inboundForeignKeys = self::inboundForeignKeys($table);

        if ($inboundForeignKeys !== []) {
            throw new RuntimeException(
                "No se puede eliminar la tabla [{$table}]: existen claves foráneas dependientes en ".
                implode(', ', $inboundForeignKeys).'. Revierta primero las migraciones dependientes.',
            );
        }
    }

    /**
     * @return list<string>
     */
    private static function inboundForeignKeys(string $referencedTable): array
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $database = DB::connection()->getDatabaseName();

            return DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('REFERENCED_TABLE_SCHEMA', $database)
                ->where('REFERENCED_TABLE_NAME', $referencedTable)
                ->selectRaw('DISTINCT CONCAT(TABLE_NAME, ".", CONSTRAINT_NAME) AS foreign_key')
                ->pluck('foreign_key')
                ->all();
        }

        $foreignKeys = [];

        foreach (Schema::getTables() as $table) {
            $tableName = $table['name'] ?? null;

            if (! is_string($tableName) || $tableName === $referencedTable) {
                continue;
            }

            foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
                if (($foreignKey['foreign_table'] ?? null) === $referencedTable) {
                    $foreignKeys[] = $tableName.'.'.($foreignKey['name'] ?? 'unnamed');
                }
            }
        }

        return $foreignKeys;
    }
}
