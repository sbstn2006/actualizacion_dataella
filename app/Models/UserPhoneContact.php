<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Hidden(['phone_e164', 'phone_fingerprint'])]
class UserPhoneContact extends Model
{
    protected $guarded = ['*'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verificationChallenges(): HasMany
    {
        return $this->hasMany(PhoneVerificationChallenge::class);
    }

    public function loginSmsChallenges(): HasMany
    {
        return $this->hasMany(LoginSmsChallenge::class);
    }

    public function maskedNumber(): string
    {
        return '+57 *** *** **'.substr((string) $this->phone_e164, -2);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phone_e164' => 'encrypted',
            'verified_at' => 'datetime',
            'sms_auth_consent' => 'boolean',
            'consented_at' => 'datetime',
            'sms_auth_revoked_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
