<?php

namespace App\Services\Otp;

use App\Enums\OtpChallengeStatus;
use App\Exceptions\OtpAccountInactive;
use App\Exceptions\OtpChallengeLocked;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

class OtpChallengeService
{
    private const int CODE_TTL_MINUTES = 15;

    private const int MAX_FAILED_ATTEMPTS = 5;

    private const int LOCK_MINUTES = 60;

    public function issue(User $user): OtpChallengeIssue
    {
        $transactionStartedAt = hrtime(true);
        $codeGenerationDuration = 0.0;
        $persistenceDuration = 0.0;

        $issueChallenge = function () use (
            $user,
            &$codeGenerationDuration,
            &$persistenceDuration,
        ): OtpChallengeIssue {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if (! $lockedUser->isActive()) {
                throw new OtpAccountInactive;
            }

            $challenge = OtpChallenge::query()
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->first();

            $now = now();
            $failedAttempts = $challenge?->failed_attempts ?? 0;

            if ($challenge?->blocked_until?->isFuture()) {
                throw new OtpChallengeLocked;
            }

            if ($challenge?->blocked_until !== null) {
                $failedAttempts = 0;
            }

            $generationStartedAt = hrtime(true);

            do {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $codeHash = $this->codeHash($code);
            } while ($challenge !== null && hash_equals($challenge->code_hash, $codeHash));

            $token = (string) Str::uuid();
            $codeGenerationDuration += (hrtime(true) - $generationStartedAt) / 1_000_000;
            $attributes = [
                'challenge_token' => $token,
                'code_hash' => $codeHash,
                'failed_attempts' => $failedAttempts,
                'expires_at' => $now->addMinutes(self::CODE_TTL_MINUTES),
                'blocked_until' => null,
                'sent_at' => null,
                'consumed_at' => null,
                'invalidated_at' => null,
            ];

            $persistenceStartedAt = hrtime(true);

            if ($challenge === null) {
                OtpChallenge::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    ...$attributes,
                ]);
            } else {
                $challenge->forceFill($attributes)->save();
            }

            $persistenceDuration += (hrtime(true) - $persistenceStartedAt) / 1_000_000;

            return new OtpChallengeIssue($token, $code);
        };

        try {
            $challengeIssue = DB::transaction($issueChallenge, attempts: 3);
        } catch (OtpAccountInactive|OtpChallengeLocked $exception) {
            Log::warning('otp.challenge.issue_failed', [
                'failure_type' => 'challenge_rejected',
                'duration_ms' => round((hrtime(true) - $transactionStartedAt) / 1_000_000, 2),
            ]);

            throw $exception;
        } catch (Throwable) {
            $duration = round((hrtime(true) - $transactionStartedAt) / 1_000_000, 2);

            Log::error('otp.challenge.issue_failed', [
                'failure_type' => 'unexpected',
                'duration_ms' => $duration,
                'code_generation_duration_ms' => round($codeGenerationDuration, 2),
                'persistence_duration_ms' => round($persistenceDuration, 2),
            ]);

            // This redacted event is the report; suppress Laravel's unredacted exception report.
            throw new class('OTP challenge issuance failed.') extends RuntimeException implements ShouldntReport {};
        }

        Log::info('otp.challenge.issued', [
            'code_generation_duration_ms' => round($codeGenerationDuration, 2),
            'persistence_duration_ms' => round($persistenceDuration, 2),
            'transaction_duration_ms' => round((hrtime(true) - $transactionStartedAt) / 1_000_000, 2),
        ]);

        return $challengeIssue;
    }

    public function markAccepted(User $user, string $token): bool
    {
        return DB::transaction(function () use ($user, $token): bool {
            User::query()->lockForUpdate()->findOrFail($user->getKey());

            $challenge = OtpChallenge::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($challenge === null || ! hash_equals($challenge->challenge_token, $token)) {
                return false;
            }

            $challenge->forceFill(['sent_at' => now()])->save();

            return true;
        }, attempts: 3);
    }

    public function invalidate(int $userId, string $token): void
    {
        DB::transaction(function () use ($userId, $token): void {
            User::query()->lockForUpdate()->find($userId);

            $challenge = OtpChallenge::query()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($challenge !== null && hash_equals($challenge->challenge_token, $token)) {
                $challenge->forceFill(['invalidated_at' => now()])->save();
            }
        }, attempts: 3);
    }

    public function status(int $userId, string $token): OtpChallengeStatus
    {
        $user = User::query()->find($userId);
        $challenge = OtpChallenge::query()
            ->where('user_id', $userId)
            ->first();

        if ($user === null || $challenge === null || ! hash_equals($challenge->challenge_token, $token)) {
            return OtpChallengeStatus::Unavailable;
        }

        if (! $user->isActive()) {
            return OtpChallengeStatus::Inactive;
        }

        if ($challenge->blocked_until?->isFuture()) {
            return OtpChallengeStatus::Locked;
        }

        if ($challenge->invalidated_at !== null || $challenge->consumed_at !== null || $challenge->sent_at === null) {
            return OtpChallengeStatus::Unavailable;
        }

        if ($challenge->expires_at->isPast() || $challenge->expires_at->equalTo(now())) {
            return OtpChallengeStatus::Expired;
        }

        return OtpChallengeStatus::Ready;
    }

    public function verify(int $userId, string $token, string $code): OtpChallengeStatus
    {
        return DB::transaction(function () use ($userId, $token, $code): OtpChallengeStatus {
            $user = User::query()->lockForUpdate()->find($userId);
            $challenge = OtpChallenge::query()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($user === null || $challenge === null) {
                return OtpChallengeStatus::Unavailable;
            }

            if (! hash_equals($challenge->challenge_token, $token)) {
                return $user->isActive()
                    && $challenge->invalidated_at === null
                    && $challenge->consumed_at === null
                    && $challenge->sent_at !== null
                        ? OtpChallengeStatus::Invalid
                        : OtpChallengeStatus::Unavailable;
            }

            if (! $user->isActive()) {
                $challenge->forceFill(['invalidated_at' => now()])->save();

                return OtpChallengeStatus::Inactive;
            }

            if ($challenge->blocked_until?->isFuture()) {
                return OtpChallengeStatus::Locked;
            }

            if ($challenge->invalidated_at !== null || $challenge->consumed_at !== null || $challenge->sent_at === null) {
                return OtpChallengeStatus::Unavailable;
            }

            if ($challenge->expires_at->isPast() || $challenge->expires_at->equalTo(now())) {
                return OtpChallengeStatus::Expired;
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
