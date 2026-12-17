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
    public function up(): void
    {
        MigrationSchema::createOrValidate('purchase_orders', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('legacy_budget_id')->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('observation', 250)->nullable();
            $table->unsignedBigInteger('status_id')->default(1);
            $table->string('billing_status', 10)->nullable();
            $table->string('invoice_number', 50)->nullable();
            $table->integer('created_by_user_id')->nullable();
            $table->timestamps();

            $table->foreign('created_by_user_id', 'purchase_orders_created_by_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index('legacy_budget_id', 'purchase_orders_legacy_budget_id_idx');
            $table->index(['company_id', 'id'], 'purchase_orders_company_order_idx');
        });

        MigrationSchema::createOrValidate('purchase_order_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->string('product', 160);
            $table->decimal('amount', 15, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 30)->default('Activo');
            $table->string('observation', 250)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['purchase_order_id', 'sort_order'], 'purchase_order_items_order_sort_idx');
        });
    }

    public function down(): void
    {
        foreach (['purchase_order_items', 'purchase_orders'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException("No se puede revertir la migración: la tabla [{$table}] contiene datos.");
            }
        }

        foreach (['purchase_order_items', 'purchase_orders'] as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
            Schema::dropIfExists($table);
        }
    }
};
