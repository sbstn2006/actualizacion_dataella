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
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('user_phone_contacts', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->text('phone_e164');
            $table->char('phone_fingerprint', 64);
            $table->timestamp('verified_at')->nullable();
            $table->boolean('sms_auth_consent')->default(false);
            $table->timestamp('consented_at')->nullable();
            $table->string('consent_version', 40)->nullable();
            $table->timestamp('sms_auth_revoked_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(
                ['user_id', 'phone_fingerprint'],
                'user_phone_contacts_owner_fingerprint_unique',
            );
            $table->index(['user_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('user_phone_contacts');
        Schema::dropIfExists('user_phone_contacts');
    }
};
