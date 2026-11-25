<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'contract_product_item_id',
    'contract_id',
    'contract_period_id',
    'company_id',
    'module_id',
])]
class ContractProductModuleSnapshot extends Model
{
    public function item(): BelongsTo
    {
        return $this->belongsTo(ContractProductItem::class, 'contract_product_item_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
