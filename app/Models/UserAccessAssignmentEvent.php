<?php

namespace App\Models;

use App\Enums\UserAccessAssignmentEventAction;
use App\Models\Builders\AppendOnlyAuditBuilder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[UseEloquentBuilder(AppendOnlyAuditBuilder::class)]
#[Fillable([
    'company_id',
    'actor_user_id',
    'target_user_id',
    'user_module_assignment_id',
    'user_action_assignment_id',
    'module_id',
    'module_action_id',
    'action',
    'result',
    'occurred_at',
    'reason',
    'metadata',
])]
class UserAccessAssignmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Audit records are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Audit records are immutable.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function moduleAction(): BelongsTo
    {
        return $this->belongsTo(ModuleAction::class);
    }

    public function moduleAssignment(): BelongsTo
    {
        return $this->belongsTo(UserModuleAssignment::class);
    }

    public function actionAssignment(): BelongsTo
    {
        return $this->belongsTo(UserActionAssignment::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => UserAccessAssignmentEventAction::class,
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
