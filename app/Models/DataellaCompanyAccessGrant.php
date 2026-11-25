<?php

namespace App\Models;

use App\Enums\CompanyAccessScope;
use Database\Factories\DataellaCompanyAccessGrantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'actor_user_id',
    'target_company_id',
    'scope_type',
    'starts_at',
    'expires_at',
    'revoked_at',
    'assigned_by_user_id',
    'revoked_by_user_id',
    'assignment_reason',
    'revocation_reason',
])]
class DataellaCompanyAccessGrant extends Model
{
    /** @use HasFactory<DataellaCompanyAccessGrantFactory> */
    use HasFactory;

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'target_company_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type' => CompanyAccessScope::class,
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
