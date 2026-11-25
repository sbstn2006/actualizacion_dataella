<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\SystemPermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemPermission>
 */
class SystemPermissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'code' => fake()->unique()->slug(),
            'description' => fake()->sentence(),
            'status' => RecordStatus::Active->value,
        ];
    }
}
