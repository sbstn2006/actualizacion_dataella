<?php

namespace App\Models;

use App\Enums\PhoneVerificationChallengeStatus;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['code_hash'])]
class PhoneVerificationChallenge extends Model
{
    protected $guarded = ['*'];

    public function phoneContact(): BelongsTo
    {
        return $this->belongsTo(UserPhoneContact::class, 'user_phone_contact_id');
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(PhoneVerificationDispatch::class, 'phone_verification_challenge_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhoneVerificationChallengeStatus::class,
            'failed_attempts' => 'integer',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'verified_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }
}
