<?php

use Database\Migrations\Support\MigrationSafety;
use Database\Migrations\Support\MigrationSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';
require_once __DIR__.'/Support/MigrationSchema.php';

return new class extends Migration
{
    private const TABLES = ['roles', 'system_permissions', 'role_system_permissions'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('roles', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('system_permissions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('role_system_permissions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignId('system_permission_id')->constrained('system_permissions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'system_permission_id'], 'role_system_permissions_unique');
            $table->index('system_permission_id', 'role_system_permissions_permission_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->assertTablesAreEmpty(self::TABLES);

        foreach (array_reverse(self::TABLES) as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
            Schema::dropIfExists($table);
        }
    }

    /**
     * @param  list<string>  $tables
     */
    private function assertTablesAreEmpty(array $tables): void
    {
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException("No se puede revertir la migración: la tabla [{$table}] contiene datos.");
            }
        }
    }
};
