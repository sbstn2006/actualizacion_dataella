<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['company_id', 'name', 'email', 'phone', 'status'])]
class CompanyContact extends Model
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function companyProducts(): BelongsToMany
    {
        return $this->belongsToMany(CompanyProduct::class, 'company_contact_products')
            ->withPivot('company_id')
            ->withTimestamps();
    }

    public function catalogActions(): BelongsToMany
    {
        return $this->belongsToMany(CatalogAction::class, 'company_contact_product_actions')
            ->withPivot(['company_id', 'company_product_id'])
            ->withTimestamps();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
        ];
    }
}
