<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['code_hash'])]
class LoginSmsChallenge extends Model
{
    protected $guarded = ['*'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function phoneContact(): BelongsTo
    {
        return $this->belongsTo(UserPhoneContact::class, 'user_phone_contact_id');
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(PhoneVerificationDispatch::class, 'login_sms_challenge_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'user_phone_contact_id' => 'integer',
            'failed_attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'blocked_until' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'invalidated_at' => 'immutable_datetime',
        ];
    }
}
