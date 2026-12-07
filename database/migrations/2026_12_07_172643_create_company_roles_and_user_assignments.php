<?php

use Database\Migrations\Support\MigrationSafety;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';

return new class extends Migration
{
    private const TABLES = [
        'company_role_module_actions',
        'company_role_products',
        'company_roles',
    ];

    public function up(): void
    {
        Schema::create('company_roles', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->integer('created_by_user_id');
            $table->timestamps();

            $table->foreign('created_by_user_id', 'company_roles_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['id', 'company_id'], 'company_roles_id_company_unique');
            $table->unique(['company_id', 'name'], 'company_roles_company_name_unique');
            $table->index(['company_id', 'status'], 'company_roles_company_status_idx');
        });

        Schema::create('company_role_products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('company_role_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['company_role_id', 'company_id'], 'company_role_products_role_company_fk')
                ->references(['id', 'company_id'])->on('company_roles')->restrictOnDelete();
            $table->unique(['company_role_id', 'product_id'], 'company_role_products_unique');
            $table->index(['company_id', 'product_id'], 'company_role_products_company_product_idx');
        });

        Schema::create('company_role_module_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('company_role_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->foreignId('module_action_id');
            $table->timestamps();

            $table->foreign(['company_role_id', 'company_id'], 'company_role_actions_role_company_fk')
                ->references(['id', 'company_id'])->on('company_roles')->restrictOnDelete();
            $table->foreign(['module_action_id', 'module_id'], 'company_role_actions_module_action_fk')
                ->references(['id', 'module_id'])->on('module_actions')->restrictOnDelete();
            $table->unique(['company_role_id', 'module_action_id'], 'company_role_actions_unique');
            $table->index(['company_id', 'module_id'], 'company_role_actions_company_module_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_role_id')->nullable()->after('company_id');
            $table->foreign(['company_role_id', 'company_id'], 'users_company_role_company_fk')
                ->references(['id', 'company_id'])->on('company_roles')->restrictOnDelete();
        });

        Schema::table('user_module_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_role_id')->nullable()->after('company_id');
            $table->foreign(['company_role_id', 'company_id'], 'user_module_assignments_role_company_fk')
                ->references(['id', 'company_id'])->on('company_roles')->restrictOnDelete();
        });

        Schema::table('user_action_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_role_id')->nullable()->after('module_id');
            $table->foreign('company_role_id', 'user_action_assignments_company_role_fk')
                ->references('id')->on('company_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException(
                    "No se puede revertir la migración: la tabla [{$table}] contiene datos.",
                );
            }
        }

        foreach ([
            ['user_action_assignments', 'user_action_assignments_company_role_fk', 'company_role_id'],
            ['user_module_assignments', 'user_module_assignments_role_company_fk', 'company_role_id'],
            ['users', 'users_company_role_company_fk', 'company_role_id'],
        ] as [$tableName, $foreignKey, $column]) {
            Schema::table($tableName, function (Blueprint $table) use ($foreignKey, $column): void {
                $table->dropForeign($foreignKey);
                $table->dropColumn($column);
            });
        }

        foreach (self::TABLES as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
            Schema::dropIfExists($table);
        }
    }
};
