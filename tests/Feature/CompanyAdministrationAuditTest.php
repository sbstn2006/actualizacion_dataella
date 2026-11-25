<?php

namespace Tests\Feature;

use App\Models\CompanyAdministrationAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CompanyAdministrationAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_record_cannot_be_updated_or_deleted_through_eloquent(): void
    {
        $audit = CompanyAdministrationAudit::factory()->create();
        $reason = $audit->reason;

        try {
            $audit->update(['reason' => 'tampered']);
            $this->fail('Updating an audit record should throw a LogicException.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        $audit->refresh();
        $this->assertSame($reason, $audit->reason);

        try {
            $audit->delete();
            $this->fail('Deleting an audit record should throw a LogicException.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        $this->assertModelExists($audit);
    }

    public function test_audit_records_cannot_be_updated_or_deleted_through_mass_eloquent_operations(): void
    {
        $audit = CompanyAdministrationAudit::factory()->create();

        try {
            CompanyAdministrationAudit::query()
                ->whereKey($audit->getKey())
                ->update(['reason' => 'tampered']);
            $this->fail('Mass updating audit records should throw a LogicException.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        try {
            CompanyAdministrationAudit::query()
                ->whereKey($audit->getKey())
                ->delete();
            $this->fail('Mass deleting audit records should throw a LogicException.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        $this->assertModelExists($audit);
    }
}
