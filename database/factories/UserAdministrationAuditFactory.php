<?php

namespace Database\Factories;

use App\Enums\IdentityType;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserAdministrationAudit>
 */
class UserAdministrationAuditFactory extends Factory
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
            'actor_identifier' => null,
            'target_user_id' => User::factory(),
            'action' => UserAdministrationAuditAction::RoleAssigned->value,
            'previous_role_id' => null,
            'new_role_id' => null,
            'previous_identity_type' => null,
            'new_identity_type' => null,
            'result' => UserAdministrationAuditResult::Succeeded->value,
            'reason' => fake()->sentence(),
            'metadata' => null,
        ];
    }
}
