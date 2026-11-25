<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\CompanyProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company-specific product instance, not a commercial entitlement.
 */
#[Fillable(['company_id', 'product_id', 'custom_name', 'configuration', 'status'])]
class CompanyProduct extends Model
{
    /** @use HasFactory<CompanyProductFactory> */
    use HasFactory;

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'status' => RecordStatus::class,
        ];
    }
}
