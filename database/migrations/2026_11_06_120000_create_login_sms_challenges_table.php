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
        MigrationSchema::createOrValidate('login_sms_challenges', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id');
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreignId('user_phone_contact_id')
                ->constrained('user_phone_contacts')
                ->cascadeOnDelete();
            $table->uuid('challenge_token')->unique('lsc_token_unique');
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('expires_at');
            $table->timestamp('blocked_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'lsc_user_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('login_sms_challenges');
        Schema::dropIfExists('login_sms_challenges');
    }
};
