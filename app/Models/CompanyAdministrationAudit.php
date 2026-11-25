<?php

namespace App\Models;

use App\Enums\CompanyAccessScope;
use App\Enums\CompanyAdministrationAuditAction;
use App\Enums\CompanyAdministrationAuditResult;
use App\Models\Builders\AppendOnlyAuditBuilder;
use Database\Factories\CompanyAdministrationAuditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseEloquentBuilder(AppendOnlyAuditBuilder::class)]
#[Fillable([
    'actor_user_id',
    'company_id',
    'target_user_id',
    'grant_id',
    'action',
    'scope_type',
    'result',
    'reason',
    'metadata',
])]
class CompanyAdministrationAudit extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<CompanyAdministrationAuditFactory> */
    use HasFactory;

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(DataellaCompanyAccessGrant::class, 'grant_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => CompanyAdministrationAuditAction::class,
            'scope_type' => CompanyAccessScope::class,
            'result' => CompanyAdministrationAuditResult::class,
            'metadata' => 'array',
        ];
    }
}
