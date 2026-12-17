<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'legacy_budget_id' => null,
            'reference' => fake()->optional()->bothify('OC-####'),
            'observation' => null,
            'status_id' => 1,
            'billing_status' => null,
            'invoice_number' => null,
            'created_by_user_id' => User::factory()->active(),
        ];
    }
}
