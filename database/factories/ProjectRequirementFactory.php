<?php

namespace Database\Factories;

use App\Enums\ProjectPriority;
use App\Enums\ProjectRequirementStatus;
use App\Models\Project;
use App\Models\ProjectRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectRequirement>
 */
class ProjectRequirementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(5),
            'description' => fake()->optional()->paragraph(),
            'status' => ProjectRequirementStatus::Open->value,
            'priority' => ProjectPriority::Normal->value,
            'due_at' => fake()->optional()->date(),
            'requested_by_user_id' => null,
            'assigned_to_user_id' => null,
        ];
    }
}
