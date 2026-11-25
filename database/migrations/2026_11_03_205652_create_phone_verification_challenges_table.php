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
        MigrationSchema::createOrValidate('phone_verification_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_phone_contact_id')
                ->constrained('user_phone_contacts')
                ->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();

            $table->index(
                ['user_phone_contact_id', 'created_at'],
                'phone_challenges_contact_created_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('phone_verification_challenges');
        Schema::dropIfExists('phone_verification_challenges');
    }
};
