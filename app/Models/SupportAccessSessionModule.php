<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'support_access_session_id',
    'company_id',
    'module_id',
])]
class SupportAccessSessionModule extends Model
{
    public function session(): BelongsTo
    {
        return $this->belongsTo(SupportAccessSession::class, 'support_access_session_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function actions(): HasMany
    {
        return $this->hasMany(SupportAccessSessionAction::class);
    }
}
