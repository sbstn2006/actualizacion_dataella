<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'support_access_session_module_id',
    'module_action_id',
    'module_id',
])]
class SupportAccessSessionAction extends Model
{
    public function sessionModule(): BelongsTo
    {
        return $this->belongsTo(SupportAccessSessionModule::class, 'support_access_session_module_id');
    }

    public function moduleAction(): BelongsTo
    {
        return $this->belongsTo(ModuleAction::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }
}
