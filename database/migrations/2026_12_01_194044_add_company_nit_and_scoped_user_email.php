<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const USER_EMAIL_SCOPE_INDEX = 'users_email_scope_normalized_unique';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'nit')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->string('nit', 15)->nullable();
            });
        }

        $hasUniqueNitIndex = collect(Schema::getIndexes('companies'))
            ->contains(static fn (array $index): bool => ($index['unique'] ?? false)
                && ($index['columns'] ?? []) === ['nit']);

        if (! $hasUniqueNitIndex) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->unique('nit', 'companies_nit_unique');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('email_scope')
                ->virtualAs('COALESCE(company_id, 0)');
            $table->string('email_normalized', 255)
                ->virtualAs('LOWER(email)');
        });

        $globalEmailIndexes = array_values(array_filter(
            Schema::getIndexes('users'),
            static fn (array $index): bool => ($index['unique'] ?? false)
                && ! ($index['primary'] ?? false)
                && ($index['columns'] ?? []) === ['email'],
        ));

        Schema::table('users', function (Blueprint $table) use ($globalEmailIndexes): void {
            foreach ($globalEmailIndexes as $index) {
                $table->dropUnique($index['name']);
            }

            $table->unique(
                ['email_scope', 'email_normalized'],
                self::USER_EMAIL_SCOPE_INDEX,
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $duplicateEmailsExist = DB::table('users')
            ->select('email')
            ->groupBy('email')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateEmailsExist) {
            throw new LogicException(
                'No se puede revertir la migración: hay correos duplicados entre ámbitos. '
                .'Resuélvelos manualmente antes de restaurar la unicidad global.',
            );
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(self::USER_EMAIL_SCOPE_INDEX);
            $table->dropColumn(['email_scope', 'email_normalized']);
            $table->unique('email', 'users_email_unique');
        });

        if (Schema::hasIndex('companies', 'companies_nit_unique')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropUnique('companies_nit_unique');
            });
        }
    }
};
