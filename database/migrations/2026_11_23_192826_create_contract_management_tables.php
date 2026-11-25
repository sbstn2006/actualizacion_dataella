<?php

use Database\Migrations\Support\MigrationSafety;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';

return new class extends Migration
{
    private const TABLES = [
        'contracts',
        'contract_periods',
        'contract_period_suspensions',
        'contract_period_events',
        'contract_product_items',
        'contract_product_module_snapshots',
        'contract_product_item_events',
        'contract_module_items',
        'contract_module_item_events',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->unique(['id', 'company_id'], 'contracts_id_company_unique');
            $table->unique(['company_id', 'reference'], 'contracts_company_reference_unique');
        });

        Schema::create('contract_periods', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('company_id');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('draft');
            $table->integer('created_by_user_id');
            $table->timestamps();

            $table->foreign(['contract_id', 'company_id'], 'contract_periods_contract_company_fk')
                ->references(['id', 'company_id'])->on('contracts')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'contract_periods_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['id', 'contract_id', 'company_id'], 'contract_periods_scope_unique');
            $table->index(['contract_id', 'starts_at', 'ends_at'], 'contract_periods_dates_idx');
            $table->index(['company_id', 'status', 'starts_at', 'ends_at'], 'contract_periods_coverage_idx');
        });

        Schema::create('contract_period_suspensions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('company_id');
            $table->dateTime('suspended_at');
            $table->dateTime('resumed_at')->nullable();
            $table->text('reason');
            $table->integer('suspended_by_user_id');
            $table->integer('resumed_by_user_id')->nullable();
            $table->timestamps();

            $table->foreign(
                ['contract_period_id', 'contract_id', 'company_id'],
                'contract_period_suspensions_period_fk',
            )->references(['id', 'contract_id', 'company_id'])
                ->on('contract_periods')->restrictOnDelete();
            $table->foreign('suspended_by_user_id', 'contract_period_suspensions_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('resumed_by_user_id', 'contract_period_suspensions_resumer_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(['contract_period_id', 'resumed_at'], 'contract_period_suspensions_open_idx');
        });

        Schema::create('contract_period_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('company_id');
            $table->integer('actor_user_id');
            $table->string('action', 32);
            $table->dateTime('effective_at');
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(
                ['contract_period_id', 'contract_id', 'company_id'],
                'contract_period_events_period_fk',
            )->references(['id', 'contract_id', 'company_id'])
                ->on('contract_periods')->restrictOnDelete();
            $table->foreign('actor_user_id', 'contract_period_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(['company_id', 'created_at'], 'contract_period_events_company_created_idx');
            $table->index(['contract_period_id', 'effective_at'], 'contract_period_events_effective_idx');
        });

        Schema::create('contract_product_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->integer('created_by_user_id');
            $table->timestamps();

            $table->foreign(['contract_id', 'company_id'], 'contract_product_items_contract_fk')
                ->references(['id', 'company_id'])->on('contracts')->restrictOnDelete();
            $table->foreign(
                ['contract_period_id', 'contract_id', 'company_id'],
                'contract_product_items_period_fk',
            )->references(['id', 'contract_id', 'company_id'])
                ->on('contract_periods')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'contract_product_items_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['id', 'contract_id', 'contract_period_id', 'company_id'],
                'contract_product_items_scope_unique',
            );
            $table->index(['contract_period_id', 'product_id'], 'contract_product_items_period_product_idx');
        });

        Schema::create('contract_product_module_snapshots', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_product_item_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(
                ['contract_product_item_id', 'contract_id', 'contract_period_id', 'company_id'],
                'contract_product_snapshots_item_fk',
            )->references(['id', 'contract_id', 'contract_period_id', 'company_id'])
                ->on('contract_product_items')->restrictOnDelete();
            $table->unique(
                ['contract_product_item_id', 'module_id'],
                'contract_product_snapshots_item_module_unique',
            );
            $table->index(['company_id', 'module_id'], 'contract_product_snapshots_coverage_idx');
        });

        Schema::create('contract_product_item_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_product_item_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('company_id');
            $table->integer('actor_user_id');
            $table->string('action', 32);
            $table->dateTime('effective_at');
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(
                ['contract_product_item_id', 'contract_id', 'contract_period_id', 'company_id'],
                'contract_product_item_events_item_fk',
            )->references(['id', 'contract_id', 'contract_period_id', 'company_id'])
                ->on('contract_product_items')->restrictOnDelete();
            $table->foreign('actor_user_id', 'contract_product_item_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(['contract_product_item_id', 'effective_at'], 'contract_product_item_events_effective_idx');
        });

        Schema::create('contract_module_items', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->integer('created_by_user_id');
            $table->timestamps();

            $table->foreign(['contract_id', 'company_id'], 'contract_module_items_contract_fk')
                ->references(['id', 'company_id'])->on('contracts')->restrictOnDelete();
            $table->foreign(
                ['contract_period_id', 'contract_id', 'company_id'],
                'contract_module_items_period_fk',
            )->references(['id', 'contract_id', 'company_id'])
                ->on('contract_periods')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'contract_module_items_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['id', 'contract_id', 'contract_period_id', 'company_id'],
                'contract_module_items_scope_unique',
            );
            $table->index(['contract_period_id', 'module_id'], 'contract_module_items_period_module_idx');
        });

        Schema::create('contract_module_item_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('contract_module_item_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_period_id');
            $table->unsignedBigInteger('company_id');
            $table->integer('actor_user_id');
            $table->string('action', 32);
            $table->dateTime('effective_at');
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(
                ['contract_module_item_id', 'contract_id', 'contract_period_id', 'company_id'],
                'contract_module_item_events_item_fk',
            )->references(['id', 'contract_id', 'contract_period_id', 'company_id'])
                ->on('contract_module_items')->restrictOnDelete();
            $table->foreign('actor_user_id', 'contract_module_item_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(['contract_module_item_id', 'effective_at'], 'contract_module_item_events_effective_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
            Schema::dropIfExists($table);
        }
    }
};
