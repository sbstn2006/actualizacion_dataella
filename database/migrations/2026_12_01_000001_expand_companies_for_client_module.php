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
        if (Schema::hasTable('companies')) {
            Schema::table('companies', function (Blueprint $table): void {
                if (! Schema::hasColumn('companies', 'nit')) {
                    $table->string('nit', 50)->nullable()->after('name');
                }
                if (! Schema::hasColumn('companies', 'country')) {
                    $table->string('country', 100)->nullable()->after('nit');
                }
                if (! Schema::hasColumn('companies', 'city')) {
                    $table->string('city', 100)->nullable()->after('country');
                }
                if (! Schema::hasColumn('companies', 'address')) {
                    $table->string('address', 255)->nullable()->after('city');
                }
                if (! Schema::hasColumn('companies', 'phone')) {
                    $table->string('phone', 50)->nullable()->after('address');
                }
                if (! Schema::hasColumn('companies', 'website')) {
                    $table->string('website', 255)->nullable()->after('phone');
                }
                if (! Schema::hasColumn('companies', 'prefix')) {
                    $table->string('prefix', 20)->nullable()->after('website');
                }
                if (! Schema::hasColumn('companies', 'notes')) {
                    $table->text('notes')->nullable()->after('prefix');
                }
                if (! Schema::hasColumn('companies', 'commercial_status')) {
                    $table->enum('commercial_status', ['client', 'lead'])
                        ->default('client')
                        ->after('status');
                }
            });

            Schema::table('companies', function (Blueprint $table): void {
                if (Schema::hasColumn('companies', 'nit') && ! Schema::hasIndex('companies', 'companies_nit_idx')) {
                    $table->index('nit', 'companies_nit_idx');
                }
                if (
                    Schema::hasColumn('companies', 'commercial_status')
                    && ! Schema::hasIndex('companies', 'companies_commercial_status_idx')
                ) {
                    $table->index('commercial_status', 'companies_commercial_status_idx');
                }
            });
        }

        MigrationSchema::createOrValidate('company_emails', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('email', 255);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'email'], 'company_emails_company_email_unique');
            $table->index('company_id', 'company_emails_company_idx');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('company_emails') && DB::table('company_emails')->exists()) {
            throw new LogicException('No se puede revertir la migración: la tabla [company_emails] contiene datos.');
        }

        if (Schema::hasTable('company_emails')) {
            MigrationSafety::assertTableCanBeDropped('company_emails');
            Schema::dropIfExists('company_emails');
        }

        if (Schema::hasTable('companies')) {
            Schema::table('companies', function (Blueprint $table): void {
                if (Schema::hasIndex('companies', 'companies_nit_idx')) {
                    $table->dropIndex('companies_nit_idx');
                }
                if (Schema::hasIndex('companies', 'companies_commercial_status_idx')) {
                    $table->dropIndex('companies_commercial_status_idx');
                }

                $columns = [
                    'nit',
                    'country',
                    'city',
                    'address',
                    'phone',
                    'website',
                    'prefix',
                    'notes',
                    'commercial_status',
                ];

                foreach ($columns as $column) {
                    if (Schema::hasColumn('companies', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};