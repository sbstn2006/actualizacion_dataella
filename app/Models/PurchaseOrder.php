<?php

namespace App\Models;

use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id',
        'legacy_budget_id',
        'reference',
        'observation',
        'status_id',
        'billing_status',
        'invoice_number',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'legacy_budget_id' => 'integer',
            'status_id' => 'integer',
            'created_by_user_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class, 'legacy_budget_id', 'id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
