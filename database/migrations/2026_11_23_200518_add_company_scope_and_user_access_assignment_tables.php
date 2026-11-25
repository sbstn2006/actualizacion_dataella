<?php

use Database\Migrations\Support\MigrationSafety;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('company_id')
                ->nullable()
                ->after('identity_type')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->unique(['id', 'company_id'], 'users_id_company_unique');
        });

        Schema::table('module_actions', function (Blueprint $table): void {
            $table->unique(['id', 'module_id'], 'module_actions_id_module_unique');
        });

        Schema::create('user_module_assignments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->integer('user_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->dateTime('confirmed_at');
            $table->integer('granted_by_user_id');
            $table->dateTime('revoked_at')->nullable();
            $table->integer('revoked_by_user_id')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->foreign(['user_id', 'company_id'], 'user_module_assignments_user_company_fk')
                ->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            $table->foreign('granted_by_user_id', 'user_module_assignments_grantor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('revoked_by_user_id', 'user_module_assignments_revoker_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['user_id', 'module_id'], 'user_module_assignments_user_module_unique');
            $table->unique(['id', 'module_id'], 'user_module_assignments_id_module_unique');
            $table->index(['company_id', 'user_id'], 'user_module_assignments_company_user_idx');
        });

        Schema::create('user_action_assignments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_module_assignment_id');
            $table->foreignId('module_action_id');
            $table->foreignId('module_id');
            $table->string('status', 20)->default('active');
            $table->dateTime('confirmed_at');
            $table->integer('granted_by_user_id');
            $table->dateTime('revoked_at')->nullable();
            $table->integer('revoked_by_user_id')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->foreign(
                ['user_module_assignment_id', 'module_id'],
                'user_action_assignments_module_grant_fk',
            )->references(['id', 'module_id'])
                ->on('user_module_assignments')->restrictOnDelete();
            $table->foreign(
                ['module_action_id', 'module_id'],
                'user_action_assignments_action_module_fk',
            )->references(['id', 'module_id'])
                ->on('module_actions')->restrictOnDelete();
            $table->foreign('granted_by_user_id', 'user_action_assignments_grantor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('revoked_by_user_id', 'user_action_assignments_revoker_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['user_module_assignment_id', 'module_action_id'],
                'user_action_assignments_grant_action_unique',
            );
            $table->index(['module_id', 'module_action_id'], 'user_action_assignments_module_action_idx');
        });

        Schema::create('user_access_assignment_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->integer('actor_user_id');
            $table->integer('target_user_id');
            $table->unsignedBigInteger('user_module_assignment_id')->nullable();
            $table->unsignedBigInteger('user_action_assignment_id')->nullable();
            $table->foreignId('module_id')->nullable()->constrained('modules')->restrictOnDelete();
            $table->foreignId('module_action_id')->nullable()->constrained('module_actions')->restrictOnDelete();
            $table->string('action', 32);
            $table->string('result', 20);
            $table->dateTime('occurred_at');
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('actor_user_id', 'user_access_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('target_user_id', 'user_access_events_target_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign(
                'user_module_assignment_id',
                'user_access_events_module_assignment_fk',
            )->references('id')->on('user_module_assignments')->restrictOnDelete();
            $table->foreign(
                'user_action_assignment_id',
                'user_access_events_action_assignment_fk',
            )->references('id')->on('user_action_assignments')->restrictOnDelete();
            $table->index(['company_id', 'created_at'], 'user_access_events_company_created_idx');
            $table->index(['target_user_id', 'created_at'], 'user_access_events_target_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('user_access_assignment_events');
        MigrationSafety::assertTableCanBeDropped('user_action_assignments');
        MigrationSafety::assertTableCanBeDropped('user_module_assignments');

        if (DB::table('users')->whereNotNull('company_id')->exists()) {
            throw new LogicException('No se puede revertir la migración: hay usuarios asociados a empresas.');
        }

        Schema::dropIfExists('user_access_assignment_events');
        Schema::dropIfExists('user_action_assignments');
        Schema::dropIfExists('user_module_assignments');

        Schema::table('module_actions', function (Blueprint $table): void {
            $table->dropUnique('module_actions_id_module_unique');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_id_company_unique');
            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
