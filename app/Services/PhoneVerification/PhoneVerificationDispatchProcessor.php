<?php

namespace App\Services\PhoneVerification;

use App\Enums\PhoneVerificationChallengeStatus;
use App\Enums\PhoneVerificationDispatchAttemptOutcome;
use App\Enums\PhoneVerificationDispatchStatus;
use App\Enums\PhoneVerificationSendOutcome;
use App\Models\LoginSmsChallenge;
use App\Models\PhoneVerificationChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\PhoneVerificationDispatchAttempt;
use App\Models\User;
use App\Models\UserPhoneContact;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class PhoneVerificationDispatchProcessor
{
    private const int CLAIM_LEASE_SECONDS = 120;

    public function __construct(
        private readonly PhoneVerificationSender $sender,
        private readonly PhoneVerificationUserLock $userLock,
    ) {}

    /**
     * @return array{accepted: int, rejected: int, uncertain: int, cancelled: int, expired: int, recovered: int}
     */
    public function processBatch(int $limit): array
    {
        $limit = max(1, min(100, $limit));
        $counts = [
            'accepted' => 0,
            'rejected' => 0,
            'uncertain' => 0,
            'cancelled' => 0,
            'expired' => 0,
            'recovered' => 0,
        ];

        $expiredLeaseIds = PhoneVerificationDispatch::query()
            ->where('status', PhoneVerificationDispatchStatus::Sending->value)
            ->where('lease_expires_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($expiredLeaseIds as $dispatchId) {
            if ($this->recoverExpiredLease((int) $dispatchId)) {
                $counts['recovered']++;
                $counts['uncertain']++;
            }
        }

        $queuedIds = PhoneVerificationDispatch::query()
            ->where('status', PhoneVerificationDispatchStatus::Queued->value)
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($queuedIds as $dispatchId) {
            $status = $this->process((int) $dispatchId);

            if ($status !== null) {
                $counts[$status->value]++;
            } else {
                // Check if the dispatch was expired or cancelled during claim
                $dispatch = PhoneVerificationDispatch::query()->find($dispatchId);
                if ($dispatch !== null) {
                    if ($dispatch->status === PhoneVerificationDispatchStatus::Expired) {
                        $counts['expired']++;
                    } elseif ($dispatch->status === PhoneVerificationDispatchStatus::Cancelled) {
                        $counts['cancelled']++;
                    }
                }
            }
        }

        return $counts;
    }

    public function process(int $dispatchId): ?PhoneVerificationDispatchStatus
    {
        $ids = $this->contextIds($dispatchId);

        if ($ids === null) {
            return null;
        }

        try {
            return $this->userLock->run($ids['user_id'], function () use ($dispatchId): ?PhoneVerificationDispatchStatus {
                $claim = $this->claim($dispatchId);

                if ($claim === null) {
                    return null;
                }

                $status = $this->recheckBeforeSend($claim);

                if ($status !== null) {
                    return $status;
                }

                try {
                    $result = $this->sender->send($claim['phone'], $claim['code']);
                } catch (Throwable) {
                    $result = PhoneVerificationSendResult::uncertain(failureCode: 'unexpected_dispatch_error');
                }

                return $this->complete($claim, $result);
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    public function closeExpiredUncertainty(
        string $dispatchUuid,
        string $operator,
        string $reference,
        bool $confirmNoActiveWorker,
    ): bool {
        $operator = trim($operator);
        $reference = trim($reference);

        if (! $this->isValidAuditValue($operator) || ! $this->isValidAuditValue($reference)) {
            throw new InvalidArgumentException('Operator and reference must be non-empty audit values of at most 128 characters.');
        }

        if (! $confirmNoActiveWorker) {
            return false;
        }

        $dispatchId = PhoneVerificationDispatch::query()
            ->where('uuid', $dispatchUuid)
            ->value('id');

        if ($dispatchId === null) {
            return false;
        }

        $ids = $this->contextIds((int) $dispatchId);

        if ($ids === null) {
            return false;
        }

        try {
            return $this->userLock->run($ids['user_id'], function () use ($dispatchId, $ids, $operator, $reference): bool {
                return DB::transaction(function () use ($dispatchId, $ids, $operator, $reference): bool {
                    $context = $this->lockContext((int) $dispatchId, $ids);

                    if ($context === null) {
                        return false;
                    }

                    [, $challenge, $dispatch, $type] = $context;
                    $now = now();

                    $alreadyVerified = $type === 'profile'
                        ? $challenge->verified_at !== null
                        : $challenge->consumed_at !== null;

                    if (
                        $alreadyVerified
                        || $challenge->expires_at->isFuture()
                        || ! in_array($dispatch->status, [
                            PhoneVerificationDispatchStatus::Uncertain,
                            PhoneVerificationDispatchStatus::Sending,
                        ], true)
                    ) {
                        return false;
                    }

                    $attempt = $dispatch->attempts()
                        ->where('outcome', PhoneVerificationDispatchAttemptOutcome::InFlight->value)
                        ->latest('id')
                        ->lockForUpdate()
                        ->first();

                    if (
                        $dispatch->status === PhoneVerificationDispatchStatus::Sending
                        && (
                            $dispatch->lease_expires_at === null
                            || $dispatch->lease_expires_at->isFuture()
                        )
                    ) {
                        return false;
                    }

                    if ($attempt !== null) {
                        $attempt->forceFill([
                            'outcome' => PhoneVerificationDispatchAttemptOutcome::Uncertain,
                            'failure_code' => $dispatch->status === PhoneVerificationDispatchStatus::Sending
                                ? 'worker_lease_expired'
                                : 'operator_closed_after_expiry',
                            'completed_at' => $now,
                            'duration_ms' => max(0, $attempt->started_at->diffInMilliseconds($now)),
                        ])->save();
                    }

                    if ($type === 'profile') {
                        if ($challenge->status === PhoneVerificationChallengeStatus::Pending) {
                            $challenge->forceFill([
                                'status' => PhoneVerificationChallengeStatus::Expired,
                                'invalidated_at' => $now,
                            ])->save();
                        }
                    } else {
                        if ($challenge->consumed_at === null && $challenge->invalidated_at === null) {
                            $challenge->forceFill([
                                'invalidated_at' => $now,
                            ])->save();
                        }
                    }

                    $dispatch->forceFill([
                        'status' => PhoneVerificationDispatchStatus::UncertainClosed,
                        'encrypted_code' => null,
                        'lease_expires_at' => null,
                        'uncertain_at' => $dispatch->uncertain_at ?? $now,
                        'uncertainty_closed_at' => $now,
                        'uncertainty_closed_by' => $operator,
                        'uncertainty_closure_reference' => $reference,
                    ])->save();

                    return true;
                }, attempts: 3);
            }, waitSeconds: 1);
        } catch (LockTimeoutException) {
            return false;
        }
    }

    /**
     * Return a terminal status when the claimed dispatch is no longer safe to send.
     *
     * @param  array{dispatch_id: int, challenge_id: int, contact_id: int, user_id: int, attempt_id: int, phone: string, code: string, type?: 'profile'|'login'}  $claim
     */
    private function recheckBeforeSend(array $claim): ?PhoneVerificationDispatchStatus
    {
        $ids = [
            'user_id' => $claim['user_id'],
            'contact_id' => $claim['contact_id'],
            'challenge_id' => $claim['challenge_id'],
            'type' => $claim['type'] ?? 'profile',
        ];

        return DB::transaction(function () use ($claim, $ids): ?PhoneVerificationDispatchStatus {
            $context = $this->lockContext($claim['dispatch_id'], $ids);

            if ($context === null) {
                return PhoneVerificationDispatchStatus::Cancelled;
            }

            [$contact, $challenge, $dispatch, $type] = $context;
            $attempt = PhoneVerificationDispatchAttempt::query()
                ->whereKey($claim['attempt_id'])
                ->where('phone_verification_dispatch_id', $dispatch->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $dispatch->status !== PhoneVerificationDispatchStatus::Sending
                || $attempt?->outcome !== PhoneVerificationDispatchAttemptOutcome::InFlight
            ) {
                return $dispatch->status;
            }

            $now = now();
            if ($type === 'login') {
                $isEligible = (int) $contact->user_id === $claim['user_id']
                    && (int) $challenge->user_phone_contact_id === $claim['contact_id']
                    && (int) $dispatch->login_sms_challenge_id === $claim['challenge_id']
                    && $contact->verified_at !== null
                    && $contact->is_active
                    && $contact->sms_auth_consent
                    && $contact->sms_auth_revoked_at === null
                    && hash_equals((string) $contact->phone_e164, $claim['phone'])
                    && $challenge->sent_at === null
                    && $challenge->consumed_at === null
                    && $challenge->invalidated_at === null
                    && $challenge->expires_at->isFuture()
                    && $dispatch->lease_expires_at !== null
                    && $dispatch->lease_expires_at->isFuture()
                    && is_string($dispatch->encrypted_code)
                    && hash_equals($dispatch->encrypted_code, $claim['code']);
            } else {
                $currentChallengeId = PhoneVerificationChallenge::query()
                    ->where('user_phone_contact_id', $contact->getKey())
                    ->max('id');
                $isEligible = (int) $contact->user_id === $claim['user_id']
                    && (int) $challenge->user_phone_contact_id === $claim['contact_id']
                    && (int) $dispatch->phone_verification_challenge_id === $claim['challenge_id']
                    && (int) $currentChallengeId === $claim['challenge_id']
                    && $contact->verified_at === null
                    && ! $contact->is_active
                    && $contact->sms_auth_consent
                    && $contact->sms_auth_revoked_at === null
                    && hash_equals((string) $contact->phone_e164, $claim['phone'])
                    && $challenge->status === PhoneVerificationChallengeStatus::Pending
                    && $challenge->sent_at === null
                    && $challenge->verified_at === null
                    && $challenge->invalidated_at === null
                    && $challenge->expires_at->isFuture()
                    && $dispatch->lease_expires_at !== null
                    && $dispatch->lease_expires_at->isFuture()
                    && is_string($dispatch->encrypted_code)
                    && hash_equals($dispatch->encrypted_code, $claim['code']);
            }

            if ($isEligible) {
                return null;
            }

            $expired = $challenge->expires_at->lessThanOrEqualTo($now);
            $dispatchStatus = $expired
                ? PhoneVerificationDispatchStatus::Expired
                : PhoneVerificationDispatchStatus::Cancelled;
            $attempt->forceFill([
                'outcome' => PhoneVerificationDispatchAttemptOutcome::NotSent,
                'failure_code' => $expired
                    ? 'preflight_challenge_expired'
                    : 'preflight_eligibility_changed',
                'completed_at' => $now,
                'duration_ms' => max(0, $attempt->started_at->diffInMilliseconds($now)),
            ])->save();

            $dispatch->forceFill([
                'status' => $dispatchStatus,
                'encrypted_code' => null,
                'lease_expires_at' => null,
                'expired_at' => $expired ? $now : null,
                'cancelled_at' => $expired ? null : $now,
            ])->save();

            if ($type === 'profile') {
                if ($challenge->status === PhoneVerificationChallengeStatus::Pending) {
                    $challenge->forceFill([
                        'status' => $expired
                            ? PhoneVerificationChallengeStatus::Expired
                            : PhoneVerificationChallengeStatus::Invalidated,
                        'invalidated_at' => $now,
                    ])->save();
                }
            } else {
                if ($challenge->consumed_at === null && $challenge->invalidated_at === null) {
                    $challenge->forceFill(['invalidated_at' => $now])->save();
                }
            }

            return $dispatchStatus;
        }, attempts: 3);
    }

    /**
     * @return array{dispatch_id: int, challenge_id: int, contact_id: int, user_id: int, attempt_id: int, phone: string, code: string, type: 'profile'|'login'}|null
     */
    private function claim(int $dispatchId): ?array
    {
        $ids = $this->contextIds($dispatchId);

        if ($ids === null) {
            return null;
        }

        return DB::transaction(function () use ($dispatchId, $ids): ?array {
            $context = $this->lockContext($dispatchId, $ids);

            if ($context === null) {
                return null;
            }

            [$contact, $challenge, $dispatch, $type] = $context;

            if ($dispatch->status !== PhoneVerificationDispatchStatus::Queued) {
                return null;
            }

            $now = now();
            if ($type === 'login') {
                $isEligible = $contact->verified_at !== null
                    && $contact->is_active
                    && $contact->sms_auth_consent
                    && $contact->sms_auth_revoked_at === null
                    && $challenge->sent_at === null
                    && $challenge->consumed_at === null
                    && $challenge->invalidated_at === null
                    && $challenge->expires_at->isFuture();
            } else {
                $currentChallengeId = PhoneVerificationChallenge::query()
                    ->where('user_phone_contact_id', $contact->getKey())
                    ->max('id');
                $isEligible = (int) $currentChallengeId === (int) $challenge->getKey()
                    && $contact->verified_at === null
                    && $contact->sms_auth_consent
                    && $contact->sms_auth_revoked_at === null
                    && ! $contact->is_active
                    && $challenge->status === PhoneVerificationChallengeStatus::Pending
                    && $challenge->sent_at === null
                    && $challenge->verified_at === null
                    && $challenge->invalidated_at === null
                    && $challenge->expires_at->isFuture();
            }

            if (! $isEligible) {
                $expired = $challenge->expires_at->lessThanOrEqualTo($now);
                $dispatch->forceFill([
                    'status' => $expired
                        ? PhoneVerificationDispatchStatus::Expired
                        : PhoneVerificationDispatchStatus::Cancelled,
                    'encrypted_code' => null,
                    'expired_at' => $expired ? $now : null,
                    'cancelled_at' => $expired ? null : $now,
                ])->save();

                if ($type === 'profile') {
                    if ($expired && $challenge->status === PhoneVerificationChallengeStatus::Pending) {
                        $challenge->forceFill([
                            'status' => PhoneVerificationChallengeStatus::Expired,
                            'invalidated_at' => $now,
                        ])->save();
                    }
                } else {
                    if ($challenge->consumed_at === null && $challenge->invalidated_at === null) {
                        $challenge->forceFill(['invalidated_at' => $now])->save();
                    }
                }

                return null;
            }

            $lastAttemptNumber = $dispatch->attempts()->max('attempt_number') ?? 0;
            $dispatch->forceFill([
                'status' => PhoneVerificationDispatchStatus::Sending,
                'claimed_at' => $now,
                'lease_expires_at' => $now->copy()->addSeconds(self::CLAIM_LEASE_SECONDS),
            ])->save();

            $attempt = new PhoneVerificationDispatchAttempt;
            $attempt->forceFill([
                'phone_verification_dispatch_id' => $dispatch->getKey(),
                'attempt_uuid' => (string) Str::uuid(),
                'attempt_number' => $lastAttemptNumber + 1,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::InFlight,
                'started_at' => $now,
            ])->save();

            return [
                'dispatch_id' => (int) $dispatch->getKey(),
                'challenge_id' => (int) $challenge->getKey(),
                'contact_id' => (int) $contact->getKey(),
                'user_id' => (int) $ids['user_id'],
                'attempt_id' => (int) $attempt->getKey(),
                'phone' => (string) $contact->phone_e164,
                'code' => (string) $dispatch->encrypted_code,
                'type' => $type,
            ];
        }, attempts: 3);
    }

    /**
     * @param  array{dispatch_id: int, challenge_id: int, contact_id: int, user_id: int, attempt_id: int, phone: string, code: string, type?: 'profile'|'login'}  $claim
     */
    private function complete(array $claim, PhoneVerificationSendResult $result): ?PhoneVerificationDispatchStatus
    {
        $ids = [
            'user_id' => $claim['user_id'],
            'contact_id' => $claim['contact_id'],
            'challenge_id' => $claim['challenge_id'],
            'type' => $claim['type'] ?? 'profile',
        ];

        return DB::transaction(function () use ($claim, $result, $ids): ?PhoneVerificationDispatchStatus {
            $context = $this->lockContext($claim['dispatch_id'], $ids);

            if ($context === null) {
                return null;
            }

            [$contact, $challenge, $dispatch, $type] = $context;
            $attempt = PhoneVerificationDispatchAttempt::query()
                ->whereKey($claim['attempt_id'])
                ->where('phone_verification_dispatch_id', $dispatch->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $attempt === null
                || $attempt->outcome !== PhoneVerificationDispatchAttemptOutcome::InFlight
                || $dispatch->status !== PhoneVerificationDispatchStatus::Sending
            ) {
                return null;
            }

            $now = now();
            $outcome = match ($result->outcome) {
                PhoneVerificationSendOutcome::Accepted => PhoneVerificationDispatchAttemptOutcome::Accepted,
                PhoneVerificationSendOutcome::Rejected => PhoneVerificationDispatchAttemptOutcome::Rejected,
                PhoneVerificationSendOutcome::Uncertain => PhoneVerificationDispatchAttemptOutcome::Uncertain,
            };
            $dispatchStatus = match ($result->outcome) {
                PhoneVerificationSendOutcome::Accepted => PhoneVerificationDispatchStatus::Accepted,
                PhoneVerificationSendOutcome::Rejected => PhoneVerificationDispatchStatus::Rejected,
                PhoneVerificationSendOutcome::Uncertain => PhoneVerificationDispatchStatus::Uncertain,
            };

            $attempt->forceFill([
                'outcome' => $outcome,
                'http_status' => $result->httpStatus,
                'provider_status' => $this->safeProviderValue($result->providerStatus),
                'transaction_number' => $this->safeProviderValue($result->transactionNumber),
                'custom_message_id' => $this->safeProviderValue($result->customMessageId),
                'failure_code' => $result->failureCode,
                'completed_at' => $now,
                'duration_ms' => max(0, $attempt->started_at->diffInMilliseconds($now)),
            ])->save();

            $dispatch->forceFill([
                'status' => $dispatchStatus,
                'encrypted_code' => null,
                'lease_expires_at' => null,
                'accepted_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Accepted ? $now : null,
                'rejected_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Rejected ? $now : null,
                'uncertain_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Uncertain ? $now : null,
            ])->save();

            if ($dispatchStatus === PhoneVerificationDispatchStatus::Accepted) {
                if ($type === 'profile') {
                    if (
                        $contact->sms_auth_consent
                        && $contact->sms_auth_revoked_at === null
                        && $challenge->status === PhoneVerificationChallengeStatus::Pending
                        && $challenge->sent_at === null
                        && $challenge->verified_at === null
                        && $challenge->invalidated_at === null
                        && $challenge->expires_at->isFuture()
                    ) {
                        $challenge->forceFill(['sent_at' => $now])->save();
                    }
                } else {
                    if (
                        $contact->sms_auth_consent
                        && $contact->sms_auth_revoked_at === null
                        && $challenge->sent_at === null
                        && $challenge->consumed_at === null
                        && $challenge->invalidated_at === null
                        && $challenge->expires_at->isFuture()
                    ) {
                        $challenge->forceFill(['sent_at' => $now])->save();
                    }
                }
            }

            return $dispatchStatus;
        }, attempts: 3);
    }

    private function recoverExpiredLease(int $dispatchId): bool
    {
        $ids = $this->contextIds($dispatchId);

        if ($ids === null) {
            return false;
        }

        try {
            return $this->userLock->run($ids['user_id'], function () use ($dispatchId, $ids): bool {
                return DB::transaction(function () use ($dispatchId, $ids): bool {
                    $context = $this->lockContext($dispatchId, $ids);

                    if ($context === null) {
                        return false;
                    }

                    [, , $dispatch] = $context;

                    if (
                        $dispatch->status !== PhoneVerificationDispatchStatus::Sending
                        || $dispatch->lease_expires_at === null
                        || $dispatch->lease_expires_at->isFuture()
                    ) {
                        return false;
                    }

                    $now = now();
                    $attempt = $dispatch->attempts()
                        ->where('outcome', PhoneVerificationDispatchAttemptOutcome::InFlight->value)
                        ->latest('id')
                        ->lockForUpdate()
                        ->first();

                    if ($attempt !== null) {
                        $attempt->forceFill([
                            'outcome' => PhoneVerificationDispatchAttemptOutcome::Uncertain,
                            'failure_code' => 'worker_lease_expired',
                            'completed_at' => $now,
                            'duration_ms' => max(0, $attempt->started_at->diffInMilliseconds($now)),
                        ])->save();
                    }

                    $dispatch->forceFill([
                        'status' => PhoneVerificationDispatchStatus::Uncertain,
                        'encrypted_code' => null,
                        'lease_expires_at' => null,
                        'uncertain_at' => $now,
                    ])->save();

                    return true;
                }, attempts: 3);
            });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    /**
     * @return array{user_id: int, contact_id: int, challenge_id: int, type: 'profile'|'login'}|null
     */
    private function contextIds(int $dispatchId): ?array
    {
        $dispatch = DB::table('phone_verification_dispatches')
            ->where('id', $dispatchId)
            ->first(['id', 'phone_verification_challenge_id', 'login_sms_challenge_id']);

        if ($dispatch === null) {
            return null;
        }

        if ($dispatch->phone_verification_challenge_id !== null) {
            $reference = DB::table('phone_verification_challenges')
                ->join(
                    'user_phone_contacts',
                    'user_phone_contacts.id',
                    '=',
                    'phone_verification_challenges.user_phone_contact_id',
                )
                ->where('phone_verification_challenges.id', $dispatch->phone_verification_challenge_id)
                ->first([
                    'user_phone_contacts.user_id',
                    'user_phone_contacts.id as contact_id',
                    'phone_verification_challenges.id as challenge_id',
                ]);

            if ($reference === null) {
                return null;
            }

            return [
                'user_id' => (int) $reference->user_id,
                'contact_id' => (int) $reference->contact_id,
                'challenge_id' => (int) $reference->challenge_id,
                'type' => 'profile',
            ];
        }

        if ($dispatch->login_sms_challenge_id !== null) {
            $reference = DB::table('login_sms_challenges')
                ->join(
                    'user_phone_contacts',
                    'user_phone_contacts.id',
                    '=',
                    'login_sms_challenges.user_phone_contact_id',
                )
                ->where('login_sms_challenges.id', $dispatch->login_sms_challenge_id)
                ->first([
                    'login_sms_challenges.user_id',
                    'user_phone_contacts.id as contact_id',
                    'login_sms_challenges.id as challenge_id',
                ]);

            if ($reference === null) {
                return null;
            }

            return [
                'user_id' => (int) $reference->user_id,
                'contact_id' => (int) $reference->contact_id,
                'challenge_id' => (int) $reference->challenge_id,
                'type' => 'login',
            ];
        }

        return null;
    }

    /**
     * @param  array{user_id: int, contact_id: int, challenge_id: int, type?: 'profile'|'login'}  $ids
     * @return array{0: UserPhoneContact, 1: PhoneVerificationChallenge|LoginSmsChallenge, 2: PhoneVerificationDispatch, 3: 'profile'|'login'}|null
     */
    private function lockContext(int $dispatchId, array $ids): ?array
    {
        if (User::query()->whereKey($ids['user_id'])->lockForUpdate()->first() === null) {
            return null;
        }

        $contact = UserPhoneContact::query()
            ->whereKey($ids['contact_id'])
            ->where('user_id', $ids['user_id'])
            ->lockForUpdate()
            ->first();

        if ($contact === null) {
            return null;
        }

        $type = $ids['type'] ?? 'profile';

        if ($type === 'login') {
            $challenge = LoginSmsChallenge::query()
                ->whereKey($ids['challenge_id'])
                ->where('user_id', $ids['user_id'])
                ->lockForUpdate()
                ->first();

            if ($challenge === null) {
                return null;
            }

            $dispatch = PhoneVerificationDispatch::query()
                ->whereKey($dispatchId)
                ->where('login_sms_challenge_id', $challenge->getKey())
                ->lockForUpdate()
                ->first();

            return $dispatch === null ? null : [$contact, $challenge, $dispatch, 'login'];
        }

        $challenge = PhoneVerificationChallenge::query()
            ->whereKey($ids['challenge_id'])
            ->where('user_phone_contact_id', $contact->getKey())
            ->lockForUpdate()
            ->first();

        if ($challenge === null) {
            return null;
        }

        $dispatch = PhoneVerificationDispatch::query()
            ->whereKey($dispatchId)
            ->where('phone_verification_challenge_id', $challenge->getKey())
            ->lockForUpdate()
            ->first();

        return $dispatch === null ? null : [$contact, $challenge, $dispatch, 'profile'];
    }

    private function safeProviderValue(string|int|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return $value !== ''
            && mb_strlen($value) <= 128
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1
            ? $value
            : null;
    }

    private function isValidAuditValue(string $value): bool
    {
        return $value !== ''
            && mb_strlen($value) <= 128
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }
}
