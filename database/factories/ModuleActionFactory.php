<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Module;
use App\Models\ModuleAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModuleAction>
 */
class ModuleActionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'module_id' => Module::factory(),
            'name' => fake()->word(),
            'code' => fake()->unique()->slug(),
            'description' => fake()->sentence(),
            'status' => RecordStatus::Active->value,
        ];
    }
}
