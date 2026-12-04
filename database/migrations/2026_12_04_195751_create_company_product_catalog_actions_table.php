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
        MigrationSchema::createOrValidate('company_product_catalog_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_product_id')->constrained('company_products')->restrictOnDelete();
            $table->foreignId('catalog_action_id')->constrained('catalog_actions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(
                ['company_product_id', 'catalog_action_id'],
                'company_product_catalog_actions_unique',
            );
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('company_product_catalog_actions');
        Schema::dropIfExists('company_product_catalog_actions');
    }
};
