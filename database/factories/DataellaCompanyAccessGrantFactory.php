<?php

namespace Database\Factories;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DataellaCompanyAccessGrant>
 */
class DataellaCompanyAccessGrantFactory extends Factory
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
            'target_company_id' => Company::factory(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now(),
            'expires_at' => null,
            'revoked_at' => null,
            'assigned_by_user_id' => User::factory()->active()->state([
                'identity_type' => IdentityType::DataellaEmployee->value,
            ]),
            'revoked_by_user_id' => null,
            'assignment_reason' => fake()->sentence(),
            'revocation_reason' => null,
        ];
    }
}
