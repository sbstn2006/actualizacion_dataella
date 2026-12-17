<?php

use Database\Migrations\Support\MigrationSafety;
use Database\Migrations\Support\MigrationSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';
require_once __DIR__.'/Support/MigrationSchema.php';

return new class extends Migration
{
    public function up(): void
    {
        MigrationSchema::createOrValidate('projects', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_configuration_id')->constrained()->restrictOnDelete();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->enum('status', ['planning', 'in_progress', 'review', 'completed', 'cancelled'])
                ->default('planning');
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            $table->date('starts_at')->nullable();
            $table->date('due_at')->nullable();
            $table->unsignedBigInteger('legacy_budget_id')->nullable();
            $table->integer('created_by_user_id')->nullable();
            $table->integer('manager_user_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('created_by_user_id', 'projects_created_by_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('manager_user_id', 'projects_manager_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['company_id', 'status', 'updated_at'], 'projects_company_status_updated_idx');
            $table->index('legacy_budget_id', 'projects_legacy_budget_id_idx');
        });

        MigrationSchema::createOrValidate('project_company_products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_product_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'company_product_id'], 'project_company_products_unique');
        });
    }

    public function down(): void
    {
        foreach (['project_company_products', 'projects'] as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
        }

        Schema::dropIfExists('project_company_products');
        Schema::dropIfExists('projects');
    }
};
