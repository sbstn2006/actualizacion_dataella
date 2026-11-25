<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'phone_verification_dispatches';

    private const PROFILE_COLUMN = 'phone_verification_challenge_id';

    private const LOGIN_COLUMN = 'login_sms_challenge_id';

    private const PROFILE_FK = 'pvd_challenge_fk';

    private const LOGIN_FK = 'pvd_login_challenge_fk';

    private const LOGIN_UNIQUE = 'pvd_login_challenge_unique';

    /**
     * Run the migrations.
     *
     * Step order (each step is independently guarded and safe to re-run):
     *   1. Validate pre-conditions (read-only, all checks before any DDL).
     *   2. Drop existing pvd_challenge_fk if present (MariaDB requires this before ALTER COLUMN).
     *   3. ALTER phone_verification_challenge_id → nullable.
     *   4. Re-create pvd_challenge_fk with ON DELETE CASCADE.
     *   5a. Add login_sms_challenge_id column if absent.
     *   5b. Add FK pvd_login_challenge_fk if absent; fail if incompatible definition found.
     *   5c. Add unique index pvd_login_challenge_unique if absent; fail if incompatible index found.
     */
    public function up(): void
    {
        // ── Pre-condition checks (read-only, before any DDL) ──────────────────

        if (! Schema::hasTable(self::TABLE)) {
            throw new RuntimeException('La tabla ['.self::TABLE.'] no existe.');
        }

        if (! Schema::hasTable('login_sms_challenges')) {
            throw new RuntimeException('La tabla referenciada [login_sms_challenges] no existe.');
        }

        if (! Schema::hasColumn(self::TABLE, self::PROFILE_COLUMN)) {
            throw new RuntimeException('La columna ['.self::PROFILE_COLUMN.'] no existe en ['.self::TABLE.'].');
        }

        $this->assertInnoDb(self::TABLE);
        $this->assertInnoDb('phone_verification_challenges');
        $this->assertInnoDb('login_sms_challenges');

        $profileColumn = $this->column(self::TABLE, self::PROFILE_COLUMN);
        $this->assertUnsignedBigInteger($profileColumn, self::TABLE.'.'.self::PROFILE_COLUMN);

        $profileChallengeId = $this->column('phone_verification_challenges', 'id');
        $loginChallengeId = $this->column('login_sms_challenges', 'id');
        $this->assertUnsignedBigInteger($profileChallengeId, 'phone_verification_challenges.id');
        $this->assertUnsignedBigInteger($loginChallengeId, 'login_sms_challenges.id');

        $profileFk = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::PROFILE_COLUMN,
            self::PROFILE_FK,
            'phone_verification_challenges',
            'id',
            'CASCADE',
        );

        if ($profileFk === null) {
            $this->assertNoOrphanReferences(
                self::TABLE,
                self::PROFILE_COLUMN,
                'phone_verification_challenges',
            );
        }

        $hasLoginColumn = Schema::hasColumn(self::TABLE, self::LOGIN_COLUMN);

        if ($hasLoginColumn) {
            $loginColumn = $this->column(self::TABLE, self::LOGIN_COLUMN);
            $this->assertUnsignedBigInteger($loginColumn, self::TABLE.'.'.self::LOGIN_COLUMN);

            if (! ($loginColumn['nullable'] ?? false)) {
                throw new RuntimeException(
                    'La columna ['.self::LOGIN_COLUMN.'] debe ser nullable para conservar los despachos de verificación del perfil.',
                );
            }

            $duplicates = DB::table(self::TABLE)
                ->select(self::LOGIN_COLUMN)
                ->whereNotNull(self::LOGIN_COLUMN)
                ->groupBy(self::LOGIN_COLUMN)
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if ($duplicates) {
                throw new RuntimeException(
                    'Hay valores duplicados en ['.self::LOGIN_COLUMN.']; no se agregará un índice único.',
                );
            }
        }

        if ($hasLoginColumn) {
            $loginFk = $this->foreignKey(
                Schema::getForeignKeys(self::TABLE),
                self::LOGIN_COLUMN,
                self::LOGIN_FK,
                'login_sms_challenges',
                'id',
                'CASCADE',
            );

            if ($loginFk === null) {
                $this->assertNoOrphanReferences(
                    self::TABLE,
                    self::LOGIN_COLUMN,
                    'login_sms_challenges',
                );
            }

            $this->loginUniqueIndexes(Schema::getIndexes(self::TABLE));
        }

        // ── DDL steps (each guarded, safe to re-run if previous attempt failed) ──

        // Change the profile column only when it is still NOT NULL.
        if (! ($profileColumn['nullable'] ?? false) && $profileFk !== null) {
            $this->dropForeignKey($profileFk);
        }

        if (! ($profileColumn['nullable'] ?? false)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unsignedBigInteger(self::PROFILE_COLUMN)->nullable()->change();
            });
        }

        // Restore the profile FK if a prior partial run stopped after changing nullability.
        $profileFkExists = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::PROFILE_COLUMN,
            self::PROFILE_FK,
            'phone_verification_challenges',
            'id',
            'CASCADE',
        ) !== null;

        if (! $profileFkExists) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->foreign(self::PROFILE_COLUMN, self::PROFILE_FK)
                    ->references('id')
                    ->on('phone_verification_challenges')
                    ->cascadeOnDelete();
            });
        }

        // ── Step 4: login_sms_challenge_id — each element checked independently ──
        // A partial up() (e.g. column created but FK or index not yet created) is
        // detected and resumed correctly on a second run.

        // Step 4a: Add column if absent
        if (! $hasLoginColumn) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unsignedBigInteger(self::LOGIN_COLUMN)
                    ->nullable()
                    ->after(self::PROFILE_COLUMN);
            });
        }

        // Step 4b: Add FK if absent; validate definition if already present.
        // The constraint may already exist under another name. Its local column,
        // referenced table, referenced column and ON DELETE must all match.
        $loginFk = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::LOGIN_COLUMN,
            self::LOGIN_FK,
            'login_sms_challenges',
            'id',
            'CASCADE',
        );

        if ($loginFk === null) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->foreign(self::LOGIN_COLUMN, self::LOGIN_FK)
                    ->references('id')
                    ->on('login_sms_challenges')
                    ->cascadeOnDelete();
            });
        }

        // Step 4c: Add unique index if absent. An equivalent unique index on the
        // same column is accepted under any name so a second unique is not created.
        // A same-named index with another definition is refused.
        $loginIndexes = $this->loginUniqueIndexes(Schema::getIndexes(self::TABLE));

        if ($loginIndexes === []) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(self::LOGIN_COLUMN, self::LOGIN_UNIQUE);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * Guards are ALL evaluated before the first DDL statement.
     * Because MariaDB DDL triggers implicit commits, a failure mid-way leaves
     * the table in a partial state.  Every DDL step below is therefore
     * individually guarded with Schema::hasColumn / Schema::getForeignKeys /
     * Schema::hasIndex so that down() can be safely re-run to completion.
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // ── Read current structural state once, before any DDL ────────────────

        if (! Schema::hasColumn(self::TABLE, self::PROFILE_COLUMN)
            || ! Schema::hasTable('phone_verification_challenges')) {
            throw new RuntimeException('No se puede revertir la migración: falta la columna o tabla de desafíos de perfil.');
        }

        $this->assertInnoDb(self::TABLE);
        $this->assertInnoDb('phone_verification_challenges');
        $this->assertUnsignedBigInteger(
            $this->column(self::TABLE, self::PROFILE_COLUMN),
            self::TABLE.'.'.self::PROFILE_COLUMN,
        );
        $this->assertUnsignedBigInteger(
            $this->column('phone_verification_challenges', 'id'),
            'phone_verification_challenges.id',
        );

        $profileFk = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::PROFILE_COLUMN,
            self::PROFILE_FK,
            'phone_verification_challenges',
            'id',
            'CASCADE',
        );
        $hasLoginColumn = Schema::hasColumn(self::TABLE, self::LOGIN_COLUMN);
        $loginFk = null;
        $loginIndexes = [];

        if ($hasLoginColumn) {
            if (! Schema::hasTable('login_sms_challenges')) {
                throw new RuntimeException('No se puede revertir la migración: falta la tabla login_sms_challenges.');
            }

            $this->assertInnoDb('login_sms_challenges');
            $this->assertUnsignedBigInteger(
                $this->column('login_sms_challenges', 'id'),
                'login_sms_challenges.id',
            );
            $this->assertUnsignedBigInteger(
                $this->column(self::TABLE, self::LOGIN_COLUMN),
                self::TABLE.'.'.self::LOGIN_COLUMN,
            );
            $loginFk = $this->foreignKey(
                Schema::getForeignKeys(self::TABLE),
                self::LOGIN_COLUMN,
                self::LOGIN_FK,
                'login_sms_challenges',
                'id',
                'CASCADE',
            );
            $loginIndexes = $this->loginUniqueIndexes(Schema::getIndexes(self::TABLE));
        }

        // ── Data guards (DML-only, fully safe, no DDL implied) ────────────────
        // These must all pass before we touch any structure.

        // Guard A: Block rollback if login audit records exist
        // Only meaningful when the column is present; skip if it was never added.
        if ($hasLoginColumn) {
            $loginCount = DB::table(self::TABLE)
                ->whereNotNull(self::LOGIN_COLUMN)
                ->count();

            if ($loginCount > 0) {
                throw new RuntimeException(
                    "No se puede revertir la migración: existen {$loginCount} registro(s) en [".self::TABLE.
                    '] con ['.self::LOGIN_COLUMN.'] no nulo. '.
                    'Revertir causaría pérdida de datos de auditoría 2FA.'
                );
            }
        }

        // Guard B: Block rollback if any profile challenge ID is NULL
        // (restoring NOT NULL would fail or silently corrupt data)
        $nullProfileCount = DB::table(self::TABLE)
            ->whereNull(self::PROFILE_COLUMN)
            ->count();

        if ($nullProfileCount > 0) {
            throw new RuntimeException(
                "No se puede revertir la migración: existen {$nullProfileCount} registro(s) en [".self::TABLE.
                '] con ['.self::PROFILE_COLUMN.'] en NULL. '.
                'Restaurar la restricción NOT NULL requeriría eliminar o corregir esos registros primero.'
            );
        }

        // ── DDL steps (each step re-reads state; safe to re-run after partial failure) ──

        // Step 1: Remove login_sms_challenge_id column and its dependents
        // Only executed when the column actually exists (handles partial up()).
        if ($hasLoginColumn) {
            if ($loginFk !== null) {
                $this->dropForeignKey($loginFk);
            }

            foreach ($loginIndexes as $loginIndex) {
                $indexName = $loginIndex['name'];

                Schema::table(self::TABLE, function (Blueprint $table) use ($indexName): void {
                    $table->dropUnique($indexName);
                });
            }

            // 1c: Drop the column itself
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn(self::LOGIN_COLUMN);
            });
        }

        // Step 2: Restore phone_verification_challenge_id to NOT NULL
        // Drop profile FK first (required by MariaDB before ALTER COLUMN)
        $profileFk = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::PROFILE_COLUMN,
            self::PROFILE_FK,
            'phone_verification_challenges',
            'id',
            'CASCADE',
        );

        if ($profileFk !== null) {
            $this->dropForeignKey($profileFk);
        }

        // Step 3: ALTER COLUMN back to NOT NULL
        // Guard B above guarantees there are no NULLs, so this is safe.
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger(self::PROFILE_COLUMN)->nullable(false)->change();
        });

        // Step 4: Re-create pvd_challenge_fk (guard: skip if already restored by a prior partial re-run)
        $profileFkRestored = $this->foreignKey(
            Schema::getForeignKeys(self::TABLE),
            self::PROFILE_COLUMN,
            self::PROFILE_FK,
            'phone_verification_challenges',
            'id',
            'CASCADE',
        ) !== null;

        if (! $profileFkRestored) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->foreign(self::PROFILE_COLUMN, self::PROFILE_FK)
                    ->references('id')
                    ->on('phone_verification_challenges')
                    ->cascadeOnDelete();
            });
        }
    }

    /**
     * Locate one foreign key by its stored name or its local column, then require
     * the complete relationship. Returns null only when neither identifier exists.
     *
     * Schema::getForeignKeys() on the installed MySQL grammar returns name,
     * columns, foreign_schema, foreign_table, foreign_columns, on_update and
     * on_delete. Index names are lowercased by the processor; foreign-key names
     * are not. on_delete arrives already lowercased.
     *
     * @param  list<array<string, mixed>>  $foreignKeys
     * @return array{name: string, columns: list<string>, foreign_table: string, foreign_columns: list<string>, on_delete: string}|null
     */
    private function foreignKey(
        array $foreignKeys,
        string $localColumn,
        string $expectedName,
        string $referencedTable,
        string $referencedColumn,
        ?string $onDelete = null,
    ): ?array {
        $candidates = array_values(array_filter(
            $foreignKeys,
            fn (array $foreignKey): bool => ($foreignKey['columns'] ?? null) === [$localColumn]
                || ($foreignKey['name'] ?? null) === $expectedName,
        ));

        if ($candidates === []) {
            return null;
        }

        if (count($candidates) > 1) {
            throw new RuntimeException(
                'Hay más de una clave foránea candidata para ['.$localColumn.'] en ['.self::TABLE.']. '.
                'Intervención manual requerida.'
            );
        }

        $foreignKey = $candidates[0];
        $name = $foreignKey['name'] ?? null;
        $columns = $foreignKey['columns'] ?? [];
        $foreignTable = $foreignKey['foreign_table'] ?? null;
        $foreignColumns = $foreignKey['foreign_columns'] ?? [];
        $deleteRule = strtoupper((string) ($foreignKey['on_delete'] ?? ''));
        $columnList = is_array($columns) ? implode(',', $columns) : '';
        $referencedList = is_array($foreignColumns) ? implode(',', $foreignColumns) : '';

        $matches = is_string($name)
            && $name !== ''
            && $columns === [$localColumn]
            && $foreignTable === $referencedTable
            && $foreignColumns === [$referencedColumn]
            && ($onDelete === null || $deleteRule === strtoupper($onDelete));

        if (! $matches) {
            throw new RuntimeException(
                'La clave foránea identificada para ['.$localColumn.'] no corresponde a la relación esperada '.
                "(nombre={$name}, columnas={$columnList}, tabla={$foreignTable}, referencias={$referencedList}, on_delete={$deleteRule}). ".
                'No se elimina. Intervención manual requerida.'
            );
        }

        return [
            'name' => $name,
            'columns' => $columns,
            'foreign_table' => $foreignTable,
            'foreign_columns' => $foreignColumns,
            'on_delete' => $deleteRule,
        ];
    }

    /**
     * @param  array{name: string, columns: list<string>, foreign_table: string, foreign_columns: list<string>, on_delete: string}  $foreignKey
     */
    private function dropForeignKey(array $foreignKey): void
    {
        $name = $foreignKey['name'];

        Schema::table(self::TABLE, function (Blueprint $table) use ($name): void {
            $table->dropForeign($name);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function column(string $table, string $column): array
    {
        $definition = collect(Schema::getColumns($table))->firstWhere('name', $column);

        if (! is_array($definition)) {
            throw new RuntimeException("No se pudo inspeccionar la columna [{$table}.{$column}].");
        }

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertUnsignedBigInteger(array $column, string $label): void
    {
        $typeName = strtolower((string) ($column['type_name'] ?? ''));
        $type = strtolower((string) ($column['type'] ?? ''));

        if ($typeName !== 'bigint' || ! str_contains($type, 'unsigned')) {
            throw new RuntimeException(
                'La columna ['.$label.'] debe ser BIGINT UNSIGNED para ser compatible con su clave foránea.',
            );
        }
    }

    private function assertNoOrphanReferences(string $table, string $column, string $referencedTable): void
    {
        $orphanExists = DB::table($table.' as source')
            ->leftJoin($referencedTable.' as referenced', 'source.'.$column, '=', 'referenced.id')
            ->whereNotNull('source.'.$column)
            ->whereNull('referenced.id')
            ->exists();

        if ($orphanExists) {
            throw new RuntimeException(
                'Existen valores huérfanos en ['.$table.'.'.$column.']; no se modificará el esquema.',
            );
        }
    }

    private function assertInnoDb(string $table): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $engine = DB::selectOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        )?->ENGINE;

        if (strtolower((string) $engine) !== 'innodb') {
            throw new RuntimeException('La tabla ['.$table.'] debe usar InnoDB antes de modificar sus claves foráneas.');
        }
    }

    /**
     * Unique indexes equivalent to pvd_login_challenge_unique.
     *
     * Schema::getIndexes() returns name (lowercased), columns, type, unique and primary.
     * A unique index on login_sms_challenge_id is equivalent regardless of its name.
     * The non-unique index that InnoDB creates for the foreign key is ignored.
     * An index that reuses the expected name with another definition is refused.
     *
     * @param  list<array<string, mixed>>  $indexes
     * @return list<array{name: string, columns: list<string>}>
     */
    private function loginUniqueIndexes(array $indexes): array
    {
        $candidates = array_values(array_filter(
            $indexes,
            function (array $index): bool {
                $columns = $index['columns'] ?? [];

                return ($index['name'] ?? null) === self::LOGIN_UNIQUE
                    || (
                        ($index['unique'] ?? false) === true
                        && ($index['primary'] ?? false) === false
                        && $columns === [self::LOGIN_COLUMN]
                    );
            },
        ));

        $resolved = [];

        foreach ($candidates as $index) {
            $name = $index['name'] ?? null;
            $columns = $index['columns'] ?? [];
            $isUnique = ($index['unique'] ?? false) === true;
            $isPrimary = ($index['primary'] ?? false) === true;

            if (! is_string($name) || $name === '' || ! $isUnique || $isPrimary || $columns !== [self::LOGIN_COLUMN]) {
                $columnList = is_array($columns) ? implode(',', $columns) : '';

                throw new RuntimeException(
                    'El índice ['.(is_string($name) ? $name : '').'] no es un índice único equivalente sobre ['.self::LOGIN_COLUMN.'] '.
                    '(unique='.($isUnique ? 'true' : 'false').', columnas='.$columnList.'). '.
                    'No se elimina ni se duplica. Intervención manual requerida.'
                );
            }

            $resolved[] = [
                'name' => $name,
                'columns' => $columns,
            ];
        }

        return $resolved;
    }
};
