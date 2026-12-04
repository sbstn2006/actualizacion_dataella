<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name_es', 'name_en', 'name_pt', 'observation'])]
class CatalogAction extends Model
{
    public function companyProducts(): BelongsToMany
    {
        return $this->belongsToMany(CompanyProduct::class, 'company_product_catalog_actions')
            ->withTimestamps();
    }
}
