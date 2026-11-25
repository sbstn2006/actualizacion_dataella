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
    private const TABLES = ['companies', 'company_groups', 'company_group_members'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('companies', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('company_groups', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('company_group_members', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('company_group_id')->constrained('company_groups')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'company_group_id'], 'company_group_members_unique');
            $table->index('company_group_id', 'company_group_members_group_idx');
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
