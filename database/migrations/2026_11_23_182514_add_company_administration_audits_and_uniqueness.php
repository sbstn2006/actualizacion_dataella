<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const AUDIT_TABLE = 'company_administration_audits';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->assertNoDuplicateCompanyNames();
        $this->assertNoDuplicateAccessGrants();

        Schema::table('companies', function (Blueprint $table): void {
            $table->unique('name', 'companies_name_unique');
        });

        Schema::table('dataella_company_access_grants', function (Blueprint $table): void {
            $table->unique(
                ['actor_user_id', 'target_company_id', 'scope_type'],
                'dataella_access_grants_current_unique',
            );
        });

        Schema::create(self::AUDIT_TABLE, function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->integer('actor_user_id');
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->integer('target_user_id')->nullable();
            $table->foreign('target_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreignId('grant_id')->nullable()
                ->constrained('dataella_company_access_grants')
                ->restrictOnDelete();
            $table->enum('action', [
                'company_created',
                'company_updated',
                'company_status_changed',
                'company_directory_viewed',
                'company_viewed',
                'access_assigned',
                'access_revoked',
            ]);
            $table->enum('scope_type', ['commercial', 'client_administration'])->nullable();
            $table->enum('result', ['succeeded', 'unchanged', 'denied']);
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'created_at'], 'company_admin_audits_company_created_idx');
            $table->index(['target_user_id', 'created_at'], 'company_admin_audits_target_created_idx');
            $table->index(['actor_user_id', 'created_at'], 'company_admin_audits_actor_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable(self::AUDIT_TABLE)) {
            $rowCount = DB::table(self::AUDIT_TABLE)->count();

            if ($rowCount > 0) {
                throw new RuntimeException(
                    'No se puede revertir la migración: la auditoría empresarial contiene registros históricos.',
                );
            }

            Schema::drop(self::AUDIT_TABLE);
        }

        Schema::table('dataella_company_access_grants', function (Blueprint $table): void {
            $table->dropUnique('dataella_access_grants_current_unique');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique('companies_name_unique');
        });
    }

    private function assertNoDuplicateCompanyNames(): void
    {
        $duplicatesExist = DB::table('companies')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatesExist) {
            throw new RuntimeException(
                'No se puede agregar la unicidad de empresas: primero deben resolverse los nombres duplicados.',
            );
        }
    }

    private function assertNoDuplicateAccessGrants(): void
    {
        $duplicatesExist = DB::table('dataella_company_access_grants')
            ->select(['actor_user_id', 'target_company_id', 'scope_type'])
            ->groupBy(['actor_user_id', 'target_company_id', 'scope_type'])
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatesExist) {
            throw new RuntimeException(
                'No se puede agregar la unicidad de alcances: primero deben consolidarse las asignaciones duplicadas.',
            );
        }
    }
};
