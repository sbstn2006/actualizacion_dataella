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
        Schema::table('company_products', function (Blueprint $table): void {
            $table->unique(['id', 'company_id'], 'company_products_id_company_unique');
        });

        MigrationSchema::createOrValidate('company_contact_products', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id');
            $table->foreignId('company_contact_id');
            $table->foreignId('company_product_id');
            $table->timestamps();

            $table->unique(
                ['company_contact_id', 'company_product_id', 'company_id'],
                'company_contact_products_assignment_unique',
            );
            $table->foreign(['company_contact_id', 'company_id'], 'company_contact_products_contact_company_fk')
                ->references(['id', 'company_id'])
                ->on('company_contacts')
                ->restrictOnDelete();
            $table->foreign(['company_product_id', 'company_id'], 'company_contact_products_product_company_fk')
                ->references(['id', 'company_id'])
                ->on('company_products')
                ->restrictOnDelete();
        });

        MigrationSchema::createOrValidate('company_contact_product_actions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('company_id');
            $table->foreignId('company_contact_id');
            $table->foreignId('company_product_id');
            $table->foreignId('catalog_action_id');
            $table->timestamps();

            $table->unique(
                ['company_contact_id', 'company_product_id', 'catalog_action_id'],
                'company_contact_product_actions_unique',
            );
            $table->foreign(
                ['company_contact_id', 'company_product_id', 'company_id'],
                'company_contact_product_actions_assignment_fk',
            )
                ->references(['company_contact_id', 'company_product_id', 'company_id'])
                ->on('company_contact_products')
                ->restrictOnDelete();
            $table->foreign(['company_product_id', 'catalog_action_id'], 'company_contact_product_actions_action_fk')
                ->references(['company_product_id', 'catalog_action_id'])
                ->on('company_product_catalog_actions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('company_contact_product_actions');
        Schema::dropIfExists('company_contact_product_actions');
        MigrationSafety::assertTableCanBeDropped('company_contact_products');
        Schema::dropIfExists('company_contact_products');

        Schema::table('company_products', function (Blueprint $table): void {
            $table->dropUnique('company_products_id_company_unique');
        });
    }
};
