<?php

namespace App\Models;

use App\Enums\PhoneVerificationDispatchAttemptOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PhoneVerificationDispatchAttempt extends Model
{
    protected $guarded = ['*'];

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(PhoneVerificationDispatch::class, 'phone_verification_dispatch_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => PhoneVerificationDispatchAttemptOutcome::class,
            'attempt_number' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
