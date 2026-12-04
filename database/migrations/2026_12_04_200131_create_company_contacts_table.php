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
        MigrationSchema::createOrValidate('company_contacts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['id', 'company_id'], 'company_contacts_id_company_unique');
            $table->index(['company_id', 'name'], 'company_contacts_company_name_idx');
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('company_contacts');
        Schema::dropIfExists('company_contacts');
    }
};
