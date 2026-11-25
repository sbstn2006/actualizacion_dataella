<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('identity_type', [
                'dataella_employee',
                'company_employee',
                'white_label_end_user',
            ])->nullable()->after('role_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('users')->whereNotNull('identity_type')->exists()) {
            throw new LogicException('No se puede revertir la migración: hay identidades clasificadas.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('identity_type');
        });
    }
};
