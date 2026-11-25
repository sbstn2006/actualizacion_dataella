<?php

use Database\Migrations\Support\MigrationSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/MigrationSchema.php';

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $definitions = [
            'cache' => static function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            },
            'cache_locks' => static function (Blueprint $table): void {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            },
        ];

        foreach ($definitions as $table => $definition) {
            if (Schema::hasTable($table)) {
                MigrationSchema::assertCompatible($table, $definition);
            }
        }

        foreach ($definitions as $table => $definition) {
            MigrationSchema::createOrValidate($table, $definition);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
