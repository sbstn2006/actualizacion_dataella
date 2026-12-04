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
        MigrationSchema::createOrValidate('categories', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name_es');
            $table->string('name_en');
            $table->string('name_pt');
            $table->decimal('price', 12, 2);
            $table->text('observation')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('categories');
        Schema::dropIfExists('categories');
    }
};
