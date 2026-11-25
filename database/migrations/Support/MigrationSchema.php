<?php

namespace Database\Migrations\Support;

use Closure;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class MigrationSchema
{
    /**
     * Create a table, or accept an already-created table only if its complete
     * schema matches the migration definition.
     */
    public static function createOrValidate(string $table, Closure $definition): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $definition);

            return;
        }

        self::assertCompatible($table, $definition);
    }

    /**
     * Validate an exact schema, or a valid intermediate state missing only
     * indexes and foreign keys that the migration adds in later DDL statements.
     */
    public static function assertCompatible(
        string $table,
        Closure $definition,
        bool $allowMissingConstraints = false,
    ): void {
        $expected = self::expectedSchema($table, $definition);
        $actualColumns = collect(Schema::getColumns($table))->keyBy('name')->all();
        $expectedColumns = $expected['columns'];
        $missingColumns = array_diff(array_keys($expectedColumns), array_keys($actualColumns));
        $unexpectedColumns = array_diff(array_keys($actualColumns), array_keys($expectedColumns));

        if ($missingColumns !== [] || $unexpectedColumns !== []) {
            throw new RuntimeException(
                self::incompatibility(
                    $table,
                    'columnas',
                    'faltan ['.implode(', ', $missingColumns).']; sobran ['.implode(', ', $unexpectedColumns).']',
                ),
            );
        }

        foreach ($expectedColumns as $name => $expectedColumn) {
            self::assertColumn($table, $name, $expectedColumn, $actualColumns[$name]);
        }

        $actualIndexes = self::indexSignatures(Schema::getIndexes($table));
        $expectedIndexes = $expected['indexes'];
        $missingIndexes = array_diff($expectedIndexes, $actualIndexes);
        $unexpectedIndexes = array_diff($actualIndexes, $expectedIndexes);

        if ($unexpectedIndexes !== [] || (! $allowMissingConstraints && $missingIndexes !== [])) {
            throw new RuntimeException(
                self::incompatibility(
                    $table,
                    'índices',
                    'faltan ['.implode('; ', $missingIndexes).']; sobran ['.implode('; ', $unexpectedIndexes).']',
                ),
            );
        }

        $actualForeignKeys = self::foreignKeySignatures(Schema::getForeignKeys($table));
        $expectedForeignKeys = $expected['foreign_keys'];
        $missingForeignKeys = array_diff($expectedForeignKeys, $actualForeignKeys);
        $unexpectedForeignKeys = array_diff($actualForeignKeys, $expectedForeignKeys);

        if ($unexpectedForeignKeys !== [] || (! $allowMissingConstraints && $missingForeignKeys !== [])) {
            throw new RuntimeException(
                self::incompatibility(
                    $table,
                    'claves foráneas',
                    'faltan ['.implode('; ', $missingForeignKeys).']; sobran ['.implode('; ', $unexpectedForeignKeys).']',
                ),
            );
        }

        if ($expectedForeignKeys !== []) {
            self::assertInnoDb($table);
        }

        if ($allowMissingConstraints) {
            self::assertUniqueDataIsValid($table, $expected['index_details'], $actualIndexes);
            self::assertReferencesAreValid($table, $expected['foreign_details'], $actualForeignKeys);
        }
    }

    /**
     * @return array{
     *     columns: array<string, array<string, mixed>>,
     *     indexes: list<string>,
     *     index_details: list<array{signature: string, columns: list<string>, unique: bool, type: string}>,
     *     foreign_keys: list<string>,
     *     foreign_details: list<array{signature: string, columns: list<string>, foreign_table: string, foreign_columns: list<string>}>
     * }
     */
    private static function expectedSchema(string $table, Closure $definition): array
    {
        $blueprint = new Blueprint(DB::connection(), $table);
        $blueprint->create();
        $definition($blueprint);
        $blueprint->toSql();

        $columns = [];
        $indexDetails = [];

        foreach ($blueprint->getColumns() as $column) {
            $attributes = $column->getAttributes();
            $columns[$attributes['name']] = $attributes;

            if (($attributes['primary'] ?? false) || ($attributes['autoIncrement'] ?? false)) {
                $indexDetails[] = self::indexDetail([$attributes['name']], true, true, 'btree');
            }
        }

        $foreignDetails = [];

        foreach ($blueprint->getCommands() as $command) {
            $attributes = $command->getAttributes();

            if (in_array($command->name, ['primary', 'unique', 'index', 'fulltext', 'fullText', 'spatialIndex'], true)) {
                $indexDetails[] = self::indexDetail(
                    array_values($attributes['columns'] ?? []),
                    $command->name === 'primary' || $command->name === 'unique',
                    $command->name === 'primary',
                    match (strtolower($command->name)) {
                        'fulltext' => 'fulltext',
                        'spatialindex' => 'spatial',
                        default => 'btree',
                    },
                );
            }

            if ($command->name === 'foreign') {
                $foreignDetails[] = self::foreignDetail(
                    array_values($attributes['columns'] ?? []),
                    (string) ($attributes['on'] ?? ''),
                    array_values((array) ($attributes['references'] ?? [])),
                    (string) ($attributes['onDelete'] ?? 'restrict'),
                    (string) ($attributes['onUpdate'] ?? 'restrict'),
                );
            }
        }

        foreach ($foreignDetails as $foreignKey) {
            $hasSupportingIndex = collect($indexDetails)->contains(
                fn (array $index): bool => array_slice($index['columns'], 0, count($foreignKey['columns']))
                    === $foreignKey['columns'],
            );

            if (! $hasSupportingIndex) {
                $indexDetails[] = self::indexDetail($foreignKey['columns'], false, false, 'btree');
            }
        }

        $indexes = array_values(array_unique(array_column($indexDetails, 'signature')));
        $foreignKeys = array_values(array_unique(array_column($foreignDetails, 'signature')));
        sort($indexes);
        sort($foreignKeys);

        return [
            'columns' => $columns,
            'indexes' => $indexes,
            'index_details' => $indexDetails,
            'foreign_keys' => $foreignKeys,
            'foreign_details' => $foreignDetails,
        ];
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    private static function assertColumn(string $table, string $name, array $expected, array $actual): void
    {
        $expectedType = self::expectedType((string) ($expected['type'] ?? ''));
        $actualType = strtolower((string) ($actual['type_name'] ?? ''));

        if ($actualType !== $expectedType) {
            throw new RuntimeException(
                self::incompatibility($table, 'columna', "[{$name}] tipo esperado [{$expectedType}], encontrado [{$actualType}]"),
            );
        }

        $expectedUnsigned = (bool) ($expected['unsigned'] ?? false);
        $actualUnsigned = str_contains(strtolower((string) ($actual['type'] ?? '')), 'unsigned');

        if ($expectedUnsigned !== $actualUnsigned) {
            throw new RuntimeException(
                self::incompatibility($table, 'columna', "[{$name}] signo ".($expectedUnsigned ? 'UNSIGNED' : 'SIGNED').' incompatible'),
            );
        }

        $expectedNullable = (bool) ($expected['nullable'] ?? false);

        if ($expectedNullable !== (bool) ($actual['nullable'] ?? false)) {
            throw new RuntimeException(
                self::incompatibility($table, 'columna', "[{$name}] nulabilidad incompatible"),
            );
        }

        $expectedLength = self::expectedLength($expected);
        $actualLength = self::actualLength($actual);

        if ($expectedLength !== null && $expectedLength !== $actualLength) {
            throw new RuntimeException(
                self::incompatibility(
                    $table,
                    'columna',
                    "[{$name}] longitud esperada [{$expectedLength}], encontrada [".($actualLength ?? 'ninguna').']',
                ),
            );
        }

        $expectedAutoIncrement = (bool) ($expected['autoIncrement'] ?? false);

        if ($expectedAutoIncrement !== (bool) ($actual['auto_increment'] ?? false)) {
            throw new RuntimeException(
                self::incompatibility($table, 'columna', "[{$name}] propiedad autoincremental incompatible"),
            );
        }

        if (array_key_exists('default', $expected)
            && self::normalizeDefault($expected['default']) !== self::normalizeDefault($actual['default'] ?? null)) {
            throw new RuntimeException(
                self::incompatibility($table, 'columna', "[{$name}] valor DEFAULT incompatible"),
            );
        }
    }

    private static function expectedType(string $type): string
    {
        return match (strtolower($type)) {
            'biginteger', 'bigincrements' => 'bigint',
            'integer', 'increments' => 'int',
            'smallinteger', 'smallincrements' => 'smallint',
            'mediuminteger', 'mediumincrements' => 'mediumint',
            'tinyinteger', 'tinyincrements', 'boolean' => 'tinyint',
            'string' => 'varchar',
            'uuid', 'char' => 'char',
            'mediumtext' => 'mediumtext',
            'longtext' => 'longtext',
            'datetime' => 'datetime',
            'timestamp' => 'timestamp',
            default => strtolower($type),
        };
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private static function expectedLength(array $column): ?int
    {
        $type = strtolower((string) ($column['type'] ?? ''));

        if (isset($column['length'])) {
            return (int) $column['length'];
        }

        return match ($type) {
            'string' => 255,
            'uuid' => 36,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private static function actualLength(array $column): ?int
    {
        preg_match('/\((\d+)\)/', (string) ($column['type'] ?? ''), $matches);

        return isset($matches[1]) ? (int) $matches[1] : null;
    }

    private static function normalizeDefault(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Expression) {
            $value = $value->getValue(DB::connection()->getQueryGrammar());
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $normalized = strtoupper(trim((string) $value, "'\""));
        $normalized = preg_replace('/\(\)$/', '', $normalized);

        return $normalized === 'CURRENT_TIMESTAMP'
            ? 'CURRENT_TIMESTAMP'
            : $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $indexes
     * @return list<string>
     */
    private static function indexSignatures(array $indexes): array
    {
        $signatures = array_map(
            fn (array $index): string => self::indexDetail(
                $index['columns'] ?? [],
                (bool) ($index['unique'] ?? false),
                (bool) ($index['primary'] ?? false),
                strtolower((string) ($index['type'] ?? 'btree')),
            )['signature'],
            $indexes,
        );
        sort($signatures);

        return $signatures;
    }

    /**
     * @param  list<string>  $columns
     * @return array{signature: string, columns: list<string>, unique: bool, type: string}
     */
    private static function indexDetail(array $columns, bool $unique, bool $primary, string $type): array
    {
        $signature = json_encode([
            'columns' => $columns,
            'unique' => $unique,
            'primary' => $primary,
            'type' => strtolower($type),
        ], JSON_THROW_ON_ERROR);

        return [
            'signature' => $signature,
            'columns' => $columns,
            'unique' => $unique,
            'type' => strtolower($type),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $foreignKeys
     * @return list<string>
     */
    private static function foreignKeySignatures(array $foreignKeys): array
    {
        $signatures = array_map(
            fn (array $foreignKey): string => self::foreignDetail(
                $foreignKey['columns'] ?? [],
                (string) ($foreignKey['foreign_table'] ?? ''),
                $foreignKey['foreign_columns'] ?? [],
                (string) ($foreignKey['on_delete'] ?? 'restrict'),
                (string) ($foreignKey['on_update'] ?? 'restrict'),
            )['signature'],
            $foreignKeys,
        );
        sort($signatures);

        return $signatures;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $foreignColumns
     * @return array{signature: string, columns: list<string>, foreign_table: string, foreign_columns: list<string>}
     */
    private static function foreignDetail(
        array $columns,
        string $foreignTable,
        array $foreignColumns,
        string $onDelete,
        string $onUpdate,
    ): array {
        $signature = json_encode([
            'columns' => $columns,
            'foreign_table' => strtolower($foreignTable),
            'foreign_columns' => $foreignColumns,
            'on_delete' => self::normalizeRule($onDelete),
            'on_update' => self::normalizeRule($onUpdate),
        ], JSON_THROW_ON_ERROR);

        return [
            'signature' => $signature,
            'columns' => $columns,
            'foreign_table' => $foreignTable,
            'foreign_columns' => $foreignColumns,
        ];
    }

    private static function normalizeRule(string $rule): string
    {
        $normalized = strtolower(str_replace('_', ' ', trim($rule)));

        return $normalized === 'no action' ? 'restrict' : $normalized;
    }

    /**
     * @param  list<array{signature: string, columns: list<string>, unique: bool, type: string}>  $expectedIndexes
     * @param  list<string>  $actualIndexSignatures
     */
    private static function assertUniqueDataIsValid(string $table, array $expectedIndexes, array $actualIndexSignatures): void
    {
        foreach ($expectedIndexes as $index) {
            if (! $index['unique'] || in_array($index['signature'], $actualIndexSignatures, true)) {
                continue;
            }

            $query = DB::table($table)
                ->select($index['columns'])
                ->groupBy($index['columns'])
                ->havingRaw('COUNT(*) > 1');

            foreach ($index['columns'] as $column) {
                $query->whereNotNull($column);
            }

            $duplicatesExist = $query->exists();

            if ($duplicatesExist) {
                throw new RuntimeException(
                    self::incompatibility($table, 'índice único', 'datos duplicados en ['.implode(', ', $index['columns']).']'),
                );
            }
        }
    }

    /**
     * @param  list<array{signature: string, columns: list<string>, foreign_table: string, foreign_columns: list<string>}>  $expectedForeignKeys
     * @param  list<string>  $actualForeignKeySignatures
     */
    private static function assertReferencesAreValid(
        string $table,
        array $expectedForeignKeys,
        array $actualForeignKeySignatures,
    ): void {
        foreach ($expectedForeignKeys as $foreignKey) {
            if (in_array($foreignKey['signature'], $actualForeignKeySignatures, true)) {
                continue;
            }

            if (! Schema::hasTable($foreignKey['foreign_table'])) {
                throw new RuntimeException(
                    self::incompatibility($table, 'clave foránea', 'no existe la tabla ['.$foreignKey['foreign_table'].']'),
                );
            }

            $orphanExists = DB::table($table.' as source')
                ->leftJoin($foreignKey['foreign_table'].' as referenced', function ($joinClause) use ($foreignKey): void {
                    foreach ($foreignKey['columns'] as $index => $column) {
                        $joinClause->on(
                            'source.'.$column,
                            '=',
                            'referenced.'.$foreignKey['foreign_columns'][$index],
                        );
                    }
                })
                ->whereNotNull('source.'.$foreignKey['columns'][0])
                ->whereNull('referenced.'.$foreignKey['foreign_columns'][0])
                ->exists();

            if ($orphanExists) {
                throw new RuntimeException(
                    self::incompatibility($table, 'clave foránea', 'existen valores huérfanos en ['.implode(', ', $foreignKey['columns']).']'),
                );
            }
        }
    }

    private static function assertInnoDb(string $table): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $engine = DB::selectOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        )?->ENGINE;

        if (strtolower((string) $engine) !== 'innodb') {
            throw new RuntimeException(self::incompatibility($table, 'motor', 'se requiere InnoDB para sus claves foráneas'));
        }
    }

    private static function incompatibility(string $table, string $element, string $reason): string
    {
        return "La tabla [{$table}] es incompatible en {$element}: {$reason}. No se modificó.";
    }
}
