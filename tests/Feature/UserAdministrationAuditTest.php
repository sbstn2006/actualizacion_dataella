<?php

namespace Tests\Feature;

use App\Models\UserAdministrationAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class UserAdministrationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_record_cannot_be_updated_through_eloquent_model(): void
    {
        $audit = UserAdministrationAudit::factory()->create();
        $originalReason = $audit->reason;

        $this->assertMutationRejected(fn () => $audit->update(['reason' => 'tampered']));

        $audit->refresh();
        $this->assertDatabaseHas('user_administration_audits', [
            'id' => $audit->getKey(),
            'reason' => $originalReason,
        ]);
    }

    public function test_audit_record_cannot_be_deleted_through_eloquent_model(): void
    {
        $audit = UserAdministrationAudit::factory()->create();

        $this->assertMutationRejected(fn () => $audit->delete());

        $this->assertModelExists($audit);
    }

    public function test_audit_records_cannot_be_updated_through_mass_eloquent_update(): void
    {
        $audit = UserAdministrationAudit::factory()->create();

        $this->assertMutationRejected(
            fn () => UserAdministrationAudit::query()
                ->whereKey($audit->getKey())
                ->update(['reason' => 'tampered']),
        );

        $this->assertDatabaseHas('user_administration_audits', [
            'id' => $audit->getKey(),
            'reason' => $audit->reason,
        ]);
    }

    public function test_audit_records_cannot_be_deleted_through_mass_eloquent_delete(): void
    {
        $audit = UserAdministrationAudit::factory()->create();

        $this->assertMutationRejected(
            fn () => UserAdministrationAudit::query()
                ->whereKey($audit->getKey())
                ->delete(),
        );

        $this->assertModelExists($audit);
    }

    public function test_audit_records_cannot_be_force_deleted_through_eloquent(): void
    {
        $audit = UserAdministrationAudit::factory()->create();

        $this->assertMutationRejected(
            fn () => UserAdministrationAudit::query()
                ->whereKey($audit->getKey())
                ->forceDelete(),
        );

        $this->assertModelExists($audit);
    }

    private function assertMutationRejected(callable $mutation): void
    {
        try {
            $mutation();
        } catch (LogicException $exception) {
            $this->assertSame(
                'Audit records are immutable.',
                $exception->getMessage(),
            );

            return;
        }

        $this->fail('Mutating an audit record should throw a LogicException.');
    }
}
