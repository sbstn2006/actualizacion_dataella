<?php

use Database\Migrations\Support\MigrationSafety;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSafety.php';

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dataella_company_access_grants', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->integer('actor_user_id');
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('target_company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('scope_type', ['commercial', 'client_administration']);
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->integer('assigned_by_user_id');
            $table->foreign('assigned_by_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->integer('revoked_by_user_id')->nullable();
            $table->foreign('revoked_by_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->text('assignment_reason')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();

            $table->index(['actor_user_id', 'revoked_at'], 'dataella_access_grants_actor_revoked_idx');
            $table->index(['target_company_id', 'scope_type'], 'dataella_access_grants_company_scope_idx');
        });

        Schema::create('user_administration_audits', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->integer('actor_user_id')->nullable();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->string('actor_identifier')->nullable();
            $table->integer('target_user_id');
            $table->foreign('target_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->enum('action', ['role_assigned', 'identity_classified', 'root_bootstrapped']);
            $table->foreignId('previous_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->foreignId('new_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->string('previous_identity_type', 32)->nullable();
            $table->string('new_identity_type', 32)->nullable();
            $table->enum('result', ['succeeded', 'unchanged', 'denied']);
            $table->string('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['target_user_id', 'created_at'], 'user_admin_audits_target_created_idx');
            $table->index(['actor_user_id', 'created_at'], 'user_admin_audits_actor_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('user_administration_audits');
        MigrationSafety::assertTableCanBeDropped('dataella_company_access_grants');

        Schema::dropIfExists('user_administration_audits');
        Schema::dropIfExists('dataella_company_access_grants');
    }
};
