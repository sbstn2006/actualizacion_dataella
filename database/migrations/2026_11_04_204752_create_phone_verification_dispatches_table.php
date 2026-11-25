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
        $columns = function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
            $table->foreignId('phone_verification_challenge_id');
            $table->string('status', 24)->default('queued');
            $table->text('encrypted_code')->nullable();
            $table->dateTime('available_at');
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('lease_expires_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->dateTime('uncertain_at')->nullable();
            $table->dateTime('uncertainty_closed_at')->nullable();
            $table->string('uncertainty_closed_by', 128)->nullable();
            $table->string('uncertainty_closure_reference', 128)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->timestamps();
        };
        $expectedSchema = function (Blueprint $table) use ($columns): void {
            $columns($table);
            $table->unique('uuid', 'pvd_uuid_unique');
            $table->unique('phone_verification_challenge_id', 'pvd_challenge_unique');
            $table->index(['status', 'available_at'], 'pvd_status_available_idx');
            $table->index(['status', 'lease_expires_at'], 'pvd_status_lease_idx');
            $table->foreign('phone_verification_challenge_id', 'pvd_challenge_fk')
                ->references('id')
                ->on('phone_verification_challenges')
                ->cascadeOnDelete();
        };

        if (! Schema::hasTable('phone_verification_dispatches')) {
            Schema::create('phone_verification_dispatches', $columns);
        }

        MigrationSchema::assertCompatible(
            'phone_verification_dispatches',
            $expectedSchema,
            allowMissingConstraints: true,
        );

        Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
            if (! Schema::hasIndex('phone_verification_dispatches', ['uuid'], 'unique')) {
                $table->unique('uuid', 'pvd_uuid_unique');
            }

            if (! Schema::hasIndex('phone_verification_dispatches', ['phone_verification_challenge_id'], 'unique')) {
                $table->unique('phone_verification_challenge_id', 'pvd_challenge_unique');
            }

            if (! Schema::hasIndex('phone_verification_dispatches', ['status', 'available_at'])) {
                $table->index(['status', 'available_at'], 'pvd_status_available_idx');
            }

            if (! Schema::hasIndex('phone_verification_dispatches', ['status', 'lease_expires_at'])) {
                $table->index(['status', 'lease_expires_at'], 'pvd_status_lease_idx');
            }
        });

        $challengeForeignKey = collect(Schema::getForeignKeys('phone_verification_dispatches'))
            ->first(fn (array $foreignKey): bool => $foreignKey['columns'] === ['phone_verification_challenge_id']);

        if ($challengeForeignKey !== null) {
            if (
                $challengeForeignKey['foreign_table'] !== 'phone_verification_challenges'
                || $challengeForeignKey['foreign_columns'] !== ['id']
            ) {
                throw new RuntimeException('The existing phone_verification_dispatches challenge foreign key is incompatible.');
            }
        } else {
            Schema::table('phone_verification_dispatches', function (Blueprint $table): void {
                $table->foreign('phone_verification_challenge_id', 'pvd_challenge_fk')
                    ->references('id')
                    ->on('phone_verification_challenges')
                    ->cascadeOnDelete();
            });
        }

        MigrationSchema::assertCompatible('phone_verification_dispatches', $expectedSchema);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        MigrationSafety::assertTableCanBeDropped('phone_verification_dispatches');
        Schema::dropIfExists('phone_verification_dispatches');
    }
};
