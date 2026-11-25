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
        MigrationSchema::createOrValidate('otp_challenges', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->uuid('challenge_token')->unique();
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('expires_at');
            $table->timestamp('blocked_until')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('otp_challenges');
        Schema::dropIfExists('otp_challenges');
    }
};
