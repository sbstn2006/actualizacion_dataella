<?php

namespace Database\Factories;

use App\Enums\CompanyAdministrationAuditAction;
use App\Enums\CompanyAdministrationAuditResult;
use App\Enums\IdentityType;
use App\Models\Company;
use App\Models\CompanyAdministrationAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyAdministrationAudit>
 */
class CompanyAdministrationAuditFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_user_id' => User::factory()->active()->state([
                'identity_type' => IdentityType::DataellaEmployee->value,
            ]),
            'company_id' => Company::factory(),
            'target_user_id' => null,
            'grant_id' => null,
            'action' => CompanyAdministrationAuditAction::CompanyCreated->value,
            'scope_type' => null,
            'result' => CompanyAdministrationAuditResult::Succeeded->value,
            'reason' => null,
            'metadata' => null,
        ];
    }
}
