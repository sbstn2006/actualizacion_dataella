<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\CompanyGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyGroup>
 */
class CompanyGroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Group',
            'status' => RecordStatus::Active->value,
        ];
    }
}
