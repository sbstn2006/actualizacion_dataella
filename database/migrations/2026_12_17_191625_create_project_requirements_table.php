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
        MigrationSchema::createOrValidate('project_requirements', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->enum('status', ['open', 'in_progress', 'done', 'cancelled'])->default('open');
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            $table->date('due_at')->nullable();
            $table->integer('requested_by_user_id')->nullable();
            $table->integer('assigned_to_user_id')->nullable();
            $table->timestamps();

            $table->foreign('requested_by_user_id', 'project_requirements_requested_by_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_to_user_id', 'project_requirements_assigned_to_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['project_id', 'status'], 'project_requirements_project_status_idx');
            $table->index(['assigned_to_user_id', 'status'], 'project_requirements_assignee_status_idx');
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('project_requirements');
        Schema::dropIfExists('project_requirements');
    }
};
