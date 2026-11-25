<?php

namespace App\Models;

use App\Enums\ContractEventAction;
use App\Models\Builders\AppendOnlyAuditBuilder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseEloquentBuilder(AppendOnlyAuditBuilder::class)]
#[Fillable([
    'contract_product_item_id',
    'contract_id',
    'contract_period_id',
    'company_id',
    'actor_user_id',
    'action',
    'effective_at',
    'reason',
    'metadata',
])]
class ContractProductItemEvent extends Model
{
    public const UPDATED_AT = null;

    public function item(): BelongsTo
    {
        return $this->belongsTo(ContractProductItem::class, 'contract_product_item_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ContractEventAction::class,
            'effective_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
