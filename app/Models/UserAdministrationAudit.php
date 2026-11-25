<?php

namespace App\Models;

use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\Builders\AppendOnlyAuditBuilder;
use Database\Factories\UserAdministrationAuditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseEloquentBuilder(AppendOnlyAuditBuilder::class)]
#[Fillable([
    'actor_user_id',
    'actor_identifier',
    'target_user_id',
    'action',
    'previous_role_id',
    'new_role_id',
    'previous_identity_type',
    'new_identity_type',
    'result',
    'reason',
    'metadata',
])]
class UserAdministrationAudit extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<UserAdministrationAuditFactory> */
    use HasFactory;

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function previousRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'previous_role_id');
    }

    public function newRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'new_role_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => UserAdministrationAuditAction::class,
            'result' => UserAdministrationAuditResult::class,
            'metadata' => 'array',
        ];
    }
}
