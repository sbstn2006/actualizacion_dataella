<?php

namespace App\Models;

use App\Enums\PhoneVerificationDispatchStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['encrypted_code'])]
class PhoneVerificationDispatch extends Model
{
    protected $guarded = ['*'];

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(PhoneVerificationChallenge::class, 'phone_verification_challenge_id');
    }

    public function loginChallenge(): BelongsTo
    {
        return $this->belongsTo(LoginSmsChallenge::class, 'login_sms_challenge_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PhoneVerificationDispatchAttempt::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhoneVerificationDispatchStatus::class,
            'encrypted_code' => 'encrypted',
            'available_at' => 'datetime',
            'claimed_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'uncertain_at' => 'datetime',
            'uncertainty_closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }
}
