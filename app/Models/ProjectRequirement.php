<?php

namespace App\Models;

use App\Enums\ProjectPriority;
use App\Enums\ProjectRequirementStatus;
use Database\Factories\ProjectRequirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id',
    'title',
    'description',
    'status',
    'priority',
    'due_at',
    'requested_by_user_id',
    'assigned_to_user_id',
])]
class ProjectRequirement extends Model
{
    /** @use HasFactory<ProjectRequirementFactory> */
    use HasFactory;

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectAttachment::class);
    }

    protected function casts(): array
    {
        return [
            'status' => ProjectRequirementStatus::class,
            'priority' => ProjectPriority::class,
            'due_at' => 'date',
        ];
    }
}
