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
    private const TABLES = ['modules', 'product_modules', 'module_actions'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('modules', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('product_modules', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['product_id', 'module_id'], 'product_modules_unique');
            $table->index('module_id', 'product_modules_module_idx');
        });

        MigrationSchema::createOrValidate('module_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->string('name');
            $table->string('code', 100);
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['module_id', 'code'], 'module_actions_module_code_unique');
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
