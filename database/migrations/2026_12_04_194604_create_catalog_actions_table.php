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
        MigrationSchema::createOrValidate('catalog_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name_es', 15);
            $table->string('name_en', 15);
            $table->string('name_pt', 15);
            $table->string('observation', 250)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('catalog_actions');
        Schema::dropIfExists('catalog_actions');
    }
};
