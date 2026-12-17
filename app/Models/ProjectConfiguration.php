<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\ProjectConfigurationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'status', 'created_by_user_id'])]
class ProjectConfiguration extends Model
{
    /** @use HasFactory<ProjectConfigurationFactory> */
    use HasFactory;

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }
}
