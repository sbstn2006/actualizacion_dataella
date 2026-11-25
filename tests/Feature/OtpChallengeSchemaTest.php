<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class OtpChallengeSchemaTest extends TestCase
{
    public function test_user_primary_key_and_otp_foreign_key_use_compatible_signed_mysql_integers(): void
    {
        $definitions = [];
        Schema::shouldReceive('hasTable')->with('users')->once()->andReturn(false);
        Schema::shouldReceive('hasTable')->with('password_reset_tokens')->once()->andReturn(false);
        Schema::shouldReceive('hasTable')->with('sessions')->once()->andReturn(false);
        Schema::shouldReceive('hasTable')->with('otp_challenges')->once()->andReturn(false);
        Schema::shouldReceive('create')->andReturnUsing(
            function (string $table, Closure $callback) use (&$definitions): void {
                $definitions[$table] = $callback;
            },
        );

        $usersMigration = require database_path('migrations/0001_01_01_000000_create_users_table.php');
        $usersMigration->up();

        $otpMigration = require database_path('migrations/2026_10_29_195200_create_otp_challenges_table.php');
        $otpMigration->up();

        $connection = DB::connection();
        $originalGrammar = $connection->getSchemaGrammar();
        $connection->setSchemaGrammar(new MySqlGrammar($connection));

        try {
            $sql = [];

            foreach (['users', 'otp_challenges', 'sessions'] as $table) {
                $blueprint = new Blueprint($connection, $table);
                $blueprint->create();
                $definitions[$table]($blueprint);
                $sql[$table] = implode(' ', $blueprint->toSql());
            }
        } finally {
            $connection->setSchemaGrammar($originalGrammar);
        }

        $this->assertMatchesRegularExpression('/`id` int not null auto_increment/', strtolower($sql['users']));
        $this->assertStringContainsString('primary key (`id`)', strtolower($sql['users']));
        $this->assertMatchesRegularExpression('/`user_id` int not null/', strtolower($sql['otp_challenges']));
        $this->assertDoesNotMatchRegularExpression('/`user_id` bigint unsigned/', strtolower($sql['otp_challenges']));
        $this->assertMatchesRegularExpression('/`expires_at` datetime not null/', strtolower($sql['otp_challenges']));
        $this->assertDoesNotMatchRegularExpression('/`expires_at` datetime not null default/', strtolower($sql['otp_challenges']));
        $this->assertDoesNotMatchRegularExpression('/`expires_at` datetime not null on update/', strtolower($sql['otp_challenges']));
        $this->assertMatchesRegularExpression('/`user_id` int null/', strtolower($sql['sessions']));
        $this->assertStringContainsString(
            'foreign key (`user_id`) references `users` (`id`) on delete cascade',
            strtolower($sql['otp_challenges']),
        );
    }

    public function test_existing_otp_expiration_column_is_converted_without_a_default_or_auto_update(): void
    {
        $connection = new MySqlConnection(null, '', '', ['driver' => 'mysql']);
        $connection->setSchemaGrammar(new MySqlGrammar($connection));
        $definition = null;

        Schema::shouldReceive('hasTable')->once()->with('otp_challenges')->andReturn(true);
        Schema::shouldReceive('hasColumn')->once()->with('otp_challenges', 'expires_at')->andReturn(true);
        Schema::shouldReceive('getColumns')->once()->with('otp_challenges')->andReturn([
            ['name' => 'expires_at', 'type_name' => 'timestamp'],
        ]);
        Schema::shouldReceive('table')->once()->andReturnUsing(
            function (string $table, Closure $callback) use (&$definition): void {
                $definition = $callback;
            },
        );
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $migration = require database_path('migrations/2026_10_30_000000_convert_otp_expires_at_to_datetime.php');
        $migration->up();

        $blueprint = new Blueprint($connection, 'otp_challenges');
        $this->assertIsCallable($definition);
        $definition($blueprint);
        $sql = strtolower(implode(' ', $blueprint->toSql()));

        $this->assertStringContainsString('modify `expires_at` datetime not null', $sql);
        $this->assertStringNotContainsString('default', $sql);
        $this->assertStringNotContainsString('on update', $sql);
    }

    public function test_corrective_migration_fails_if_otp_table_does_not_exist(): void
    {
        Schema::shouldReceive('hasTable')->once()->with('otp_challenges')->andReturn(false);

        $migration = require database_path('migrations/2026_10_30_000000_convert_otp_expires_at_to_datetime.php');

        $this->expectException(RuntimeException::class);

        $migration->up();
    }
}
