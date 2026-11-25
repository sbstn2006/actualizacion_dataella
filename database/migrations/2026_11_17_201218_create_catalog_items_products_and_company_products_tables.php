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
    private const TABLES = ['catalog_items', 'products', 'catalog_item_products', 'company_products'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('catalog_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->string('code', 100)->unique();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        MigrationSchema::createOrValidate('catalog_item_products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('catalog_item_id')->constrained('catalog_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['catalog_item_id', 'product_id'], 'catalog_item_products_unique');
            $table->index('product_id', 'catalog_item_products_product_idx');
        });

        MigrationSchema::createOrValidate('company_products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('custom_name')->nullable();
            $table->longText('configuration')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->index(['company_id', 'product_id'], 'company_products_company_product_idx');
            $table->index('product_id', 'company_products_product_idx');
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
