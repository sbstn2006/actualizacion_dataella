<?php

namespace App\Models;

use Database\Factories\ProjectAttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id',
    'project_requirement_id',
    'uploaded_by_user_id',
    'file_kind',
    'stored_path',
    'original_name',
    'mime_type',
    'size_bytes',
])]
class ProjectAttachment extends Model
{
    /** @use HasFactory<ProjectAttachmentFactory> */
    use HasFactory;

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ProjectRequirement::class, 'project_requirement_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
