<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\CompanyGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'status'])]
class CompanyGroup extends Model
{
    /** @use HasFactory<CompanyGroupFactory> */
    use HasFactory;

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_group_members')
            ->withTimestamps();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }
}
