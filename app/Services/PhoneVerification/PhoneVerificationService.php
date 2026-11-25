<?php

namespace App\Services\PhoneVerification;

use App\Enums\PhoneVerificationChallengeStatus;
use App\Enums\PhoneVerificationDispatchStatus;
use App\Enums\PhoneVerificationOutcome;
use App\Exceptions\PhoneVerificationDeliveryException;
use App\Models\PhoneVerificationChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Auth\AtomicRateLimiter;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PhoneVerificationService
{
    private const int CODE_TTL_MINUTES = 10;

    private const int USER_LOCK_WAIT_SECONDS = 5;

    private const int MAX_FAILED_ATTEMPTS = 5;

    private const string CONSENT_VERSION = 'auth-sms-v1';

    public function __construct(
        private readonly AtomicRateLimiter $rateLimiter,
        private readonly PhoneVerificationSender $sender,
        private readonly PhoneVerificationDispatchProcessor $dispatchProcessor,
        private readonly PhoneVerificationUserLock $userLock,
        private readonly Application $application,
    ) {}

    /**
     * @return array{
     *     activePhone: ?array{id: int, maskedNumber: string, verified: bool, smsAuthConsent: bool, active: bool, revoked: bool},
     *     pendingPhones: list<array{id: int, maskedNumber: string, verified: bool, smsAuthConsent: bool, active: bool, revoked: bool}>,
     *     historicalPhones: list<array{id: int, maskedNumber: string, verified: bool, smsAuthConsent: bool, active: bool, revoked: bool}>
     * }
     */
    public function overview(User $user): array
    {
        $contacts = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('id');

        $allContacts = $contacts->get();
        $active = $allContacts->first(fn (UserPhoneContact $contact): bool => $contact->is_active
            && $contact->verified_at !== null
            && $contact->sms_auth_consent
            && $contact->sms_auth_revoked_at === null);
        $pending = $allContacts->filter(fn (UserPhoneContact $contact): bool => ! $contact->is_active
            && $contact->verified_at === null
            && $contact->sms_auth_consent
            && $contact->sms_auth_revoked_at === null);
        $currentIds = collect([$active?->getKey()])
            ->merge($pending->modelKeys())
            ->filter()
            ->all();

        return [
            'activePhone' => $active === null ? null : $this->contactSummary($active),
            'pendingPhones' => $pending->map(fn (UserPhoneContact $contact): array => $this->contactSummary($contact))
                ->values()
                ->all(),
            'historicalPhones' => $allContacts
                ->reject(fn (UserPhoneContact $contact): bool => in_array($contact->getKey(), $currentIds, true))
                ->map(fn (UserPhoneContact $contact): array => $this->contactSummary($contact))
                ->values()
                ->all(),
        ];
    }

    public function start(
        User $user,
        string $input,
        string $ipAddress,
        ?int $replaceContactId = null,
    ): PhoneVerificationIssue {
        return $this->issue(
            $user,
            ColombianMobileNumber::normalize($input),
            $ipAddress,
            replaceContactId: $replaceContactId,
        );
    }

    public function resend(User $user, int $contactId, string $ipAddress): PhoneVerificationIssue
    {
        $pendingContact = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereKey($contactId)
            ->whereNull('verified_at')
            ->where('is_active', false)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->latest('id')
            ->first();

        if ($pendingContact === null) {
            throw ValidationException::withMessages([
                'code' => 'No hay un número pendiente de verificación.',
            ]);
        }

        return $this->issue(
            $user,
            $pendingContact->phone_e164,
            $ipAddress,
            existingPendingContactId: (int) $pendingContact->getKey(),
        );
    }

    public function verify(User $user, int $contactId, string $code, string $ipAddress): PhoneVerificationOutcome
    {
        $pendingContact = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereKey($contactId)
            ->whereNull('verified_at')
            ->where('is_active', false)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->first();

        if ($pendingContact === null) {
            return PhoneVerificationOutcome::Unavailable;
        }

        $this->rateLimiter->consume([
            [
                'key' => $this->limitKey('verify:user:'.$user->getKey()),
                'max_attempts' => 10,
                'decay_seconds' => 60,
            ],
            [
                'key' => $this->limitKey('verify:phone:'.$pendingContact->phone_fingerprint),
                'max_attempts' => 5,
                'decay_seconds' => 60,
            ],
            [
                'key' => $this->limitKey('verify:ip:'.$ipAddress),
                'max_attempts' => 30,
                'decay_seconds' => 60,
            ],
        ], 'Se alcanzó el límite de intentos. Espera antes de volver a verificar.');

        return $this->withUserLock($user, fn (): PhoneVerificationOutcome => DB::transaction(function () use ($user, $contactId, $code): PhoneVerificationOutcome {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $contact = UserPhoneContact::query()
                ->where('user_id', $lockedUser->getKey())
                ->whereKey($contactId)
                ->whereNull('verified_at')
                ->where('is_active', false)
                ->where('sms_auth_consent', true)
                ->whereNull('sms_auth_revoked_at')
                ->lockForUpdate()
                ->first();

            if ($contact === null) {
                return PhoneVerificationOutcome::Unavailable;
            }

            $challenge = $contact->verificationChallenges()
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($challenge?->status === PhoneVerificationChallengeStatus::AttemptsExceeded) {
                return PhoneVerificationOutcome::AttemptsExceeded;
            }

            if (
                $challenge === null
                || $challenge->status !== PhoneVerificationChallengeStatus::Pending
                || $challenge->invalidated_at !== null
                || $challenge->verified_at !== null
                || $challenge->sent_at === null
            ) {
                return PhoneVerificationOutcome::Unavailable;
            }

            if ($challenge->expires_at->lessThanOrEqualTo(now())) {
                $challenge->forceFill([
                    'status' => PhoneVerificationChallengeStatus::Expired,
                    'invalidated_at' => now(),
                ])->save();

                return PhoneVerificationOutcome::Expired;
            }

            if ($challenge->failed_attempts >= self::MAX_FAILED_ATTEMPTS) {
                $challenge->forceFill([
                    'status' => PhoneVerificationChallengeStatus::AttemptsExceeded,
                    'invalidated_at' => now(),
                ])->save();

                return PhoneVerificationOutcome::AttemptsExceeded;
            }

            if (! hash_equals($challenge->code_hash, $this->codeHash($contact->getKey(), $code))) {
                $failedAttempts = $challenge->failed_attempts + 1;
                $challenge->forceFill([
                    'failed_attempts' => $failedAttempts,
                    'status' => $failedAttempts >= self::MAX_FAILED_ATTEMPTS
                        ? PhoneVerificationChallengeStatus::AttemptsExceeded
                        : PhoneVerificationChallengeStatus::Pending,
                    'invalidated_at' => $failedAttempts >= self::MAX_FAILED_ATTEMPTS ? now() : null,
                ])->save();

                return $failedAttempts >= self::MAX_FAILED_ATTEMPTS
                    ? PhoneVerificationOutcome::AttemptsExceeded
                    : PhoneVerificationOutcome::IncorrectCode;
            }

            $contact->forceFill([
                'verified_at' => now(),
                'is_active' => true,
            ])->save();

            UserPhoneContact::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('id', '!=', $contact->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false, 'updated_at' => now()]);

            $challenge->forceFill([
                'status' => PhoneVerificationChallengeStatus::Verified,
                'verified_at' => now(),
            ])->save();

            return PhoneVerificationOutcome::Verified;
        }, attempts: 3));
    }

    public function setConsent(User $user, int $contactId, bool $consent): void
    {
        $this->withUserLock($user, function () use ($user, $contactId, $consent): void {
            DB::transaction(function () use ($user, $contactId, $consent): void {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $now = now();
                $contact = UserPhoneContact::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->whereKey($contactId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($contact->sms_auth_revoked_at !== null) {
                    throw ValidationException::withMessages([
                        'sms_auth_consent' => 'Este teléfono fue revocado. Regístralo y verifícalo nuevamente para volver a usarlo.',
                    ]);
                }

                if (! $consent) {
                    $this->invalidateOpenChallenges($contact);
                    $contact->forceFill([
                        'sms_auth_consent' => false,
                        'sms_auth_revoked_at' => $now,
                        'is_active' => false,
                    ])->save();

                    return;
                }

                if ($contact->verified_at === null) {
                    throw ValidationException::withMessages([
                        'sms_auth_consent' => 'Primero debes verificar la propiedad de un número.',
                    ]);
                }

                $anotherActiveContactExists = UserPhoneContact::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('id', '!=', $contact->getKey())
                    ->where('is_active', true)
                    ->whereNotNull('verified_at')
                    ->where('sms_auth_consent', true)
                    ->whereNull('sms_auth_revoked_at')
                    ->exists();

                if ($anotherActiveContactExists) {
                    throw ValidationException::withMessages([
                        'sms_auth_consent' => 'Desactiva el teléfono activo antes de autorizar otro.',
                    ]);
                }

                $this->invalidateOpenChallenges($contact);

                $contact->forceFill([
                    'sms_auth_consent' => true,
                    'consented_at' => $now,
                    'consent_version' => self::CONSENT_VERSION,
                    'sms_auth_revoked_at' => null,
                    'is_active' => true,
                ])->save();
            }, attempts: 3);
        });
    }

    public function deactivatePhone(User $user, int $contactId): void
    {
        $this->setConsent($user, $contactId, false);
    }

    private function issue(
        User $user,
        string $phoneE164,
        string $ipAddress,
        ?int $existingPendingContactId = null,
        ?int $replaceContactId = null,
    ): PhoneVerificationIssue {
        $fingerprint = ColombianMobileNumber::fingerprint($phoneE164);
        $activeContact = $this->withUserLock($user, fn (): ?UserPhoneContact => UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->where('phone_fingerprint', $fingerprint)
            ->where('is_active', true)
            ->whereNotNull('verified_at')
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->first());

        if ($activeContact !== null) {
            return new PhoneVerificationIssue(true, null);
        }

        $userSignature = $this->signature('user:'.$user->getKey());
        $this->rateLimiter->consume([
            [
                'key' => 'phone:issue:cooldown:user:'.$userSignature,
                'max_attempts' => 1,
                'decay_seconds' => 60,
            ],
            [
                'key' => 'phone:issue:window:user:'.$userSignature,
                'max_attempts' => 3,
                'decay_seconds' => 900,
            ],
            [
                'key' => 'phone:issue:window:phone:'.$fingerprint,
                'max_attempts' => 5,
                'decay_seconds' => 900,
            ],
            [
                'key' => 'phone:issue:window:ip:'.$this->signature($ipAddress),
                'max_attempts' => 10,
                'decay_seconds' => 900,
            ],
        ], 'Espera un minuto antes de solicitar otro código.');

        $issue = $this->withUserLock($user, function () use ($user, $phoneE164, $fingerprint, $existingPendingContactId, $replaceContactId): array|false|null {
            return DB::transaction(function () use ($user, $phoneE164, $fingerprint, $existingPendingContactId, $replaceContactId): array|false|null {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

                if ($this->hasUnresolvedDispatch($lockedUser->getKey())) {
                    throw ValidationException::withMessages([
                        'code' => 'Hay un envío pendiente de confirmación. Inténtalo cuando se haya resuelto.',
                    ]);
                }

                if ($existingPendingContactId !== null) {
                    $contact = UserPhoneContact::query()
                        ->where('user_id', $lockedUser->getKey())
                        ->whereKey($existingPendingContactId)
                        ->whereNull('verified_at')
                        ->where('is_active', false)
                        ->where('sms_auth_consent', true)
                        ->whereNull('sms_auth_revoked_at')
                        ->lockForUpdate()
                        ->first();

                    if ($contact === null || ! hash_equals($contact->phone_fingerprint, $fingerprint)) {
                        return false;
                    }
                } else {
                    $contact = UserPhoneContact::query()
                        ->where('user_id', $lockedUser->getKey())
                        ->where('phone_fingerprint', $fingerprint)
                        ->lockForUpdate()
                        ->first();
                }

                if (
                    $contact?->is_active
                    && $contact->verified_at !== null
                    && $contact->sms_auth_consent
                    && $contact->sms_auth_revoked_at === null
                ) {
                    return null;
                }

                if ($existingPendingContactId === null) {
                    $pendingContacts = UserPhoneContact::query()
                        ->where('user_id', $lockedUser->getKey())
                        ->whereNull('verified_at')
                        ->where('is_active', false)
                        ->where('sms_auth_consent', true)
                        ->whereNull('sms_auth_revoked_at')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();
                    $matchingPendingContact = $pendingContacts->first(
                        fn (UserPhoneContact $pending): bool => $contact !== null && $pending->is($contact),
                    );
                    $replacementContact = $replaceContactId === null
                        ? null
                        : $pendingContacts->first(
                            fn (UserPhoneContact $pending): bool => (int) $pending->getKey() === $replaceContactId,
                        );

                    if (
                        $replaceContactId !== null
                        && $replacementContact === null
                        && ($matchingPendingContact === null || (int) $matchingPendingContact->getKey() !== $replaceContactId)
                    ) {
                        throw ValidationException::withMessages([
                            'replace_contact_id' => 'Selecciona un teléfono pendiente vigente para reemplazar.',
                        ]);
                    }

                    if ($replaceContactId === null && $pendingContacts->contains(
                        fn (UserPhoneContact $pending): bool => ! $pending->is($matchingPendingContact),
                    )) {
                        throw ValidationException::withMessages([
                            'replace_contact_id' => 'Selecciona el teléfono pendiente que deseas reemplazar.',
                        ]);
                    }

                    if (
                        $replacementContact !== null
                        && $matchingPendingContact !== null
                        && ! $replacementContact->is($matchingPendingContact)
                    ) {
                        throw ValidationException::withMessages([
                            'replace_contact_id' => 'El teléfono ingresado ya corresponde a otro pendiente. Selecciona ese mismo contacto.',
                        ]);
                    }

                    if (
                        $replacementContact !== null
                        && $matchingPendingContact === null
                    ) {
                        $this->invalidateOpenChallenges($replacementContact);
                        $replacementContact->forceFill([
                            'sms_auth_consent' => false,
                            'sms_auth_revoked_at' => now(),
                            'is_active' => false,
                        ])->save();
                    }

                    if ($contact === null) {
                        $contact = new UserPhoneContact;
                    } else {
                        $this->invalidateOpenChallenges($contact);
                    }
                } else {
                    $this->invalidateOpenChallenges($contact);
                }

                if ($existingPendingContactId === null) {
                    $contact->forceFill([
                        'user_id' => $lockedUser->getKey(),
                        'phone_e164' => $phoneE164,
                        'phone_fingerprint' => $fingerprint,
                        'verified_at' => null,
                        'sms_auth_consent' => true,
                        'consented_at' => now(),
                        'consent_version' => self::CONSENT_VERSION,
                        'sms_auth_revoked_at' => null,
                        'is_active' => false,
                    ])->save();
                }

                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $challenge = new PhoneVerificationChallenge;
                $challenge->forceFill([
                    'user_phone_contact_id' => $contact->getKey(),
                    'status' => PhoneVerificationChallengeStatus::Pending,
                    'code_hash' => $this->codeHash($contact->getKey(), $code),
                    'failed_attempts' => 0,
                    'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                    'sent_at' => null,
                    'verified_at' => null,
                    'invalidated_at' => null,
                ])->save();

                $dispatch = new PhoneVerificationDispatch;
                $dispatch->forceFill([
                    'uuid' => (string) Str::uuid(),
                    'phone_verification_challenge_id' => $challenge->getKey(),
                    'status' => PhoneVerificationDispatchStatus::Queued,
                    'encrypted_code' => $code,
                    'available_at' => now(),
                ])->save();

                return [
                    'dispatch_id' => (int) $dispatch->getKey(),
                    'code' => $code,
                ];
            }, attempts: 3);
        });

        if ($issue === false) {
            throw ValidationException::withMessages([
                'code' => 'No hay un número pendiente de verificación con autorización vigente.',
            ]);
        }

        if ($issue === null) {
            return new PhoneVerificationIssue(true, null);
        }

        if (! $this->sender->shouldProcessInline()) {
            return new PhoneVerificationIssue(false, null);
        }

        $status = $this->dispatchProcessor->process($issue['dispatch_id']);

        if ($status !== PhoneVerificationDispatchStatus::Accepted) {
            throw new PhoneVerificationDeliveryException;
        }

        return new PhoneVerificationIssue(
            false,
            $this->application->environment('local') ? $issue['code'] : null,
        );
    }

    private function hasUnresolvedDispatch(int|string $userId): bool
    {
        return PhoneVerificationDispatch::query()
            ->join(
                'phone_verification_challenges',
                'phone_verification_challenges.id',
                '=',
                'phone_verification_dispatches.phone_verification_challenge_id',
            )
            ->join(
                'user_phone_contacts',
                'user_phone_contacts.id',
                '=',
                'phone_verification_challenges.user_phone_contact_id',
            )
            ->where('user_phone_contacts.user_id', $userId)
            ->whereIn('phone_verification_dispatches.status', [
                PhoneVerificationDispatchStatus::Sending->value,
                PhoneVerificationDispatchStatus::Uncertain->value,
            ])
            ->exists();
    }

    private function withUserLock(User $user, Closure $callback): mixed
    {
        try {
            return $this->userLock->run(
                $user->getKey(),
                $callback,
                self::USER_LOCK_WAIT_SECONDS,
            );
        } catch (LockTimeoutException $exception) {
            throw new ThrottleRequestsException(
                'Otra operación sobre el teléfono está en curso. Inténtalo nuevamente.',
                $exception,
                ['Retry-After' => '1'],
            );
        }
    }

    private function invalidateOpenChallenges(UserPhoneContact $contact): void
    {
        $challenges = $contact->verificationChallenges()
            ->whereNull('verified_at')
            ->whereNull('invalidated_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($challenges as $challenge) {
            $dispatches = PhoneVerificationDispatch::query()
                ->where('phone_verification_challenge_id', $challenge->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($dispatches as $dispatch) {
                if ($dispatch->status === PhoneVerificationDispatchStatus::Queued) {
                    $dispatch->forceFill([
                        'status' => PhoneVerificationDispatchStatus::Cancelled,
                        'encrypted_code' => null,
                        'cancelled_at' => now(),
                    ])->save();
                }
            }

            $challenge->forceFill([
                'status' => PhoneVerificationChallengeStatus::Invalidated,
                'invalidated_at' => now(),
            ])->save();
        }
    }

    /**
     * @return array{id: int, maskedNumber: string, verified: bool, smsAuthConsent: bool, active: bool, revoked: bool}
     */
    private function contactSummary(UserPhoneContact $contact): array
    {
        return [
            'id' => (int) $contact->getKey(),
            'maskedNumber' => $contact->maskedNumber(),
            'verified' => $contact->verified_at !== null,
            'smsAuthConsent' => $contact->sms_auth_consent,
            'active' => $contact->is_active,
            'revoked' => $contact->sms_auth_revoked_at !== null,
        ];
    }

    private function codeHash(int $contactId, string $code): string
    {
        return hash_hmac(
            'sha256',
            'phone-verification:'.$contactId.':'.$code,
            (string) config('app.key'),
        );
    }

    private function signature(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function limitKey(string $value): string
    {
        return 'phone:verification:'.$this->signature($value);
    }
}
