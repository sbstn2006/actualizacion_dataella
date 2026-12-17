<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Database\Factories\ModuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'code', 'description', 'status'])]
class Module extends Model
{
    public const string URL_SHORTENER_DEMO_CODE = 'url-shortener-demo';

    public const string PROJECTS_CODE = 'proyectos-dataella';

    /** @use HasFactory<ModuleFactory> */
    use HasFactory;

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_modules')
            ->withTimestamps();
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ModuleAction::class);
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
