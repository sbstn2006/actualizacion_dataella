<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Company;
use App\Models\ProjectConfiguration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectConfiguration>
 */
class ProjectConfigurationFactory extends Factory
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
            'status' => RecordStatus::Active->value,
            'created_by_user_id' => User::factory(),
        ];
    }
}
