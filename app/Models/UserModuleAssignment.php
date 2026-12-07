<?php

namespace App\Models;

use App\Enums\UserAccessAssignmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'company_id',
    'company_role_id',
    'module_id',
    'status',
    'confirmed_at',
    'granted_by_user_id',
    'revoked_at',
    'revoked_by_user_id',
    'revocation_reason',
])]
class UserModuleAssignment extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function companyRole(): BelongsTo
    {
        return $this->belongsTo(CompanyRole::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    public function actionAssignments(): HasMany
    {
        return $this->hasMany(UserActionAssignment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(UserAccessAssignmentEvent::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UserAccessAssignmentStatus::class,
            'confirmed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
