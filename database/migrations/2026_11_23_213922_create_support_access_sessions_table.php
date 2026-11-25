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
        Schema::create('support_access_sessions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->integer('support_user_id');
            $table->foreign('support_user_id', 'support_sessions_support_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->integer('target_user_id');
            $table->foreign(['target_user_id', 'company_id'], 'support_sessions_target_company_fk')
                ->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            $table->integer('authorized_by_user_id');
            $table->foreign('authorized_by_user_id', 'support_sessions_authorizer_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->integer('revoked_by_user_id')->nullable();
            $table->foreign('revoked_by_user_id', 'support_sessions_revoker_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->string('ticket_reference', 100);
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('expires_at');
            $table->string('status', 20)->default('active');
            $table->dateTime('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->unique(['id', 'company_id'], 'support_sessions_id_company_unique');
            $table->index(
                ['support_user_id', 'status', 'expires_at'],
                'support_sessions_user_status_exp_idx',
            );
            $table->index(
                ['company_id', 'status', 'expires_at'],
                'support_sessions_company_status_exp_idx',
            );
        });

        Schema::create('support_access_session_modules', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('support_access_session_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(
                ['support_access_session_id', 'company_id'],
                'support_session_modules_session_company_fk',
            )->references(['id', 'company_id'])
                ->on('support_access_sessions')->restrictOnDelete();
            $table->unique(
                ['support_access_session_id', 'module_id'],
                'support_session_modules_session_module_unique',
            );
            $table->unique(
                ['id', 'module_id'],
                'support_session_modules_id_module_unique',
            );
            $table->index(['company_id', 'module_id'], 'support_session_modules_company_module_idx');
        });

        Schema::create('support_access_session_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('support_access_session_module_id');
            $table->foreignId('module_action_id');
            $table->foreignId('module_id');
            $table->timestamps();

            $table->foreign(
                ['support_access_session_module_id', 'module_id'],
                'support_session_actions_scope_module_fk',
            )->references(['id', 'module_id'])
                ->on('support_access_session_modules')->restrictOnDelete();
            $table->foreign(
                ['module_action_id', 'module_id'],
                'support_session_actions_action_module_fk',
            )->references(['id', 'module_id'])
                ->on('module_actions')->restrictOnDelete();
            $table->unique(
                ['support_access_session_module_id', 'module_action_id'],
                'support_session_actions_scope_action_unique',
            );
        });

        Schema::create('support_access_session_events', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('support_access_session_id');
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->integer('actor_user_id');
            $table->foreign('actor_user_id', 'support_session_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->integer('target_user_id');
            $table->foreign(['target_user_id', 'company_id'], 'support_session_events_target_company_fk')
                ->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            $table->foreign(
                ['support_access_session_id', 'company_id'],
                'support_session_events_session_company_fk',
            )->references(['id', 'company_id'])
                ->on('support_access_sessions')->restrictOnDelete();
            $table->foreignId('module_id')->nullable()->constrained('modules')->restrictOnDelete();
            $table->foreignId('module_action_id')->nullable();
            $table->string('action', 32);
            $table->string('result', 20);
            $table->dateTime('occurred_at');
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(
                ['module_action_id', 'module_id'],
                'support_session_events_action_module_fk',
            )->references(['id', 'module_id'])
                ->on('module_actions')->restrictOnDelete();
            $table->index(
                ['support_access_session_id', 'occurred_at'],
                'support_session_events_session_occurred_idx',
            );
            $table->index(['company_id', 'created_at'], 'support_session_events_company_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = [
            'support_access_session_events',
            'support_access_session_actions',
            'support_access_session_modules',
            'support_access_sessions',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException(
                    "No se puede revertir la migración: la tabla [{$table}] conserva historial de soporte.",
                );
            }
        }

        foreach ($tables as $table) {
            MigrationSafety::assertTableCanBeDropped($table);
            Schema::dropIfExists($table);
        }
    }
};
