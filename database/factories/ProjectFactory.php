<?php

namespace Database\Factories;

use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Project;
use App\Models\ProjectConfiguration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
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
            'project_configuration_id' => null,
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->paragraph(),
            'status' => ProjectStatus::Planning->value,
            'priority' => ProjectPriority::Normal->value,
            'starts_at' => fake()->optional()->date(),
            'due_at' => fake()->optional()->date(),
            'legacy_budget_id' => null,
            'created_by_user_id' => null,
            'manager_user_id' => null,
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Project $project): void {
            if ($project->project_configuration_id === null) {
                $project->project_configuration_id = ProjectConfiguration::factory()
                    ->create(['company_id' => $project->company_id])
                    ->getKey();
            }
        });
    }
}
