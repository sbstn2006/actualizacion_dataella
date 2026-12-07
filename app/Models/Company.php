<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'nit',
    'dv',
    'country',
    'city',
    'address',
    'phone',
    'website',
    'prefix',
    'notes',
    'status',
    'commercial_status',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    public function emails(): HasMany
    {
        return $this->hasMany(CompanyEmail::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function companyGroups(): BelongsToMany
    {
        return $this->belongsToMany(CompanyGroup::class, 'company_group_members')
            ->withTimestamps();
    }

    public function companyProducts(): HasMany
    {
        return $this->hasMany(CompanyProduct::class);
    }

    public function functionalUsers(): HasMany
    {
        return $this->hasMany(CompanyContact::class);
    }

    public function customRoles(): HasMany
    {
        return $this->hasMany(CompanyRole::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(DataellaCompanyAccessGrant::class, 'target_company_id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'company_products')
            ->withPivot(['custom_name', 'status'])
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
