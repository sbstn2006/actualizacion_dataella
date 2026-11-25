<?php

namespace App\Models;

use App\Enums\SupportAccessSessionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'support_user_id',
    'company_id',
    'target_user_id',
    'authorized_by_user_id',
    'revoked_by_user_id',
    'ticket_reference',
    'reason',
    'starts_at',
    'expires_at',
    'status',
    'revoked_at',
    'revocation_reason',
])]
class SupportAccessSession extends Model
{
    public function supportUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'support_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(SupportAccessSessionModule::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SupportAccessSessionEvent::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SupportAccessSessionStatus::class,
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
