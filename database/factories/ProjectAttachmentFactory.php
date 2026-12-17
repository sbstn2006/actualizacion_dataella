<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectAttachment>
 */
class ProjectAttachmentFactory extends Factory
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
            'project_requirement_id' => null,
            'uploaded_by_user_id' => null,
            'file_kind' => 'project',
            'stored_path' => fake()->filePath(),
            'original_name' => fake()->word().'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 0,
        ];
    }
}
