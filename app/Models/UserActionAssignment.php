<?php

namespace App\Models;

use App\Enums\UserAccessAssignmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_module_assignment_id',
    'module_action_id',
    'module_id',
    'company_role_id',
    'status',
    'confirmed_at',
    'granted_by_user_id',
    'revoked_at',
    'revoked_by_user_id',
    'revocation_reason',
])]
class UserActionAssignment extends Model
{
    public function moduleAssignment(): BelongsTo
    {
        return $this->belongsTo(UserModuleAssignment::class, 'user_module_assignment_id');
    }

    public function moduleAction(): BelongsTo
    {
        return $this->belongsTo(ModuleAction::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function companyRole(): BelongsTo
    {
        return $this->belongsTo(CompanyRole::class);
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
