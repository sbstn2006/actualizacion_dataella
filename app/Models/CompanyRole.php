<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'name', 'description', 'status', 'created_by_user_id'])]
class CompanyRole extends Model
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'company_role_products')
            ->withPivot('company_id')
            ->withTimestamps();
    }

    public function moduleActions(): BelongsToMany
    {
        return $this->belongsToMany(ModuleAction::class, 'company_role_module_actions')
            ->withPivot(['company_id', 'module_id'])
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }
}
