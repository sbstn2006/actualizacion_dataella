<?php

use Database\Migrations\Support\MigrationSafety;
use Database\Migrations\Support\MigrationSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

require_once __DIR__.'/Support/MigrationSafety.php';
require_once __DIR__.'/Support/MigrationSchema.php';

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        MigrationSchema::createOrValidate('phone_verification_dispatch_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('phone_verification_dispatch_id')
                ->constrained('phone_verification_dispatches', indexName: 'pvda_dispatch_fk')
                ->cascadeOnDelete();
            $table->uuid('attempt_uuid')->unique('pvda_attempt_uuid_unique');
            $table->unsignedSmallInteger('attempt_number');
            $table->string('outcome', 24)->default('in_flight');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('provider_status', 128)->nullable();
            $table->string('transaction_number', 128)->nullable();
            $table->string('custom_message_id', 128)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->unique(
                ['phone_verification_dispatch_id', 'attempt_number'],
                'pvda_dispatch_number_unique',
            );
            $table->index(['outcome', 'started_at'], 'pvda_outcome_started_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('phone_verification_dispatch_attempts');
        Schema::dropIfExists('phone_verification_dispatch_attempts');
    }
};
