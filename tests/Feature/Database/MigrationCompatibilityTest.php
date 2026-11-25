<?php

namespace Tests\Feature\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDO;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class MigrationCompatibilityTest extends TestCase
{
    private ?PDO $serverConnection = null;

    private ?string $temporaryDatabase = null;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.connections.mysql');
        $host = strtolower((string) ($connection['host'] ?? ''));
        $database = (string) ($connection['database'] ?? '');

        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || $database !== 'dataella_test'
            || ! empty($connection['url'])) {
            $this->markTestSkipped('La prueba de integración requiere el perfil local dataella_test sin DB_URL.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=utf8mb4',
            $connection['host'],
            $connection['port'] ?? 3306,
        );
        try {
            $this->serverConnection = new PDO(
                $dsn,
                (string) $connection['username'],
                (string) $connection['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (PDOException) {
            $this->markTestSkipped('No hay un servidor MySQL/MariaDB local disponible para la prueba de integración.');
        }

        $temporaryDatabase = 'dataella_mig_'.bin2hex(random_bytes(6));

        try {
            $this->serverConnection->exec(
                'CREATE DATABASE `'.$temporaryDatabase.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            );
        } catch (PDOException) {
            $this->markTestSkipped('El usuario local de pruebas no puede crear una base MariaDB temporal.');
        }

        $this->temporaryDatabase = $temporaryDatabase;

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => $this->temporaryDatabase,
        ]);
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
    }

    protected function tearDown(): void
    {
        DB::purge('mysql');

        if ($this->temporaryDatabase !== null && $this->serverConnection !== null) {
            $this->serverConnection->exec('DROP DATABASE `'.$this->temporaryDatabase.'`');
        }

        parent::tearDown();
    }

    public function test_fresh_install_creates_the_baseline_and_cannot_drop_it_on_rollback(): void
    {
        $migration = $this->migration('0001_01_01_000000_create_users_table.php');

        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertSame('int', $this->columnType('users', 'id'));
        $this->assertSame('int', $this->columnType('sessions', 'user_id'));

        DB::table('users')->insert([
            'idEstado' => 2,
            'name' => 'Fresh user',
            'email' => 'fresh@example.test',
            'password' => str_repeat('x', 60),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $migration->down();
            $this->fail('The baseline migration must reject rollback.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('irreversible', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['email' => 'fresh@example.test']);
        $this->assertTrue(Schema::hasTable('sessions'));
    }

    public function test_compatible_legacy_users_table_and_records_are_preserved_exactly(): void
    {
        $this->createLegacyUsersTable();
        $before = DB::selectOne('SHOW CREATE TABLE users')->{'Create Table'};
        $rowsBefore = $this->userRows();
        $indexesBefore = $this->userIndexes();
        $autoIncrementBefore = $this->userAutoIncrement();

        $this->migration('0001_01_01_000000_create_users_table.php')->up();

        $this->assertSame($before, DB::selectOne('SHOW CREATE TABLE users')->{'Create Table'});
        $this->assertSame($rowsBefore, $this->userRows());
        $this->assertSame($indexesBefore, $this->userIndexes());
        $this->assertSame([
            ['name' => 'email', 'columns' => ['email'], 'unique' => true, 'primary' => false],
            ['name' => 'primary', 'columns' => ['id'], 'unique' => true, 'primary' => true],
            ['name' => 'users_email', 'columns' => ['email'], 'unique' => true, 'primary' => false],
            ['name' => 'users_empresa_fk', 'columns' => ['idEmpresa'], 'unique' => false, 'primary' => false],
            ['name' => 'users_estado_fk', 'columns' => ['idEstado'], 'unique' => false, 'primary' => false],
        ], $this->userIndexDefinitions());
        $this->assertSame(445, $autoIncrementBefore);
        $this->assertSame($autoIncrementBefore, $this->userAutoIncrement());
        $this->assertSame(['engine' => 'innodb', 'collation' => 'utf8mb4_unicode_ci'], $this->userTableOptions());
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertSame([], Schema::getForeignKeys('users'));

        try {
            $this->migration('0001_01_01_000000_create_users_table.php')->down();
            $this->fail('The inherited baseline must reject rollback.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('irreversible', $exception->getMessage());
        }

        $this->assertSame($before, DB::selectOne('SHOW CREATE TABLE users')->{'Create Table'});
        $this->assertSame($rowsBefore, $this->userRows());
        $this->assertSame($indexesBefore, $this->userIndexes());
        $this->assertSame($autoIncrementBefore, $this->userAutoIncrement());
        $this->assertSame(['engine' => 'innodb', 'collation' => 'utf8mb4_unicode_ci'], $this->userTableOptions());
    }

    public function test_incompatible_legacy_users_is_rejected_before_auxiliary_tables_are_created(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->text('email');
        });

        try {
            $this->migration('0001_01_01_000000_create_users_table.php')->up();
            $this->fail('An incompatible users table must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('requeridas', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertFalse(Schema::hasTable('sessions'));
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_incompatible_existing_auxiliary_table_is_rejected_before_other_tables_are_created(): void
    {
        $this->createLegacyUsersTable();
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
        });

        try {
            $this->migration('0001_01_01_000000_create_users_table.php')->up();
            $this->fail('An incompatible sessions table must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('sessions', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertCount(2, $this->userRows());
    }

    public function test_otp_datetime_column_is_left_unchanged(): void
    {
        $this->createOtpTable('dateTime');
        $before = $this->columnType('otp_challenges', 'expires_at');

        $this->migration('2026_10_30_000000_convert_otp_expires_at_to_datetime.php')->up();

        $this->assertSame($before, $this->columnType('otp_challenges', 'expires_at'));
    }

    public function test_otp_timestamp_column_is_converted_to_datetime(): void
    {
        $this->createOtpTable('timestamp');

        $this->migration('2026_10_30_000000_convert_otp_expires_at_to_datetime.php')->up();

        $this->assertSame('datetime', $this->columnType('otp_challenges', 'expires_at'));
    }

    public function test_otp_unexpected_column_type_is_rejected_without_schema_changes(): void
    {
        $this->createOtpTable('string');
        $before = $this->columnType('otp_challenges', 'expires_at');

        try {
            $this->migration('2026_10_30_000000_convert_otp_expires_at_to_datetime.php')->up();
            $this->fail('An unexpected OTP expiration type must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Tipo inesperado', $exception->getMessage());
        }

        $this->assertSame($before, $this->columnType('otp_challenges', 'expires_at'));
    }

    public function test_sms_migrations_run_in_dependency_order_and_exclude_is_active_migration(): void
    {
        $this->runSmsMigrationsBeforeDispatchLoginChange();
        $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();

        $this->assertTrue(Schema::hasTable('user_phone_contacts'));
        $this->assertTrue(Schema::hasTable('phone_verification_challenges'));
        $this->assertTrue(Schema::hasTable('phone_verification_dispatches'));
        $this->assertTrue(Schema::hasTable('phone_verification_dispatch_attempts'));
        $this->assertTrue(Schema::hasTable('login_sms_challenges'));
        $this->assertTrue(Schema::hasColumn('phone_verification_dispatches', 'login_sms_challenge_id'));
        $this->assertFalse(file_exists(database_path('migrations/2026_10_29_182651_add_is_active_to_users_table.php')));
        $this->assertFalse(Schema::hasColumn('users', 'is_active'));
    }

    public function test_sms_migrations_accept_legacy_signed_int_user_keys_without_user_foreign_keys(): void
    {
        $this->createLegacyUsersTable();

        $this->runSmsMigrationsBeforeDispatchLoginChange();
        $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();

        $this->assertSame('int', $this->columnType('users', 'id'));
        $this->assertFalse(str_contains(
            strtolower((string) collect(Schema::getColumns('users'))->firstWhere('name', 'id')['type']),
            'unsigned',
        ));
        $this->assertSame([], Schema::getForeignKeys('users'));

        foreach ([
            'otp_challenges',
            'user_phone_contacts',
            'login_sms_challenges',
        ] as $table) {
            $userId = collect(Schema::getColumns($table))->firstWhere('name', 'user_id');
            $this->assertSame('int', $userId['type_name'], $table);
            $this->assertFalse(str_contains(strtolower($userId['type']), 'unsigned'), $table);
            $this->assertTrue(collect(Schema::getForeignKeys($table))->contains(
                fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['user_id']
                    && ($foreignKey['foreign_table'] ?? null) === 'users'
                    && ($foreignKey['foreign_columns'] ?? []) === ['id']
                    && ($foreignKey['on_delete'] ?? null) === 'cascade',
            ), $table);
        }

        $this->assertCount(2, $this->userRows());
    }

    public function test_artisan_migrate_registers_compatible_tables_left_by_interrupted_migrations(): void
    {
        $migrationFiles = [
            '0001_01_01_000001_create_cache_table.php',
            '0001_01_01_000002_create_jobs_table.php',
            '2026_10_29_195200_create_otp_challenges_table.php',
            '2026_11_03_205651_create_user_phone_contacts_table.php',
            '2026_11_03_205652_create_phone_verification_challenges_table.php',
            '2026_11_04_204752_create_phone_verification_dispatches_table.php',
            '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php',
            '2026_11_06_120000_create_login_sms_challenges_table.php',
        ];

        foreach ($migrationFiles as $migrationFile) {
            $this->resetSchema();
            $this->prepareMigrationPrerequisites($migrationFile);
            $this->assertSame(0, Artisan::call('migrate:install', ['--database' => 'mysql']));

            $this->simulateInterruptedMigrationState($migrationFile);

            $exitCode = $this->runMigrationPath($migrationFile);

            $this->assertSame(0, $exitCode, Artisan::output());
            $this->assertDatabaseHas('migrations', [
                'migration' => pathinfo($migrationFile, PATHINFO_FILENAME),
            ]);

            foreach ($this->tablesCreatedBy($migrationFile) as $table) {
                $this->assertTrue(Schema::hasTable($table), $table);
            }

            if ($migrationFile === '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php') {
                $this->assertDispatchAttemptConstraints();
                $this->assertDatabaseHas('phone_verification_dispatch_attempts', [
                    'attempt_uuid' => '123e4567-e89b-12d3-a456-426614174003',
                    'phone_verification_dispatch_id' => 1,
                    'attempt_number' => 1,
                ]);
            }
        }
    }

    public function test_cache_and_jobs_migrations_resume_after_each_committed_table_creation(): void
    {
        $partialStates = [
            [
                'migration' => '0001_01_01_000001_create_cache_table.php',
                'tables' => ['cache'],
            ],
            [
                'migration' => '0001_01_01_000001_create_cache_table.php',
                'tables' => ['cache', 'cache_locks'],
            ],
            [
                'migration' => '0001_01_01_000002_create_jobs_table.php',
                'tables' => ['jobs'],
            ],
            [
                'migration' => '0001_01_01_000002_create_jobs_table.php',
                'tables' => ['jobs', 'job_batches'],
            ],
            [
                'migration' => '0001_01_01_000002_create_jobs_table.php',
                'tables' => ['jobs', 'job_batches', 'failed_jobs'],
            ],
        ];

        foreach ($partialStates as $partialState) {
            $this->resetSchema();
            $migrationFile = $partialState['migration'];
            $this->assertSame(0, Artisan::call('migrate:install', ['--database' => 'mysql']));

            foreach ($partialState['tables'] as $table) {
                $this->createAuxiliaryTable($table);
                $this->seedAuxiliaryTable($table);
            }

            $exitCode = $this->runMigrationPath($migrationFile);

            $this->assertSame(0, $exitCode, Artisan::output());
            $this->assertDatabaseHas('migrations', [
                'migration' => pathinfo($migrationFile, PATHINFO_FILENAME),
            ]);

            foreach ($this->tablesCreatedBy($migrationFile) as $table) {
                $this->assertTrue(Schema::hasTable($table), $table);
            }

            foreach ($partialState['tables'] as $table) {
                $this->assertAuxiliaryTableDataPreserved($table);
            }
        }
    }

    public function test_artisan_migrate_rejects_incompatible_existing_tables_without_changing_or_registering_them(): void
    {
        $migrationTables = [
            '0001_01_01_000001_create_cache_table.php' => 'cache_locks',
            '0001_01_01_000002_create_jobs_table.php' => 'failed_jobs',
            '2026_10_29_195200_create_otp_challenges_table.php' => 'otp_challenges',
            '2026_11_03_205651_create_user_phone_contacts_table.php' => 'user_phone_contacts',
            '2026_11_03_205652_create_phone_verification_challenges_table.php' => 'phone_verification_challenges',
            '2026_11_04_204752_create_phone_verification_dispatches_table.php' => 'phone_verification_dispatches',
            '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php' => 'phone_verification_dispatch_attempts',
            '2026_11_06_120000_create_login_sms_challenges_table.php' => 'login_sms_challenges',
        ];

        foreach ($migrationTables as $migrationFile => $tableName) {
            $this->resetSchema();
            $this->prepareMigrationPrerequisites($migrationFile);
            $this->assertSame(0, Artisan::call('migrate:install', ['--database' => 'mysql']));
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('incompatible_marker');
            });
            DB::table($tableName)->insert(['incompatible_marker' => 'keep-this-row']);
            $definitionBefore = DB::selectOne('SHOW CREATE TABLE `'.$tableName.'`')->{'Create Table'};
            $rowsBefore = DB::table($tableName)->get()->map(static fn (object $row): array => (array) $row)->all();

            $errorMessage = null;

            try {
                $exitCode = $this->runMigrationPath($migrationFile);
                $commandOutput = Artisan::output();
            } catch (\Throwable $exception) {
                $exitCode = 1;
                $commandOutput = '';
                $errorMessage = $exception->getMessage();
            }

            $this->assertNotSame(0, $exitCode, $errorMessage ?? $commandOutput);
            $this->assertFalse(DB::table('migrations')
                ->where('migration', pathinfo($migrationFile, PATHINFO_FILENAME))
                ->exists());
            $this->assertSame($definitionBefore, DB::selectOne('SHOW CREATE TABLE `'.$tableName.'`')->{'Create Table'});
            $this->assertSame($rowsBefore, DB::table($tableName)->get()->map(static fn (object $row): array => (array) $row)->all());

            if ($migrationFile === '0001_01_01_000001_create_cache_table.php') {
                $this->assertFalse(Schema::hasTable('cache'));
            }

            if ($migrationFile === '0001_01_01_000002_create_jobs_table.php') {
                $this->assertFalse(Schema::hasTable('jobs'));
                $this->assertFalse(Schema::hasTable('job_batches'));
            }
        }
    }

    public function test_existing_sms_tables_reject_incompatible_column_index_and_foreign_key_definitions(): void
    {
        $this->resetSchema();
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_10_29_195200_create_otp_challenges_table.php')->up();
        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->string('code_hash', 64)->change();
        });
        $otpDefinitionBefore = DB::selectOne('SHOW CREATE TABLE `otp_challenges`')->{'Create Table'};
        $otpRowsBefore = DB::table('otp_challenges')->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $this->migration('2026_10_29_195200_create_otp_challenges_table.php')->up();
            $this->fail('A wrong OTP column type must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('code_hash', $exception->getMessage());
        }

        $this->assertSame($otpDefinitionBefore, DB::selectOne('SHOW CREATE TABLE `otp_challenges`')->{'Create Table'});
        $this->assertSame($otpRowsBefore, DB::table('otp_challenges')->get()->map(static fn (object $row): array => (array) $row)->all());

        $this->resetSchema();
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        Schema::table('user_phone_contacts', function (Blueprint $table): void {
            $table->dropUnique('user_phone_contacts_owner_fingerprint_unique');
            $table->index(
                ['user_id', 'phone_fingerprint'],
                'user_phone_contacts_owner_fingerprint_unique',
            );
        });
        $contactsDefinitionBefore = DB::selectOne('SHOW CREATE TABLE `user_phone_contacts`')->{'Create Table'};
        $contactsRowsBefore = DB::table('user_phone_contacts')->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
            $this->fail('A non-unique replacement for a required unique index must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('índices', $exception->getMessage());
        }

        $this->assertSame($contactsDefinitionBefore, DB::selectOne('SHOW CREATE TABLE `user_phone_contacts`')->{'Create Table'});
        $this->assertSame($contactsRowsBefore, DB::table('user_phone_contacts')->get()->map(static fn (object $row): array => (array) $row)->all());

        $this->resetSchema();
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();
        $contactForeignKey = collect(Schema::getForeignKeys('phone_verification_challenges'))
            ->first(fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['user_phone_contact_id']);
        Schema::table('phone_verification_challenges', function (Blueprint $table) use ($contactForeignKey): void {
            $table->dropForeign($contactForeignKey['name']);
            $table->foreign('user_phone_contact_id', $contactForeignKey['name'])
                ->references('id')
                ->on('user_phone_contacts')
                ->restrictOnDelete();
        });
        $challengesDefinitionBefore = DB::selectOne('SHOW CREATE TABLE `phone_verification_challenges`')->{'Create Table'};
        $challengesRowsBefore = DB::table('phone_verification_challenges')->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();
            $this->fail('An incompatible foreign-key delete rule must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('claves foráneas', $exception->getMessage());
        }

        $this->assertSame($challengesDefinitionBefore, DB::selectOne('SHOW CREATE TABLE `phone_verification_challenges`')->{'Create Table'});
        $this->assertSame($challengesRowsBefore, DB::table('phone_verification_challenges')->get()->map(static fn (object $row): array => (array) $row)->all());
    }

    public function test_dispatch_creation_retries_after_injected_failures_between_ddl_statements(): void
    {
        foreach (['add unique', 'add constraint `pvd_challenge_fk`'] as $sqlFragment) {
            $this->resetSchema();
            $this->migration('0001_01_01_000000_create_users_table.php')->up();
            $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
            $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();

            $connection = DB::connection();
            $failureInjected = false;
            $connection->beforeExecuting(function (string $query) use ($sqlFragment, &$failureInjected): void {
                if (! $failureInjected && str_contains(strtolower($query), strtolower($sqlFragment))) {
                    $failureInjected = true;
                    throw new RuntimeException('Controlled DDL failure for retry coverage.');
                }
            });

            try {
                $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
                $this->fail('The selected DDL statement should have been interrupted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Controlled DDL failure for retry coverage.', $exception->getMessage());
            }

            $this->assertTrue($failureInjected);
            $this->assertTrue(Schema::hasTable('phone_verification_dispatches'));

            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();

            $this->assertTrue(collect(Schema::getForeignKeys('phone_verification_dispatches'))
                ->contains(fn (array $foreignKey): bool => ($foreignKey['foreign_table'] ?? null) === 'phone_verification_challenges'
                    && ($foreignKey['on_delete'] ?? null) === 'cascade'));
            $this->assertTrue(collect(Schema::getIndexes('phone_verification_dispatches'))
                ->contains(fn (array $index): bool => ($index['unique'] ?? false) === true
                    && ($index['columns'] ?? []) === ['uuid']));
        }
    }

    public function test_partial_dispatch_creation_refuses_duplicate_or_orphaned_data_without_changing_it(): void
    {
        $this->resetSchema();
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();

        $connection = DB::connection();
        $failureInjected = false;
        $connection->beforeExecuting(function (string $query) use (&$failureInjected): void {
            if (! $failureInjected && str_contains(strtolower($query), 'add unique')) {
                $failureInjected = true;
                throw new RuntimeException('Controlled DDL failure for duplicate-data coverage.');
            }
        });

        try {
            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
            $this->fail('The selected DDL statement should have been interrupted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Controlled DDL failure for duplicate-data coverage.', $exception->getMessage());
        }

        DB::table('phone_verification_dispatches')->insert([
            [
                'uuid' => '123e4567-e89b-12d3-a456-426614174003',
                'phone_verification_challenge_id' => 101,
                'status' => 'queued',
                'available_at' => now(),
            ],
            [
                'uuid' => '123e4567-e89b-12d3-a456-426614174003',
                'phone_verification_challenge_id' => 102,
                'status' => 'queued',
                'available_at' => now(),
            ],
        ]);
        $dispatchDefinitionBefore = DB::selectOne('SHOW CREATE TABLE `phone_verification_dispatches`')->{'Create Table'};
        $dispatchRowsBefore = DB::table('phone_verification_dispatches')->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
            $this->fail('Duplicate values must prevent adding the required unique index.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('datos duplicados', $exception->getMessage());
        }

        $this->assertSame($dispatchDefinitionBefore, DB::selectOne('SHOW CREATE TABLE `phone_verification_dispatches`')->{'Create Table'});
        $this->assertSame($dispatchRowsBefore, DB::table('phone_verification_dispatches')->get()->map(static fn (object $row): array => (array) $row)->all());

        $this->resetSchema();
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();

        $connection = DB::connection();
        $failureInjected = false;
        $connection->beforeExecuting(function (string $query) use (&$failureInjected): void {
            if (! $failureInjected && str_contains(strtolower($query), 'add constraint `pvd_challenge_fk`')) {
                $failureInjected = true;
                throw new RuntimeException('Controlled DDL failure for orphan-data coverage.');
            }
        });

        try {
            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
            $this->fail('The selected DDL statement should have been interrupted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Controlled DDL failure for orphan-data coverage.', $exception->getMessage());
        }

        DB::table('phone_verification_dispatches')->insert([
            'uuid' => '123e4567-e89b-12d3-a456-426614174004',
            'phone_verification_challenge_id' => 999,
            'status' => 'queued',
            'available_at' => now(),
        ]);
        $orphanDefinitionBefore = DB::selectOne('SHOW CREATE TABLE `phone_verification_dispatches`')->{'Create Table'};
        $orphanRowsBefore = DB::table('phone_verification_dispatches')->get()->map(static fn (object $row): array => (array) $row)->all();

        try {
            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
            $this->fail('An orphaned reference must prevent adding the foreign key.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('huérfanos', $exception->getMessage());
        }

        $this->assertSame($orphanDefinitionBefore, DB::selectOne('SHOW CREATE TABLE `phone_verification_dispatches`')->{'Create Table'});
        $this->assertSame($orphanRowsBefore, DB::table('phone_verification_dispatches')->get()->map(static fn (object $row): array => (array) $row)->all());
    }

    public function test_last_sms_migration_retries_after_injected_failures_before_each_ddl_step(): void
    {
        $sqlFragments = [
            'drop foreign key',
            'modify `phone_verification_challenge_id`',
            'add constraint `pvd_challenge_fk`',
            'add `login_sms_challenge_id`',
            'add constraint `pvd_login_challenge_fk`',
            'add unique `pvd_login_challenge_unique`',
        ];

        foreach ($sqlFragments as $sqlFragment) {
            $this->resetSchema();
            $this->runSmsMigrationsBeforeDispatchLoginChange();
            $this->seedDispatchFixture();

            $connection = DB::connection();
            $failureInjected = false;
            $connection->beforeExecuting(function (string $query) use ($sqlFragment, &$failureInjected): void {
                if (! $failureInjected && str_contains(strtolower($query), strtolower($sqlFragment))) {
                    $failureInjected = true;
                    throw new RuntimeException('Controlled DDL failure for retry coverage.');
                }
            });

            try {
                $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();
                $this->fail('The selected DDL statement should have been interrupted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Controlled DDL failure for retry coverage.', $exception->getMessage());
            }

            $this->assertTrue($failureInjected);
            $dispatchBeforeRetry = (array) DB::table('phone_verification_dispatches')->first();

            $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();

            $dispatchAfterRetry = (array) DB::table('phone_verification_dispatches')->first();
            $this->assertSame($dispatchBeforeRetry, array_intersect_key($dispatchAfterRetry, $dispatchBeforeRetry));
            $this->assertNull($dispatchAfterRetry['login_sms_challenge_id']);
            $foreignKeys = Schema::getForeignKeys('phone_verification_dispatches');
            $this->assertTrue(collect($foreignKeys)->contains(
                fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['phone_verification_challenge_id']
                    && ($foreignKey['on_delete'] ?? null) === 'cascade',
            ));

            DB::table('phone_verification_challenges')->where('id', 1)->delete();
            $this->assertDatabaseMissing('phone_verification_dispatches', ['id' => 1]);
        }
    }

    public function test_last_sms_migration_resumes_after_each_partial_ddl_state(): void
    {
        foreach ([
            'profile_foreign_key_dropped',
            'profile_column_nullable',
            'profile_foreign_key_restored',
            'login_column_added',
            'login_foreign_key_added',
            'login_unique_index_added',
        ] as $partialState) {
            $this->resetSchema();
            $this->runSmsMigrationsBeforeDispatchLoginChange();
            $this->applyPartialDispatchChange($partialState);

            $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();

            $this->assertTrue(Schema::hasColumn('phone_verification_dispatches', 'login_sms_challenge_id'), $partialState);
            $this->assertTrue(
                collect(Schema::getForeignKeys('phone_verification_dispatches'))
                    ->contains(fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['login_sms_challenge_id']
                        && ($foreignKey['foreign_table'] ?? null) === 'login_sms_challenges'),
                $partialState,
            );
            $this->assertTrue(
                collect(Schema::getIndexes('phone_verification_dispatches'))
                    ->contains(fn (array $index): bool => ($index['unique'] ?? false) === true
                        && ($index['columns'] ?? []) === ['login_sms_challenge_id']),
                $partialState,
            );
        }
    }

    public function test_last_sms_migration_rejects_a_conflicting_index_before_ddl(): void
    {
        $this->runSmsMigrationsBeforeDispatchLoginChange();
        Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
            $table->unsignedBigInteger('login_sms_challenge_id')->nullable();
            $table->unique('uuid', 'pvd_login_challenge_unique');
        });

        try {
            $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();
            $this->fail('An incompatible existing index must be rejected before altering the profile column.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('índice único equivalente', $exception->getMessage());
        }

        $profileColumn = collect(Schema::getColumns('phone_verification_dispatches'))
            ->firstWhere('name', 'phone_verification_challenge_id');
        $this->assertFalse($profileColumn['nullable']);
        $this->assertFalse(
            collect(Schema::getForeignKeys('phone_verification_dispatches'))
                ->contains(fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['login_sms_challenge_id']),
        );
    }

    public function test_sms_rollbacks_refuse_to_drop_populated_or_referenced_tables(): void
    {
        $this->runSmsMigrationsBeforeDispatchLoginChange();
        $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->up();

        DB::table('users')->insert([
            'idEstado' => 2,
            'name' => 'SMS rollback user',
            'email' => 'rollback@example.test',
            'password' => str_repeat('x', 60),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_phone_contacts')->insert([
            'user_id' => 1,
            'phone_e164' => '+15551234567',
            'phone_fingerprint' => str_repeat('a', 64),
            'sms_auth_consent' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('phone_verification_challenges')->insert([
            'user_phone_contact_id' => 1,
            'status' => 'pending',
            'code_hash' => str_repeat('b', 64),
            'failed_attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('login_sms_challenges')->insert([
            'user_id' => 1,
            'user_phone_contact_id' => 1,
            'challenge_token' => '123e4567-e89b-12d3-a456-426614174000',
            'code_hash' => str_repeat('c', 64),
            'failed_attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('phone_verification_dispatches')->insert([
            'uuid' => '123e4567-e89b-12d3-a456-426614174001',
            'phone_verification_challenge_id' => 1,
            'login_sms_challenge_id' => 1,
            'status' => 'queued',
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $this->migration('2026_11_06_120001_add_login_sms_challenge_id_to_dispatches_table.php')->down();
            $this->fail('A dispatch linked to a login challenge must prevent rollback.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('auditoría 2FA', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('phone_verification_dispatches', 'login_sms_challenge_id'));
        DB::table('login_sms_challenges')->delete();

        try {
            $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->down();
            $this->fail('A populated SMS table must not be dropped.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('contiene', $exception->getMessage());
        }

        $this->assertSame(1, DB::table('user_phone_contacts')->count());

        try {
            $this->migration('2026_11_06_120000_create_login_sms_challenges_table.php')->down();
            $this->fail('A referenced SMS table must not be dropped before its dependent migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('claves foráneas dependientes', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('login_sms_challenges'));
    }

    private function runSmsMigrationsBeforeDispatchLoginChange(): void
    {
        $this->migration('0001_01_01_000000_create_users_table.php')->up();
        $this->migration('2026_10_29_195200_create_otp_challenges_table.php')->up();
        $this->migration('2026_10_30_000000_convert_otp_expires_at_to_datetime.php')->up();
        $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();
        $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
        $this->migration('2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php')->up();
        $this->migration('2026_11_06_120000_create_login_sms_challenges_table.php')->up();
    }

    private function prepareMigrationPrerequisites(string $migrationFile): void
    {
        if (in_array($migrationFile, [
            '0001_01_01_000001_create_cache_table.php',
            '0001_01_01_000002_create_jobs_table.php',
        ], true)) {
            return;
        }

        $this->migration('0001_01_01_000000_create_users_table.php')->up();

        if (in_array($migrationFile, [
            '2026_11_03_205652_create_phone_verification_challenges_table.php',
            '2026_11_04_204752_create_phone_verification_dispatches_table.php',
            '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php',
            '2026_11_06_120000_create_login_sms_challenges_table.php',
        ], true)) {
            $this->migration('2026_11_03_205651_create_user_phone_contacts_table.php')->up();
        }

        if (in_array($migrationFile, [
            '2026_11_04_204752_create_phone_verification_dispatches_table.php',
            '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php',
        ], true)) {
            $this->migration('2026_11_03_205652_create_phone_verification_challenges_table.php')->up();
        }

        if ($migrationFile === '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php') {
            $this->migration('2026_11_04_204752_create_phone_verification_dispatches_table.php')->up();
        }
    }

    private function simulateInterruptedMigrationState(string $migrationFile): void
    {
        if ($migrationFile === '0001_01_01_000001_create_cache_table.php') {
            Schema::create('cache', function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            });

            return;
        }

        if ($migrationFile === '0001_01_01_000002_create_jobs_table.php') {
            Schema::create('jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedSmallInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });

            return;
        }

        $this->migration($migrationFile)->up();

        if ($migrationFile === '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php') {
            $this->seedDispatchFixture();
            DB::table('phone_verification_dispatch_attempts')->insert([
                'phone_verification_dispatch_id' => 1,
                'attempt_uuid' => '123e4567-e89b-12d3-a456-426614174003',
                'attempt_number' => 1,
                'outcome' => 'accepted',
                'started_at' => now(),
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function createAuxiliaryTable(string $tableName): void
    {
        $definitions = [
            'cache' => static function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            },
            'cache_locks' => static function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            },
            'jobs' => static function (Blueprint $table): void {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedSmallInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            },
            'job_batches' => static function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            },
            'failed_jobs' => static function (Blueprint $table): void {
                $table->id();
                $table->string('uuid')->unique();
                $table->string('connection');
                $table->string('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();

                $table->index(['connection', 'queue', 'failed_at']);
            },
        ];

        Schema::create($tableName, $definitions[$tableName]);
    }

    private function seedAuxiliaryTable(string $tableName): void
    {
        match ($tableName) {
            'cache' => DB::table('cache')->insert([
                'key' => 'preserved-cache-key',
                'value' => 'preserved-cache-value',
                'expiration' => 123,
            ]),
            'cache_locks' => DB::table('cache_locks')->insert([
                'key' => 'preserved-lock-key',
                'owner' => 'preserved-owner',
                'expiration' => 123,
            ]),
            'jobs' => DB::table('jobs')->insert([
                'queue' => 'preserved-queue',
                'payload' => '{}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => 1,
                'created_at' => 1,
            ]),
            'job_batches' => DB::table('job_batches')->insert([
                'id' => 'preserved-batch',
                'name' => 'preserved batch',
                'total_jobs' => 1,
                'pending_jobs' => 1,
                'failed_jobs' => 0,
                'failed_job_ids' => '[]',
                'options' => null,
                'cancelled_at' => null,
                'created_at' => 1,
                'finished_at' => null,
            ]),
            'failed_jobs' => DB::table('failed_jobs')->insert([
                'uuid' => '123e4567-e89b-12d3-a456-426614174099',
                'connection' => 'sync',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'preserved failure',
                'failed_at' => now(),
            ]),
        };
    }

    private function assertAuxiliaryTableDataPreserved(string $tableName): void
    {
        $column = match ($tableName) {
            'cache', 'cache_locks' => 'key',
            'jobs', 'failed_jobs' => 'id',
            'job_batches' => 'id',
        };
        $value = match ($tableName) {
            'cache' => 'preserved-cache-key',
            'cache_locks' => 'preserved-lock-key',
            'jobs' => 1,
            'job_batches' => 'preserved-batch',
            'failed_jobs' => 1,
        };

        $this->assertDatabaseHas($tableName, [$column => $value]);
    }

    /**
     * @return list<string>
     */
    private function tablesCreatedBy(string $migrationFile): array
    {
        return match ($migrationFile) {
            '0001_01_01_000001_create_cache_table.php' => ['cache', 'cache_locks'],
            '0001_01_01_000002_create_jobs_table.php' => ['jobs', 'job_batches', 'failed_jobs'],
            default => match ($migrationFile) {
                '2026_10_29_195200_create_otp_challenges_table.php' => ['otp_challenges'],
                '2026_11_03_205651_create_user_phone_contacts_table.php' => ['user_phone_contacts'],
                '2026_11_03_205652_create_phone_verification_challenges_table.php' => ['phone_verification_challenges'],
                '2026_11_04_204752_create_phone_verification_dispatches_table.php' => ['phone_verification_dispatches'],
                '2026_11_04_204753_create_phone_verification_dispatch_attempts_table.php' => ['phone_verification_dispatch_attempts'],
                '2026_11_06_120000_create_login_sms_challenges_table.php' => ['login_sms_challenges'],
            },
        };
    }

    private function assertDispatchAttemptConstraints(): void
    {
        $indexes = Schema::getIndexes('phone_verification_dispatch_attempts');

        foreach ([
            ['columns' => ['attempt_uuid'], 'unique' => true],
            ['columns' => ['phone_verification_dispatch_id', 'attempt_number'], 'unique' => true],
            ['columns' => ['outcome', 'started_at'], 'unique' => false],
        ] as $expectedIndex) {
            $this->assertTrue(collect($indexes)->contains(
                fn (array $index): bool => $index['columns'] === $expectedIndex['columns']
                    && (bool) $index['unique'] === $expectedIndex['unique'],
            ), json_encode($expectedIndex, JSON_THROW_ON_ERROR));
        }

        $this->assertTrue(collect(Schema::getForeignKeys('phone_verification_dispatch_attempts'))->contains(
            fn (array $foreignKey): bool => $foreignKey['columns'] === ['phone_verification_dispatch_id']
                && $foreignKey['foreign_table'] === 'phone_verification_dispatches'
                && $foreignKey['foreign_columns'] === ['id']
                && $foreignKey['on_delete'] === 'cascade',
        ));
    }

    private function runMigrationPath(string $migrationFile): int
    {
        return Artisan::call('migrate', [
            '--database' => 'mysql',
            '--path' => [database_path('migrations/'.$migrationFile)],
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    private function seedDispatchFixture(): void
    {
        DB::table('users')->insert([
            'idEstado' => 1,
            'name' => 'Outbox user',
            'email' => 'outbox@example.test',
            'password' => str_repeat('x', 60),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_phone_contacts')->insert([
            'user_id' => 1,
            'phone_e164' => '+15551234567',
            'phone_fingerprint' => str_repeat('a', 64),
            'sms_auth_consent' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('phone_verification_challenges')->insert([
            'user_phone_contact_id' => 1,
            'status' => 'pending',
            'code_hash' => str_repeat('b', 64),
            'failed_attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('phone_verification_dispatches')->insert([
            'uuid' => '123e4567-e89b-12d3-a456-426614174002',
            'phone_verification_challenge_id' => 1,
            'status' => 'queued',
            'available_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function applyPartialDispatchChange(string $state): void
    {
        if (in_array($state, [
            'profile_foreign_key_dropped',
            'profile_column_nullable',
            'profile_foreign_key_restored',
        ], true)) {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->dropForeign('pvd_challenge_fk');
            });
        }

        if (in_array($state, [
            'profile_column_nullable',
            'profile_foreign_key_restored',
            'login_column_added',
            'login_foreign_key_added',
            'login_unique_index_added',
        ], true)) {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->unsignedBigInteger('phone_verification_challenge_id')->nullable()->change();
            });
        }

        if ($state === 'profile_foreign_key_restored') {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->foreign('phone_verification_challenge_id', 'pvd_challenge_fk')
                    ->references('id')
                    ->on('phone_verification_challenges')
                    ->cascadeOnDelete();
            });
        }

        if (in_array($state, [
            'login_column_added',
            'login_foreign_key_added',
            'login_unique_index_added',
        ], true)) {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->unsignedBigInteger('login_sms_challenge_id')->nullable();
            });
        }

        if (in_array($state, ['login_foreign_key_added', 'login_unique_index_added'], true)) {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->foreign('login_sms_challenge_id', 'pvd_login_challenge_fk')
                    ->references('id')
                    ->on('login_sms_challenges')
                    ->cascadeOnDelete();
            });
        }

        if ($state === 'login_unique_index_added') {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->unique('login_sms_challenge_id', 'pvd_login_challenge_unique');
            });
        }
    }

    private function createLegacyUsersTable(): void
    {
        Schema::create('empresa', function (Blueprint $table): void {
            $table->integer('id')->primary();
        });
        Schema::create('estado', function (Blueprint $table): void {
            $table->integer('id')->primary();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->integer('id', true)->from(445);
            $table->string('name', 255);
            $table->string('surname', 50)->nullable();
            $table->string('phone', 15)->nullable();
            $table->string('email', 50);
            $table->string('password', 255);
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
            $table->integer('idEmpresa');
            $table->integer('idEstado');
            $table->text('description')->nullable();
            $table->string('confirm_code', 255)->nullable();
            $table->primary('id');
            $table->unique('email', 'email');
            $table->unique('email', 'users_email');
            $table->index('idEmpresa', 'users_empresa_FK');
            $table->index('idEstado', 'users_estado_FK');
        });

        DB::table('empresa')->insert(['id' => 3]);
        DB::table('estado')->insert(['id' => 2]);
        DB::table('users')->insert([
            'id' => 7,
            'idEmpresa' => 3,
            'idEstado' => 2,
            'name' => 'Legacy user',
            'surname' => 'Example',
            'email' => 'legacy@example.test',
            'phone' => '+15551234567',
            'password' => str_repeat('x', 60),
            'remember_token' => 'legacy-remember-token',
            'description' => 'Legacy account used to verify exact preservation.',
            'confirm_code' => 'legacy-confirmation',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'id' => 11,
            'idEmpresa' => 3,
            'idEstado' => 1,
            'name' => 'Second legacy user',
            'surname' => null,
            'email' => 'second-legacy@example.test',
            'phone' => null,
            'password' => str_repeat('y', 60),
            'remember_token' => null,
            'description' => null,
            'confirm_code' => null,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
    }

    private function createOtpTable(string $expirationType): void
    {
        Schema::create('otp_challenges', function (Blueprint $table) use ($expirationType): void {
            $table->id();

            if ($expirationType === 'dateTime') {
                $table->dateTime('expires_at');
            } elseif ($expirationType === 'timestamp') {
                $table->timestamp('expires_at');
            } else {
                $table->string('expires_at');
            }
        });
    }

    private function resetSchema(): void
    {
        DB::purge('mysql');
        Schema::disableForeignKeyConstraints();

        foreach ([
            'migrations',
            'phone_verification_dispatch_attempts',
            'phone_verification_dispatches',
            'login_sms_challenges',
            'phone_verification_challenges',
            'user_phone_contacts',
            'otp_challenges',
            'sessions',
            'password_reset_tokens',
            'users',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'failed_jobs',
            'empresa',
            'estado',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::enableForeignKeyConstraints();
    }

    private function columnType(string $table, string $column): string
    {
        return strtolower((string) collect(Schema::getColumns($table))
            ->firstWhere('name', $column)['type_name']);
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function userRows(): array
    {
        return DB::table('users')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $user): array => (array) $user)
            ->all();
    }

    /**
     * @return list<array{name: string, columns: list<string>, unique: bool, primary: bool, type: string}>
     */
    private function userIndexes(): array
    {
        $indexes = collect(Schema::getIndexes('users'))
            ->map(static fn (array $index): array => [
                'name' => strtolower((string) $index['name']),
                'columns' => $index['columns'],
                'unique' => (bool) $index['unique'],
                'primary' => (bool) $index['primary'],
                'type' => strtolower((string) ($index['type'] ?? 'btree')),
            ])
            ->sortBy('name')
            ->values()
            ->all();

        return $indexes;
    }

    /**
     * @return list<array{name: string, columns: list<string>, unique: bool, primary: bool}>
     */
    private function userIndexDefinitions(): array
    {
        return collect($this->userIndexes())
            ->map(static fn (array $index): array => [
                'name' => $index['name'],
                'columns' => $index['columns'],
                'unique' => $index['unique'],
                'primary' => $index['primary'],
            ])
            ->all();
    }

    /**
     * @return array{engine: string, collation: string}
     */
    private function userTableOptions(): array
    {
        $table = DB::selectOne(
            'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['users'],
        );

        return [
            'engine' => strtolower((string) $table->ENGINE),
            'collation' => strtolower((string) $table->TABLE_COLLATION),
        ];
    }

    private function userAutoIncrement(): int
    {
        return (int) DB::selectOne(
            'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['users'],
        )->AUTO_INCREMENT;
    }
}
