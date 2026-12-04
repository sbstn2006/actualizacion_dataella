<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\CompanyProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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

    public function catalogActions(): BelongsToMany
    {
        return $this->belongsToMany(CatalogAction::class, 'company_product_catalog_actions')
            ->withTimestamps();
    }

    public function functionalUsers(): BelongsToMany
    {
        return $this->belongsToMany(CompanyContact::class, 'company_contact_products')
            ->withPivot('company_id')
            ->withTimestamps();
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
