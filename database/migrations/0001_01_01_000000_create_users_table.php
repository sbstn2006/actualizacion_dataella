<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const USERS_COLUMNS = [
        'id',
        'idEstado',
        'name',
        'email',
        'password',
        'remember_token',
        'created_at',
        'updated_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $existingTables = [
            'users' => Schema::hasTable('users'),
            'password_reset_tokens' => Schema::hasTable('password_reset_tokens'),
            'sessions' => Schema::hasTable('sessions'),
        ];

        if ($existingTables['users']) {
            $this->validateUsersTable();
        }

        if ($existingTables['password_reset_tokens']) {
            $this->validatePasswordResetTokensTable();
        }

        if ($existingTables['sessions']) {
            $this->validateSessionsTable();
        }

        if (! $existingTables['users']) {
            $this->createUsersTable();
        }

        if (! $existingTables['password_reset_tokens']) {
            $this->createPasswordResetTokensTable();
        }

        if (! $existingTables['sessions']) {
            $this->createSessionsTable();
        }
    }

    /**
     * The baseline is intentionally irreversible because users may predate migrations.
     */
    public function down(): void
    {
        throw new LogicException('La migración base es irreversible para proteger tablas heredadas y sus datos.');
    }

    private function createUsersTable(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->integer('id')->autoIncrement();

            if (! (DB::connection()->getSchemaGrammar() instanceof SQLiteGrammar)) {
                $table->primary('id');
            }

            $table->integer('idEstado')->default(2);
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    private function createPasswordResetTokensTable(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    private function createSessionsTable(): void
    {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->integer('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    private function validateUsersTable(): void
    {
        $columns = $this->columns('users');
        $missingColumns = array_diff(self::USERS_COLUMNS, array_keys($columns));

        if ($missingColumns !== []) {
            throw new RuntimeException('La tabla users heredada no contiene las columnas requeridas: '.implode(', ', $missingColumns).'.');
        }

        $id = $columns['id'];
        $this->assertIntegerColumn($id, 'users.id', nullable: false);

        if (! in_array(strtolower((string) ($id['type_name'] ?? '')), ['int', 'integer'], true)) {
            throw new RuntimeException('La columna users.id debe ser INT signed para coincidir con las claves foráneas SMS.');
        }

        if (! ($id['auto_increment'] ?? false)) {
            throw new RuntimeException('La columna users.id debe ser autoincremental.');
        }

        $indexes = Schema::getIndexes('users');
        $primaryIndexes = array_values(array_filter($indexes, fn (array $index): bool => ($index['primary'] ?? false) === true));

        if (count($primaryIndexes) !== 1 || ($primaryIndexes[0]['columns'] ?? []) !== ['id']) {
            throw new RuntimeException('La clave primaria de users debe estar definida exclusivamente sobre id.');
        }

        $this->assertStringColumn($columns['name'], 'users.name', minimumLength: 1);
        $this->assertStringColumn($columns['email'], 'users.email', minimumLength: 50);
        $this->assertStringColumn($columns['password'], 'users.password', minimumLength: 60);
        $isLegacyUsersTable = ! isset($columns['email_verified_at']);

        if ($isLegacyUsersTable) {
            $this->validateLegacyUsersTable($columns);
        } else {
            $this->assertIntegerColumn($columns['idEstado'], 'users.idEstado', nullable: false);
        }

        if ($isLegacyUsersTable && ! isset($columns['idEmpresa'])) {
            throw new RuntimeException('La tabla users heredada debe contener la columna requerida idEmpresa.');
        }

        if (isset($columns['idEmpresa'])) {
            foreach (['idEmpresa', 'idEstado'] as $column) {
                $this->assertSingleColumnIndex('users', $column, primary: false, unique: false);
            }
        }

        $this->assertDateColumn($columns['created_at'], 'users.created_at');
        $this->assertDateColumn($columns['updated_at'], 'users.updated_at');

        $rememberToken = $columns['remember_token'];

        if (! ($rememberToken['nullable'] ?? false) || ! $this->isStringType($rememberToken) || $this->columnLength($rememberToken) < 100) {
            throw new RuntimeException('La columna users.remember_token debe ser una columna nullable de al menos 100 caracteres.');
        }

        $emailUnique = array_filter(
            $indexes,
            fn (array $index): bool => ($index['unique'] ?? false) === true
                && ($index['primary'] ?? false) === false
                && ($index['columns'] ?? []) === ['email'],
        );

        if ($emailUnique === []) {
            throw new RuntimeException('La columna users.email debe tener un índice único de una sola columna.');
        }

        if ($isLegacyUsersTable) {
            $this->assertLegacyUsersIndexes($indexes);
            $this->assertLegacyUsersTableOptions();
        }

        $this->validateUserForeignKeys();
        $this->assertInnoDbWhenMySql('users');
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     */
    private function validateLegacyUsersTable(array $columns): void
    {
        $requiredColumns = [
            'idEmpresa',
            'surname',
            'phone',
            'description',
            'confirm_code',
        ];
        $missingColumns = array_diff($requiredColumns, array_keys($columns));

        if ($missingColumns !== []) {
            throw new RuntimeException(
                'La tabla users heredada no contiene las columnas requeridas: '.implode(', ', $missingColumns).'.',
            );
        }

        $this->assertLegacyColumn($columns['idEmpresa'], 'users.idEmpresa', 'int', null, false, false);
        $this->assertLegacyColumn($columns['idEstado'], 'users.idEstado', 'int', null, false, false);
        $this->assertLegacyColumn($columns['name'], 'users.name', 'varchar', 255, false);
        $this->assertLegacyColumn($columns['surname'], 'users.surname', 'varchar', 50, true);
        $this->assertLegacyColumn($columns['phone'], 'users.phone', 'varchar', 15, true);
        $this->assertLegacyColumn($columns['email'], 'users.email', 'varchar', 50, false);
        $this->assertLegacyColumn($columns['password'], 'users.password', 'varchar', 255, false);
        $this->assertLegacyColumn($columns['remember_token'], 'users.remember_token', 'varchar', 100, true);
        $this->assertLegacyColumn($columns['created_at'], 'users.created_at', 'timestamp', null, true);
        $this->assertLegacyColumn($columns['updated_at'], 'users.updated_at', 'timestamp', null, true);
        $this->assertLegacyColumn($columns['description'], 'users.description', 'text', null, true);
        $this->assertLegacyColumn($columns['confirm_code'], 'users.confirm_code', 'varchar', 255, true);
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertLegacyColumn(
        array $column,
        string $label,
        string $expectedType,
        ?int $expectedLength,
        bool $nullable,
        bool $unsigned = false,
    ): void {
        $actualType = strtolower((string) ($column['type_name'] ?? ''));
        $actualUnsigned = str_contains(strtolower((string) ($column['type'] ?? '')), 'unsigned');

        if ($actualType !== $expectedType
            || ($expectedLength !== null && $this->columnLength($column) !== $expectedLength)
            || (bool) ($column['nullable'] ?? false) !== $nullable
            || $actualUnsigned !== $unsigned) {
            throw new RuntimeException('La columna ['.$label.'] no coincide con la definición heredada confirmada.');
        }

    }

    /**
     * @param  list<array<string, mixed>>  $indexes
     */
    private function assertLegacyUsersIndexes(array $indexes): void
    {
        $expectedIndexes = [
            'email' => ['columns' => ['email'], 'unique' => true, 'primary' => false],
            'users_email' => ['columns' => ['email'], 'unique' => true, 'primary' => false],
            'users_empresa_fk' => ['columns' => ['idEmpresa'], 'unique' => false, 'primary' => false],
            'users_estado_fk' => ['columns' => ['idEstado'], 'unique' => false, 'primary' => false],
        ];
        $actualIndexes = collect($indexes)->keyBy(
            fn (array $index): string => strtolower((string) ($index['name'] ?? '')),
        );

        foreach ($expectedIndexes as $name => $expected) {
            $actual = $actualIndexes->get($name);

            if ($actual === null
                || ($actual['columns'] ?? []) !== $expected['columns']
                || (bool) ($actual['unique'] ?? false) !== $expected['unique']
                || (bool) ($actual['primary'] ?? false) !== $expected['primary']) {
                throw new RuntimeException(
                    'La tabla users heredada requiere el índice ['.$name.'] con la definición confirmada.',
                );
            }
        }
    }

    private function assertLegacyUsersTableOptions(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $table = DB::selectOne(
            'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['users'],
        );

        if (strtolower((string) ($table->ENGINE ?? '')) !== 'innodb'
            || strtolower((string) ($table->TABLE_COLLATION ?? '')) !== 'utf8mb4_unicode_ci') {
            throw new RuntimeException('La tabla users heredada debe usar InnoDB y collation utf8mb4_unicode_ci.');
        }
    }

    private function validatePasswordResetTokensTable(): void
    {
        $columns = $this->columns('password_reset_tokens');
        $this->assertRequiredColumns('password_reset_tokens', $columns, ['email', 'token', 'created_at']);
        $this->assertStringColumn($columns['email'], 'password_reset_tokens.email', minimumLength: 255);
        $this->assertStringColumn($columns['token'], 'password_reset_tokens.token', minimumLength: 255);
        $this->assertDateColumn($columns['created_at'], 'password_reset_tokens.created_at', nullable: true);
        $this->assertSingleColumnIndex('password_reset_tokens', 'email', primary: true);
    }

    private function validateSessionsTable(): void
    {
        $columns = $this->columns('sessions');
        $this->assertRequiredColumns(
            'sessions',
            $columns,
            ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity'],
        );
        $this->assertStringColumn($columns['id'], 'sessions.id', minimumLength: 255);
        $this->assertIntegerColumn($columns['user_id'], 'sessions.user_id', nullable: true);

        if (! in_array(strtolower((string) ($columns['user_id']['type_name'] ?? '')), ['int', 'integer'], true)) {
            throw new RuntimeException('La columna sessions.user_id debe ser INT signed.');
        }

        $this->assertStringColumn($columns['ip_address'], 'sessions.ip_address', minimumLength: 45, nullable: true);
        $this->assertTextColumn($columns['user_agent'], 'sessions.user_agent', nullable: true);
        $this->assertTextColumn($columns['payload'], 'sessions.payload', minimumType: 'longtext');
        $this->assertIntegerColumn($columns['last_activity'], 'sessions.last_activity', nullable: false);
        $this->assertSingleColumnIndex('sessions', 'id', primary: true);
        $this->assertSingleColumnIndex('sessions', 'user_id', primary: false, unique: false);
        $this->assertSingleColumnIndex('sessions', 'last_activity', primary: false, unique: false);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function columns(string $table): array
    {
        return collect(Schema::getColumns($table))->keyBy('name')->all();
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  list<string>  $required
     */
    private function assertRequiredColumns(string $table, array $columns, array $required): void
    {
        $missingColumns = array_diff($required, array_keys($columns));

        if ($missingColumns !== []) {
            throw new RuntimeException(
                'La tabla ['.$table.'] existente no contiene las columnas requeridas: '.implode(', ', $missingColumns).'.',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertIntegerColumn(array $column, string $label, bool $nullable): void
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));

        if (! preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)\b/', $type)
            || str_contains($type, 'unsigned')
            || (bool) ($column['nullable'] ?? false) !== $nullable) {
            throw new RuntimeException('La columna ['.$label.'] tiene un tipo, signo o nulabilidad incompatible.');
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertStringColumn(array $column, string $label, int $minimumLength, bool $nullable = false): void
    {
        $length = $this->columnLength($column);

        if (! $this->isStringType($column)
            || $length < $minimumLength
            || (bool) ($column['nullable'] ?? false) !== $nullable) {
            throw new RuntimeException('La columna ['.$label.'] tiene un tipo, longitud o nulabilidad incompatible.');
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertTextColumn(
        array $column,
        string $label,
        bool $nullable = false,
        string $minimumType = 'text',
    ): void {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $typeLengths = ['text' => 1, 'mediumtext' => 2, 'longtext' => 3];
        $matches = isset($typeLengths[$type], $typeLengths[$minimumType])
            && $typeLengths[$type] >= $typeLengths[$minimumType];

        if (! $matches || (bool) ($column['nullable'] ?? false) !== $nullable) {
            throw new RuntimeException('La columna ['.$label.'] tiene un tipo o nulabilidad incompatible.');
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function assertDateColumn(array $column, string $label, ?bool $nullable = null): void
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $isDate = in_array($type, ['timestamp', 'datetime'], true);

        if (! $isDate || ($nullable !== null && (bool) ($column['nullable'] ?? false) !== $nullable)) {
            throw new RuntimeException('La columna ['.$label.'] debe ser TIMESTAMP o DATETIME con la nulabilidad esperada.');
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function isStringType(array $column): bool
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));

        return in_array($type, ['char', 'varchar', 'string'], true);
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function columnLength(array $column): int
    {
        if (isset($column['length'])) {
            return (int) $column['length'];
        }

        preg_match('/\((\d+)\)/', (string) ($column['type'] ?? ''), $matches);

        return isset($matches[1]) ? (int) $matches[1] : 0;
    }

    private function assertSingleColumnIndex(
        string $table,
        string $column,
        bool $primary,
        ?bool $unique = null,
    ): void {
        $indexes = array_filter(
            Schema::getIndexes($table),
            fn (array $index): bool => ($index['primary'] ?? false) === $primary
                && ($unique === null || ($index['unique'] ?? false) === $unique)
                && ($index['columns'] ?? []) === [$column],
        );

        if ($indexes === []) {
            throw new RuntimeException('La tabla ['.$table.'] requiere un índice de una sola columna sobre ['.$column.'].');
        }
    }

    private function validateUserForeignKeys(): void
    {
        foreach (Schema::getForeignKeys('users') as $foreignKey) {
            $localColumns = $foreignKey['columns'] ?? [];
            $foreignTable = $foreignKey['foreign_table'] ?? null;
            $foreignColumns = $foreignKey['foreign_columns'] ?? [];

            if (! is_string($foreignTable) || $localColumns === [] || count($localColumns) !== count($foreignColumns)
                || ! Schema::hasTable($foreignTable)) {
                throw new RuntimeException('La tabla users contiene una clave foránea incompleta o con destino inexistente.');
            }

            $localDefinitions = $this->columns('users');
            $foreignDefinitions = $this->columns($foreignTable);

            foreach ($localColumns as $index => $localColumn) {
                $foreignColumn = $foreignColumns[$index];

                if (! isset($localDefinitions[$localColumn], $foreignDefinitions[$foreignColumn])
                    || $this->normalizedType($localDefinitions[$localColumn]) !== $this->normalizedType($foreignDefinitions[$foreignColumn])) {
                    throw new RuntimeException('La tabla users contiene una clave foránea con tipos incompatibles.');
                }
            }

            $targetIndexes = Schema::getIndexes($foreignTable);
            $isIndexed = collect($targetIndexes)->contains(
                fn (array $index): bool => (($index['primary'] ?? false) === true || ($index['unique'] ?? false) === true)
                    && ($index['columns'] ?? []) === $foreignColumns,
            );

            if (! $isIndexed) {
                throw new RuntimeException('Una clave foránea de users apunta a columnas que no tienen índice único.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    private function normalizedType(array $column): string
    {
        $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        $unsigned = str_contains(strtolower((string) ($column['type'] ?? '')), 'unsigned');

        return $type.($unsigned ? ':unsigned' : ':signed');
    }

    private function assertInnoDbWhenMySql(string $table): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $engine = DB::selectOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        )?->ENGINE;

        if (strtolower((string) $engine) !== 'innodb') {
            throw new RuntimeException('La tabla ['.$table.'] debe usar InnoDB para admitir las relaciones de los flujos SMS.');
        }
    }
};
