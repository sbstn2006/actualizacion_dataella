<?php

namespace App\Services\Otp;

use App\Enums\OtpChallengeStatus;
use App\Enums\PhoneVerificationDispatchStatus;
use App\Exceptions\OtpAccountInactive;
use App\Exceptions\OtpChallengeLocked;
use App\Models\LoginSmsChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Auth\AtomicRateLimiter;
use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationUserLock;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;

class LoginSmsChallengeService
{
    private const int CODE_TTL_MINUTES = 5;

    private const int MAX_FAILED_ATTEMPTS = 5;

    private const int LOCK_MINUTES = 60;

    private const int USER_LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private readonly AtomicRateLimiter $rateLimiter,
        private readonly PhoneVerificationDispatchProcessor $dispatchProcessor,
        private readonly PhoneVerificationSender $sender,
        private readonly PhoneVerificationUserLock $userLock,
        private readonly Application $application,
    ) {}

    public function issue(User $user, UserPhoneContact $contact): OtpChallengeIssue
    {
        return $this->userLock->run($user->getKey(), function () use ($user, $contact): OtpChallengeIssue {
            return DB::transaction(function () use ($user, $contact): OtpChallengeIssue {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

                if (! $lockedUser->isActive()) {
                    throw new OtpAccountInactive;
                }

                $lockedContact = UserPhoneContact::query()
                    ->whereKey($contact->getKey())
                    ->where('user_id', $lockedUser->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $lockedContact->verified_at === null
                    || ! $lockedContact->is_active
                    || ! $lockedContact->sms_auth_consent
                    || $lockedContact->sms_auth_revoked_at !== null
                ) {
                    throw new LogicException('El teléfono no está autorizado para autenticación SMS.');
                }

                $existingChallenge = LoginSmsChallenge::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                $now = now();
                $failedAttempts = $existingChallenge?->failed_attempts ?? 0;

                if ($existingChallenge?->blocked_until?->isFuture()) {
                    throw new OtpChallengeLocked;
                }

                if ($existingChallenge?->blocked_until !== null) {
                    $failedAttempts = 0;
                }

                // Invalidate any open prior challenges
                $openChallenges = LoginSmsChallenge::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereNull('consumed_at')
                    ->whereNull('invalidated_at')
                    ->lockForUpdate()
                    ->get();

                foreach ($openChallenges as $open) {
                    $open->forceFill(['invalidated_at' => $now])->save();

                    PhoneVerificationDispatch::query()
                        ->where('login_sms_challenge_id', $open->getKey())
                        ->where('status', PhoneVerificationDispatchStatus::Queued->value)
                        ->update([
                            'status' => PhoneVerificationDispatchStatus::Cancelled->value,
                            'encrypted_code' => null,
                            'cancelled_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                do {
                    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $codeHash = $this->codeHash($code);
                } while ($existingChallenge !== null && hash_equals($existingChallenge->code_hash, $codeHash));

                $token = (string) Str::uuid();

                $challenge = new LoginSmsChallenge;
                $challenge->forceFill([
                    'user_id' => $lockedUser->getKey(),
                    'user_phone_contact_id' => $lockedContact->getKey(),
                    'challenge_token' => $token,
                    'code_hash' => $codeHash,
                    'failed_attempts' => $failedAttempts,
                    'expires_at' => $now->copy()->addMinutes(self::CODE_TTL_MINUTES),
                    'blocked_until' => null,
                    'sent_at' => null,
                    'consumed_at' => null,
                    'invalidated_at' => null,
                ])->save();

                $dispatch = new PhoneVerificationDispatch;
                $dispatch->forceFill([
                    'uuid' => (string) Str::uuid(),
                    'login_sms_challenge_id' => $challenge->getKey(),
                    'phone_verification_challenge_id' => null,
                    'status' => PhoneVerificationDispatchStatus::Queued,
                    'encrypted_code' => $code,
                    'available_at' => $now,
                ])->save();

                if ($this->sender->shouldProcessInline()) {
                    $this->dispatchProcessor->process((int) $dispatch->getKey());
                }

                Log::info('login.sms_challenge.issued', [
                    'user_id' => $lockedUser->getKey(),
                    'dispatch_id' => $dispatch->getKey(),
                ]);

                return new OtpChallengeIssue($token, $code);
            }, attempts: 3);
        }, waitSeconds: self::USER_LOCK_WAIT_SECONDS);
    }

    public function status(int $userId, string $token): OtpChallengeStatus
    {
        $user = User::query()->find($userId);
        $challenge = LoginSmsChallenge::query()
            ->where('user_id', $userId)
            ->where('challenge_token', $token)
            ->first();

        if ($user === null || $challenge === null) {
            return OtpChallengeStatus::Unavailable;
        }

        if (! $user->isActive()) {
            return OtpChallengeStatus::Inactive;
        }

        $contact = UserPhoneContact::query()
            ->whereKey($challenge->user_phone_contact_id)
            ->where('user_id', $userId)
            ->first();

        if (
            $contact === null
            || $contact->verified_at === null
            || ! $contact->is_active
            || ! $contact->sms_auth_consent
            || $contact->sms_auth_revoked_at !== null
        ) {
            return OtpChallengeStatus::Unavailable;
        }

        if ($challenge->blocked_until?->isFuture()) {
            return OtpChallengeStatus::Locked;
        }

        if ($challenge->invalidated_at !== null || $challenge->consumed_at !== null) {
            return OtpChallengeStatus::Unavailable;
        }

        if ($challenge->expires_at->isPast() || $challenge->expires_at->equalTo(now())) {
            return OtpChallengeStatus::Expired;
        }

        if ($challenge->sent_at === null) {
            $dispatchStatus = $challenge->dispatch()->first()?->status;

            if ($dispatchStatus === PhoneVerificationDispatchStatus::Rejected) {
                return OtpChallengeStatus::DeliveryRejected;
            }

            if ($dispatchStatus === PhoneVerificationDispatchStatus::Uncertain) {
                return OtpChallengeStatus::DeliveryUncertain;
            }

            return OtpChallengeStatus::DeliveryPending;
        }

        return OtpChallengeStatus::Ready;
    }

    public function verify(int $userId, string $token, string $code): OtpChallengeStatus
    {
        return $this->userLock->run($userId, function () use ($userId, $token, $code): OtpChallengeStatus {
            return DB::transaction(function () use ($userId, $token, $code): OtpChallengeStatus {
                $user = User::query()->lockForUpdate()->find($userId);
                $challenge = LoginSmsChallenge::query()
                    ->where('user_id', $userId)
                    ->where('challenge_token', $token)
                    ->lockForUpdate()
                    ->first();

                if ($user === null || $challenge === null) {
                    return OtpChallengeStatus::Unavailable;
                }

                if (! $user->isActive()) {
                    $challenge->forceFill(['invalidated_at' => now()])->save();

                    return OtpChallengeStatus::Inactive;
                }

                $contact = UserPhoneContact::query()
                    ->whereKey($challenge->user_phone_contact_id)
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->first();

                if (
                    $contact === null
                    || $contact->verified_at === null
                    || ! $contact->is_active
                    || ! $contact->sms_auth_consent
                    || $contact->sms_auth_revoked_at !== null
                ) {
                    $challenge->forceFill(['invalidated_at' => now()])->save();

                    return OtpChallengeStatus::Unavailable;
                }

                if ($challenge->blocked_until?->isFuture()) {
                    return OtpChallengeStatus::Locked;
                }

                if ($challenge->invalidated_at !== null || $challenge->consumed_at !== null) {
                    return OtpChallengeStatus::Unavailable;
                }

                if ($challenge->expires_at->isPast() || $challenge->expires_at->equalTo(now())) {
                    return OtpChallengeStatus::Expired;
                }

                if ($challenge->sent_at === null) {
                    $dispatchStatus = $challenge->dispatch()->lockForUpdate()->first()?->status;

                    if ($dispatchStatus === PhoneVerificationDispatchStatus::Rejected) {
                        return OtpChallengeStatus::DeliveryRejected;
                    }

                    if ($dispatchStatus !== PhoneVerificationDispatchStatus::Uncertain) {
                        return OtpChallengeStatus::DeliveryPending;
                    }
                }

                if (! hash_equals($challenge->code_hash, $this->codeHash($code))) {
                    $failedAttempts = $challenge->failed_attempts + 1;
                    $attributes = ['failed_attempts' => $failedAttempts];

                    if ($failedAttempts >= self::MAX_FAILED_ATTEMPTS) {
                        $attributes['blocked_until'] = now()->addMinutes(self::LOCK_MINUTES);
                    }

                    $challenge->forceFill($attributes)->save();

                    return $failedAttempts >= self::MAX_FAILED_ATTEMPTS
                        ? OtpChallengeStatus::Locked
                        : OtpChallengeStatus::Invalid;
                }

                $challenge->forceFill([
                    'consumed_at' => now(),
                    'failed_attempts' => 0,
                    'blocked_until' => null,
                ])->save();

                return OtpChallengeStatus::Verified;
            }, attempts: 3);
        }, waitSeconds: self::USER_LOCK_WAIT_SECONDS);
    }

    public function resend(User $user, string $token, string $ipAddress): OtpChallengeIssue
    {
        $userSignature = hash_hmac('sha256', 'user:'.$user->getKey(), (string) config('app.key'));
        $ipSignature = hash_hmac('sha256', $ipAddress, (string) config('app.key'));

        $this->rateLimiter->consume([
            [
                'key' => 'auth:sms-resend:cooldown:'.$userSignature,
                'max_attempts' => 1,
                'decay_seconds' => 60,
            ],
            [
                'key' => 'auth:sms-resend:window:user:'.$userSignature,
                'max_attempts' => 3,
                'decay_seconds' => 900,
            ],
            [
                'key' => 'auth:sms-resend:window:ip:'.$ipSignature,
                'max_attempts' => 10,
                'decay_seconds' => 900,
            ],
        ], 'Espera un minuto antes de solicitar otro código SMS.');

        $contact = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereNotNull('verified_at')
            ->where('is_active', true)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->first();

        if ($contact === null) {
            throw new LogicException('El usuario no tiene un teléfono verificado y autorizado.');
        }

        return $this->issue($user, $contact);
    }

    private function codeHash(string $code): string
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new LogicException('La clave de aplicación no está configurada.');
        }

        return hash_hmac('sha256', $code, $key);
    }
}
