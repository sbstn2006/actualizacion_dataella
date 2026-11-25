<?php

namespace App\Models;

use App\Enums\ContractPeriodStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'contract_id',
    'company_id',
    'starts_at',
    'ends_at',
    'status',
    'created_by_user_id',
])]
class ContractPeriod extends Model
{
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function suspensions(): HasMany
    {
        return $this->hasMany(ContractPeriodSuspension::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ContractPeriodEvent::class);
    }

    public function productItems(): HasMany
    {
        return $this->hasMany(ContractProductItem::class);
    }

    public function moduleItems(): HasMany
    {
        return $this->hasMany(ContractModuleItem::class);
    }

    public function effectiveStatus(): ContractPeriodStatus
    {
        if (in_array($this->status, [
            ContractPeriodStatus::Active,
            ContractPeriodStatus::Suspended,
        ], true) && $this->ends_at->lessThanOrEqualTo(now())) {
            return ContractPeriodStatus::Expired;
        }

        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => ContractPeriodStatus::class,
        ];
    }
}
