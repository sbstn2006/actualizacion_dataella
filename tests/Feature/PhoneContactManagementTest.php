<?php

namespace Tests\Feature;

use App\Enums\PhoneVerificationChallengeStatus;
use App\Enums\PhoneVerificationDispatchAttemptOutcome;
use App\Enums\PhoneVerificationDispatchStatus;
use App\Models\PhoneVerificationChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\PhoneVerificationDispatchAttempt;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Auth\AtomicRateLimiter;
use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationSendResult;
use App\Services\PhoneVerification\PhoneVerificationService;
use App\Services\PhoneVerification\PhoneVerificationUserLock;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

class PhoneContactManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<array{phone: string, code: string}>
     */
    private array $sentMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        config(['inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
    }

    public function test_only_an_authenticated_user_can_open_phone_settings(): void
    {
        $this->get(route('profile.phone'))
            ->assertRedirect(route('login'));

        $this->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('user_phone_contacts', 0);
    }

    public function test_rejects_non_colombian_mobile_numbers(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)
            ->post(route('profile.phone.store'), [
                'phone' => '123-456',
                'sms_auth_consent' => '1',
            ])
            ->assertSessionHasErrors([
                'phone' => 'Usa un celular colombiano de 10 dígitos que comience por 3.',
            ])
            ->assertSessionMissing('_old_input.phone');

        $this->assertDatabaseCount('user_phone_contacts', 0);
        $this->assertDatabaseCount('phone_verification_challenges', 0);
    }

    public function test_requires_explicit_sms_authentication_consent_before_sending_a_code(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)
            ->post(route('profile.phone.store'), ['phone' => '3001234567'])
            ->assertSessionHasErrors([
                'sms_auth_consent' => 'Debes autorizar el envío de códigos de autenticación por SMS.',
            ]);

        $this->assertDatabaseCount('user_phone_contacts', 0);
        $this->assertDatabaseCount('phone_verification_challenges', 0);
    }

    public function test_registers_an_encrypted_pending_phone_and_only_persists_a_code_hash(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();

        $response = $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '300 123 4567',
            'sms_auth_consent' => '1',
            'user_id' => User::factory()->active()->create()->getKey(),
        ]);

        $response->assertRedirect(route('profile.phone'));
        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $storedPhone = (string) DB::table('user_phone_contacts')
            ->where('id', $contact->getKey())
            ->value('phone_e164');

        $this->assertSame((int) $user->getKey(), (int) $contact->user_id);
        $this->assertSame('+573001234567', $contact->phone_e164);
        $this->assertFalse($contact->is_active);
        $this->assertTrue($contact->sms_auth_consent);
        $this->assertSame('auth-sms-v1', $contact->consent_version);
        $this->assertNotNull($contact->consented_at);
        $this->assertNotSame('+573001234567', $storedPhone);
        $this->assertStringNotContainsString('3001234567', $storedPhone);
        $this->assertSame(64, strlen($challenge->code_hash));
        $this->assertSame(PhoneVerificationChallengeStatus::Pending, $challenge->status);
        $this->assertNotSame($this->sentMessages[0]['code'], $challenge->code_hash);
        $this->assertNotNull($challenge->sent_at);
        $this->assertSame('+573001234567', $this->sentMessages[0]['phone']);
    }

    public function test_verifies_the_pending_phone_and_masks_it_in_the_profile(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');

        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $this->sentMessages[0]['code']))
            ->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'El número fue verificado y quedó autorizado para autenticación SMS.');

        $contact = UserPhoneContact::query()->firstOrFail();

        $this->assertNotNull($contact->verified_at);
        $this->assertTrue($contact->is_active);
        $challenge = $contact->verificationChallenges()->firstOrFail();
        $this->assertSame(PhoneVerificationChallengeStatus::Verified, $challenge->status);
        $this->assertNotNull($challenge->verified_at);

        $profile = $this->actingAs($user)->get(route('profile.phone'));

        $profile->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile/Phone')
                ->where('activePhone.maskedNumber', '+57 *** *** **67')
                ->where('pendingPhones', [])
                ->where('simulatedCode', null))
            ->assertDontSee('+573001234567');
    }

    public function test_rejects_an_incorrect_code_without_verifying_the_phone(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $code = $this->sentMessages[0]['code'];
        $wrongCode = $code === '999999' ? '000000' : '999999';

        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $wrongCode))
            ->assertSessionHasErrors(['code' => 'El código no es válido.'])
            ->assertSessionMissing('_old_input.code');

        $this->assertDatabaseHas('phone_verification_challenges', [
            'id' => PhoneVerificationChallenge::query()->value('id'),
            'failed_attempts' => 1,
            'verified_at' => null,
        ]);
        $this->assertFalse(UserPhoneContact::query()->firstOrFail()->is_active);
    }

    public function test_invalidates_an_expired_verification_code(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->travel(11)->minutes();

        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $this->sentMessages[0]['code']))
            ->assertSessionHasErrors(['code' => 'El código venció. Solicita uno nuevo.']);

        $this->assertNotNull(PhoneVerificationChallenge::query()->firstOrFail()->invalidated_at);
        $this->assertSame(
            PhoneVerificationChallengeStatus::Expired,
            PhoneVerificationChallenge::query()->firstOrFail()->status,
        );
        $this->assertFalse(UserPhoneContact::query()->firstOrFail()->is_active);
    }

    public function test_invalidates_a_challenge_after_five_incorrect_attempts(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $code = $this->sentMessages[0]['code'];
        $wrongCode = $code === '999999' ? '000000' : '999999';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->actingAs($user)
                ->post(route('profile.phone.verify'), $this->verificationPayload($user, $wrongCode));

            if ($attempt < 5) {
                $response->assertSessionHasErrors(['code' => 'El código no es válido.']);
            } else {
                $response->assertSessionHasErrors([
                    'code' => 'Se alcanzó el límite de intentos. Solicita un nuevo código más tarde.',
                ]);
            }
        }

        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertSame(5, $challenge->failed_attempts);
        $this->assertSame(PhoneVerificationChallengeStatus::AttemptsExceeded, $challenge->status);
        $this->assertNotNull($challenge->invalidated_at);
        $this->assertFalse(UserPhoneContact::query()->firstOrFail()->is_active);
    }

    public function test_limits_resends_and_invalidates_the_previous_challenge(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $firstChallenge = PhoneVerificationChallenge::query()->firstOrFail();

        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertTooManyRequests();

        $this->travel(1)->minute();

        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertRedirect(route('profile.phone'));

        $this->assertCount(2, $this->sentMessages);
        $this->assertNotNull($firstChallenge->fresh()->invalidated_at);
        $this->assertSame(PhoneVerificationChallengeStatus::Invalidated, $firstChallenge->fresh()->status);
        $this->assertNotNull(PhoneVerificationChallenge::query()->latest('id')->value('sent_at'));
    }

    public function test_rejects_resend_after_consent_was_revoked_without_creating_or_sending_a_challenge(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->updateConsent($user, $this->pendingContactId($user), false);
        $challengeCount = PhoneVerificationChallenge::query()->count();

        $response = $this->actingAs($user)->post(route('profile.phone.resend'), $this->contactPayload($user));

        $response->assertSessionHasErrors('code');
        $contact = UserPhoneContact::query()->firstOrFail();
        $this->assertFalse($contact->sms_auth_consent);
        $this->assertNotNull($contact->sms_auth_revoked_at);
        $this->assertSame($challengeCount, PhoneVerificationChallenge::query()->count());
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_rejects_resend_when_revocation_wins_between_lookup_and_locked_transaction(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->travel(1)->minute();
        $challengeCount = PhoneVerificationChallenge::query()->count();
        $rateLimiter = Mockery::mock(AtomicRateLimiter::class);
        $rateLimiter->shouldReceive('consume')
            ->once()
            ->andReturnUsing(function () use ($user): void {
                app(PhoneVerificationService::class)->setConsent($user, $this->pendingContactId($user), false);
            });
        $this->app->instance(AtomicRateLimiter::class, $rateLimiter);

        $response = $this->actingAs($user)->post(route('profile.phone.resend'), $this->contactPayload($user));

        $response->assertSessionHasErrors('code');
        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertFalse($contact->sms_auth_consent);
        $this->assertNotNull($contact->sms_auth_revoked_at);
        $this->assertSame(PhoneVerificationChallengeStatus::Invalidated, $challenge->status);
        $this->assertSame($challengeCount, PhoneVerificationChallenge::query()->count());
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_resend_dispatches_without_an_open_database_transaction(): void
    {
        $user = User::factory()->active()->create();
        $transactionLevelBeforeRequests = DB::transactionLevel();
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->andReturnTrue();
        $sender->shouldReceive('send')
            ->twice()
            ->andReturnUsing(function (string $phone, string $code) use ($transactionLevelBeforeRequests): PhoneVerificationSendResult {
                $this->assertSame($transactionLevelBeforeRequests, DB::transactionLevel());
                $this->sentMessages[] = ['phone' => $phone, 'code' => $code];

                return PhoneVerificationSendResult::accepted();
            });
        $this->app->instance(PhoneVerificationSender::class, $sender);
        $this->registerPhone($user, '3001234567');
        $this->travel(1)->minute();

        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertRedirect(route('profile.phone'));

        $this->assertCount(2, $this->sentMessages);
        $this->assertTrue(UserPhoneContact::query()->firstOrFail()->sms_auth_consent);
        $this->assertSame(2, PhoneVerificationChallenge::query()->count());
    }

    public function test_inalambria_dispatch_is_accepted_and_verifiable_after_provider_status_zero(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $verificationCode = null;
        Http::fake([
            'https://rest.inalambria.com/token' => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 14400,
            ]),
            'https://rest.inalambria.com/mtmessage' => function (HttpRequest $request) use (&$verificationCode) {
                preg_match('/\b(\d{6})\b/', $request->data()['MessageText'], $matches);
                $verificationCode = $matches[1] ?? null;

                return Http::response([
                    'Status' => 0,
                    'TransactionNumber' => 'transaction-123',
                    'CustomMessageId' => 'custom-456',
                ]);
            },
        ]);
        Cache::flush();
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $response = $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ]);

        $response->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'Se solicitó el envío del código. El número anterior continúa activo hasta completar la verificación.');

        Http::assertNothingSent();
        $this->artisan('phone-verification:process-dispatches --batch=20')->assertExitCode(0);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://rest.inalambria.com/mtmessage'
            && $request->data()['Type'] === 1
            && $request->data()['Devices'] === '573001234567'
            && preg_match('/\ATu código de verificación DATAella es \d{6}\. No lo compartas\.\z/', $request->data()['MessageText']) === 1);
        $this->assertNotNull($verificationCode);

        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertSame(PhoneVerificationChallengeStatus::Pending, $challenge->status);
        $this->assertNotNull($challenge->sent_at);
        $this->assertNull($challenge->verified_at);
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Accepted, $dispatch->status);
        $this->assertNull($dispatch->encrypted_code);
        $attempt = $dispatch->attempts()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::Accepted, $attempt->outcome);
        $this->assertSame(200, $attempt->http_status);
        $this->assertSame('0', $attempt->provider_status);
        $this->assertSame('transaction-123', $attempt->transaction_number);
        $this->assertSame('custom-456', $attempt->custom_message_id);

        $this->artisan('phone-verification:process-dispatches --batch=20')->assertExitCode(0);
        Http::assertSentCount(2);

        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $verificationCode))
            ->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'El número fue verificado y quedó autorizado para autenticación SMS.');

        $this->assertSame(PhoneVerificationChallengeStatus::Verified, $challenge->fresh()->status);
        $this->assertNotNull(UserPhoneContact::query()->firstOrFail()->verified_at);
        Http::assertSentCount(2);
    }

    public function test_revocation_cancels_a_queued_dispatch_and_erases_its_encrypted_code(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $dispatch->status);
        $this->assertMatchesRegularExpression('/\A\d{6}\z/', $dispatch->encrypted_code);
        $storedCode = (string) DB::table('phone_verification_dispatches')
            ->where('id', $dispatch->getKey())
            ->value('encrypted_code');
        $this->assertNotSame($dispatch->encrypted_code, $storedCode);

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), $this->contactPayload($user, ['sms_auth_consent' => false]))
            ->assertRedirect(route('profile.phone'));

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $dispatch->status);
        $this->assertNull($dispatch->encrypted_code);
        $this->assertNull(app(PhoneVerificationDispatchProcessor::class)->process((int) $dispatch->getKey()));
        Http::assertNothingSent();
    }

    public function test_revocation_after_claim_but_before_sender_invocation_prevents_the_request(): void
    {
        $user = User::factory()->active()->create();
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->once()->andReturnFalse();
        $sender->shouldNotReceive('send');
        $this->app->instance(PhoneVerificationSender::class, $sender);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        PhoneVerificationDispatch::updated(function (PhoneVerificationDispatch $updatedDispatch) use ($contact, $challenge): void {
            if ($updatedDispatch->status !== PhoneVerificationDispatchStatus::Sending) {
                return;
            }

            $contact->forceFill([
                'sms_auth_consent' => false,
                'sms_auth_revoked_at' => now(),
                'is_active' => false,
            ])->save();
            $challenge->forceFill([
                'status' => PhoneVerificationChallengeStatus::Invalidated,
                'invalidated_at' => now(),
            ])->save();
        });

        try {
            $status = app(PhoneVerificationDispatchProcessor::class)->process((int) $dispatch->getKey());
        } finally {
            PhoneVerificationDispatch::flushEventListeners();
        }

        $dispatch->refresh();
        $attempt = $dispatch->attempts()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $status);
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $dispatch->status);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::NotSent, $attempt->outcome);
        $this->assertSame('preflight_eligibility_changed', $attempt->failure_code);
        Http::assertNothingSent();
    }

    public function test_revocation_cannot_complete_while_the_sender_holds_the_user_lock(): void
    {
        $user = User::factory()->active()->create();
        $revocationWasBlocked = false;
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->once()->andReturnFalse();
        $sender->shouldReceive('send')->once()->andReturnUsing(
            function () use ($user, &$revocationWasBlocked): PhoneVerificationSendResult {
                try {
                    app(PhoneVerificationService::class)->setConsent($user, $this->pendingContactId($user), false);
                } catch (ThrottleRequestsException) {
                    $revocationWasBlocked = true;
                }

                $this->assertTrue(UserPhoneContact::query()->firstOrFail()->sms_auth_consent);

                return PhoneVerificationSendResult::accepted();
            },
        );
        $this->app->instance(PhoneVerificationSender::class, $sender);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(
            PhoneVerificationDispatchStatus::Accepted,
            app(PhoneVerificationDispatchProcessor::class)->process((int) $dispatch->getKey()),
        );
        $this->assertTrue($revocationWasBlocked);

        app(PhoneVerificationService::class)->setConsent($user, $this->pendingContactId($user), false);

        $this->assertFalse(UserPhoneContact::query()->firstOrFail()->sms_auth_consent);
        $this->assertSame(PhoneVerificationDispatchStatus::Accepted, $dispatch->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_phone_change_cancels_the_previous_queued_dispatch(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $previousDispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->travel(1)->minute();

        $this->registerPhone($user, '3112345678')->assertRedirect(route('profile.phone'));

        $previousDispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $previousDispatch->status);
        $this->assertNull($previousDispatch->encrypted_code);
        $this->assertSame(2, PhoneVerificationDispatch::query()->count());
        $this->assertSame(
            PhoneVerificationDispatchStatus::Queued,
            PhoneVerificationDispatch::query()->latest('id')->firstOrFail()->status,
        );
        Http::assertNothingSent();
    }

    public function test_expired_sending_lease_becomes_uncertain_without_another_http_request(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $dispatch->forceFill([
            'status' => PhoneVerificationDispatchStatus::Sending,
            'claimed_at' => now()->subMinutes(3),
            'lease_expires_at' => now()->subMinute(),
        ])->save();
        $attempt = new PhoneVerificationDispatchAttempt;
        $attempt->forceFill([
            'phone_verification_dispatch_id' => $dispatch->getKey(),
            'attempt_uuid' => (string) Str::uuid(),
            'attempt_number' => 1,
            'outcome' => PhoneVerificationDispatchAttemptOutcome::InFlight,
            'started_at' => now()->subMinutes(3),
        ])->save();

        $counts = app(PhoneVerificationDispatchProcessor::class)->processBatch(20);

        $dispatch->refresh();
        $attempt->refresh();
        $this->assertSame(1, $counts['recovered']);
        $this->assertSame(1, $counts['uncertain']);
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->status);
        $this->assertNull($dispatch->encrypted_code);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::Uncertain, $attempt->outcome);
        Http::assertNothingSent();
    }

    public function test_failed_result_persistence_recovers_to_uncertain_without_retrying_the_send(): void
    {
        $user = User::factory()->active()->create();
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->once()->andReturnTrue();
        $sender->shouldReceive('send')
            ->once()
            ->andReturn(PhoneVerificationSendResult::accepted());
        $this->app->instance(PhoneVerificationSender::class, $sender);

        PhoneVerificationDispatch::updating(function (PhoneVerificationDispatch $dispatch): void {
            if ($dispatch->status === PhoneVerificationDispatchStatus::Accepted) {
                throw new \RuntimeException('Simulated result persistence failure.');
            }
        });

        try {
            app(PhoneVerificationService::class)->start($user, '3001234567', '192.0.2.1');
            $this->fail('The simulated persistence failure should propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated result persistence failure.', $exception->getMessage());
        }

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $attempt = $dispatch->attempts()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Sending, $dispatch->status);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::InFlight, $attempt->outcome);

        $this->travel(3)->minutes();
        app(PhoneVerificationDispatchProcessor::class)->processBatch(20);

        $dispatch->refresh();
        $attempt->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->status);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::Uncertain, $attempt->outcome);
        $this->assertNull($dispatch->encrypted_code);
        Http::assertNothingSent();
    }

    public function test_expired_uncertainty_requires_explicit_closure_before_a_new_code_can_be_queued(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $dispatch->forceFill([
            'status' => PhoneVerificationDispatchStatus::Uncertain,
            'encrypted_code' => null,
            'lease_expires_at' => null,
            'uncertain_at' => now(),
        ])->save();
        $attempt = new PhoneVerificationDispatchAttempt;
        $attempt->forceFill([
            'phone_verification_dispatch_id' => $dispatch->getKey(),
            'attempt_uuid' => (string) Str::uuid(),
            'attempt_number' => 1,
            'outcome' => PhoneVerificationDispatchAttemptOutcome::Uncertain,
            'failure_code' => 'provider_status_unconfirmed',
            'started_at' => now(),
            'completed_at' => now(),
        ])->save();

        $this->artisan('phone-verification:close-expired-uncertain', [
            'dispatchUuid' => $dispatch->uuid,
            'operator' => 'ops-user-42',
            'reference' => 'INC-456',
            '--confirm-no-active-worker' => true,
        ])->assertExitCode(1);
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->fresh()->status);

        $this->travel(1)->minute();
        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertSessionHasErrors('code');
        $this->assertSame(1, PhoneVerificationChallenge::query()->count());

        $this->travel(11)->minutes();
        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertSessionHasErrors('code');
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->fresh()->status);

        $this->artisan('phone-verification:close-expired-uncertain', [
            'dispatchUuid' => $dispatch->uuid,
            'operator' => 'ops-user-42',
            'reference' => 'INC-456',
        ])->assertExitCode(1);
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->fresh()->status);

        $this->artisan('phone-verification:close-expired-uncertain', [
            'dispatchUuid' => $dispatch->uuid,
            'operator' => 'ops-user-42',
            'reference' => 'INC-456',
            '--confirm-no-active-worker' => true,
        ])->assertExitCode(0);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::UncertainClosed, $dispatch->status);
        $this->assertSame('ops-user-42', $dispatch->uncertainty_closed_by);
        $this->assertSame('INC-456', $dispatch->uncertainty_closure_reference);
        $this->assertNotNull($dispatch->uncertainty_closed_at);
        $this->assertNull($dispatch->accepted_at);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::Uncertain, $attempt->fresh()->outcome);
        $this->assertSame(PhoneVerificationChallengeStatus::Expired, $dispatch->challenge->fresh()->status);

        $this->artisan('phone-verification:close-expired-uncertain', [
            'dispatchUuid' => $dispatch->uuid,
            'operator' => 'another-operator',
            'reference' => 'INC-999',
            '--confirm-no-active-worker' => true,
        ])->assertExitCode(1);
        $this->assertSame('INC-456', $dispatch->fresh()->uncertainty_closure_reference);

        $this->travel(4)->minutes();
        $this->actingAs($user)
            ->post(route('profile.phone.resend'), $this->contactPayload($user))
            ->assertRedirect(route('profile.phone'));

        $this->assertSame(2, PhoneVerificationChallenge::query()->count());
        $this->assertSame(2, PhoneVerificationDispatch::query()->count());
        $this->assertSame(PhoneVerificationDispatchStatus::Queued, PhoneVerificationDispatch::query()->latest('id')->firstOrFail()->status);
        Http::assertNothingSent();
    }

    public function test_expired_sending_lease_can_be_closed_without_scheduler_without_claiming_delivery(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $dispatch->forceFill([
            'status' => PhoneVerificationDispatchStatus::Sending,
            'claimed_at' => now()->subMinutes(3),
            'lease_expires_at' => now()->subMinute(),
        ])->save();
        $attempt = new PhoneVerificationDispatchAttempt;
        $attempt->forceFill([
            'phone_verification_dispatch_id' => $dispatch->getKey(),
            'attempt_uuid' => (string) Str::uuid(),
            'attempt_number' => 1,
            'outcome' => PhoneVerificationDispatchAttemptOutcome::InFlight,
            'started_at' => now()->subMinutes(3),
        ])->save();
        $this->travel(11)->minutes();

        $this->artisan('phone-verification:close-expired-uncertain', [
            'dispatchUuid' => $dispatch->uuid,
            'operator' => 'ops-user-42',
            'reference' => 'INC-457',
            '--confirm-no-active-worker' => true,
        ])->assertExitCode(0);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::UncertainClosed, $dispatch->status);
        $this->assertNull($dispatch->encrypted_code);
        $this->assertNull($dispatch->accepted_at);
        $this->assertSame(PhoneVerificationDispatchAttemptOutcome::Uncertain, $attempt->fresh()->outcome);
        $this->assertSame('worker_lease_expired', $attempt->fresh()->failure_code);
        Http::assertNothingSent();
    }

    public function test_uncertainty_closure_is_refused_while_a_worker_holds_the_user_lock(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $dispatch->forceFill([
            'status' => PhoneVerificationDispatchStatus::Uncertain,
            'encrypted_code' => null,
            'lease_expires_at' => null,
            'uncertain_at' => now(),
        ])->save();
        $dispatch->challenge->forceFill([
            'status' => PhoneVerificationChallengeStatus::Expired,
            'expires_at' => now()->subMinute(),
            'invalidated_at' => now()->subMinute(),
        ])->save();

        app(PhoneVerificationUserLock::class)->run($user->getKey(), function () use ($dispatch): void {
            $this->assertFalse(app(PhoneVerificationDispatchProcessor::class)->closeExpiredUncertainty(
                $dispatch->uuid,
                'ops-user-42',
                'INC-LOCKED',
                true,
            ));
        });

        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->fresh()->status);
        $this->assertNull($dispatch->fresh()->uncertainty_closed_at);
        Http::assertNothingSent();
    }

    public function test_process_batch_preserves_history_and_purge_command_applies_ninety_day_retention(): void
    {
        $user = User::factory()->active()->create();
        $contact = new UserPhoneContact;
        $contact->forceFill([
            'user_id' => $user->getKey(),
            'phone_e164' => '+573001234567',
            'phone_fingerprint' => str_repeat('a', 64),
            'sms_auth_consent' => true,
        ])->save();
        $dispatches = [];

        foreach ([
            [
                'status' => PhoneVerificationDispatchStatus::Cancelled,
                'age_days' => 100,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::NotSent,
            ],
            [
                'status' => PhoneVerificationDispatchStatus::Uncertain,
                'age_days' => 100,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::Uncertain,
            ],
            [
                'status' => PhoneVerificationDispatchStatus::UncertainClosed,
                'age_days' => 100,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::Uncertain,
            ],
            [
                'status' => PhoneVerificationDispatchStatus::Rejected,
                'age_days' => 89,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::Rejected,
            ],
            [
                'status' => PhoneVerificationDispatchStatus::Queued,
                'age_days' => 100,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::InFlight,
            ],
            [
                'status' => PhoneVerificationDispatchStatus::Sending,
                'age_days' => 100,
                'outcome' => PhoneVerificationDispatchAttemptOutcome::InFlight,
            ],
        ] as $status) {
            $ageDays = $status['age_days'];
            $dispatchStatus = $status['status'];
            $challenge = new PhoneVerificationChallenge;
            $challenge->forceFill([
                'user_phone_contact_id' => $contact->getKey(),
                'status' => PhoneVerificationChallengeStatus::Expired,
                'code_hash' => str_repeat('b', 64),
                'expires_at' => now()->subDays($ageDays),
                'invalidated_at' => now()->subDays($ageDays),
            ])->save();
            $dispatch = new PhoneVerificationDispatch;
            $dispatch->forceFill([
                'uuid' => (string) Str::uuid(),
                'phone_verification_challenge_id' => $challenge->getKey(),
                'status' => $dispatchStatus,
                'encrypted_code' => null,
                'available_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Queued
                    ? now()->addDay()
                    : now()->subDays($ageDays),
                'claimed_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Sending
                    ? now()->subDays($ageDays)
                    : null,
                'lease_expires_at' => $dispatchStatus === PhoneVerificationDispatchStatus::Sending
                    ? now()->addMinutes(10)
                    : null,
                'uncertain_at' => in_array($dispatchStatus, [
                    PhoneVerificationDispatchStatus::Uncertain,
                    PhoneVerificationDispatchStatus::UncertainClosed,
                ], true) ? now()->subDays(100) : null,
                'uncertainty_closed_at' => $dispatchStatus === PhoneVerificationDispatchStatus::UncertainClosed
                    ? now()->subDays(99)
                    : null,
            ])->save();
            $attempt = new PhoneVerificationDispatchAttempt;
            $attempt->forceFill([
                'phone_verification_dispatch_id' => $dispatch->getKey(),
                'attempt_uuid' => (string) Str::uuid(),
                'attempt_number' => 1,
                'outcome' => $status['outcome'],
                'failure_code' => 'retention_test',
                'started_at' => now()->subDays($ageDays),
                'completed_at' => now()->subDays($ageDays),
            ])->save();
            $updatedAt = now()->subDays($ageDays);
            DB::table('phone_verification_dispatches')
                ->where('id', $dispatch->getKey())
                ->update([
                    'created_at' => $updatedAt,
                    'updated_at' => $updatedAt,
                ]);
            $dispatches[$dispatchStatus->value] = [
                'dispatch' => $dispatch,
                'attempt' => $attempt,
            ];
        }

        $this->bindSender(processInline: false);
        $queuedUser = User::factory()->active()->create();
        $this->registerPhone($queuedUser, '3112345678');

        $counts = app(PhoneVerificationDispatchProcessor::class)->processBatch(20);

        $this->assertSame(1, $counts['accepted']);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Cancelled->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatch_attempts', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Cancelled->value]['attempt']->getKey(),
        ]);
        $this->assertCount(1, $this->sentMessages);

        $this->artisan('phone-verification:purge-dispatch-history')
            ->expectsOutputToContain('Purged 1 terminal SMS dispatches older than 90 days.')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Cancelled->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseMissing('phone_verification_dispatch_attempts', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Cancelled->value]['attempt']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Uncertain->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::UncertainClosed->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Rejected->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Queued->value]['dispatch']->getKey(),
        ]);
        $this->assertDatabaseHas('phone_verification_dispatches', [
            'id' => $dispatches[PhoneVerificationDispatchStatus::Sending->value]['dispatch']->getKey(),
        ]);
        Http::assertNothingSent();
    }

    public function test_deactivate_phone_revokes_consent_and_marks_inactive(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $this->sentMessages[0]['code']))
            ->assertRedirect(route('profile.phone'));

        $contact = UserPhoneContact::query()->firstOrFail();
        $this->assertTrue($contact->is_active);
        $this->assertTrue($contact->sms_auth_consent);
        $this->assertNull($contact->sms_auth_revoked_at);

        $this->actingAs($user)
            ->post(route('profile.phone.deactivate'), $this->contactPayload($user))
            ->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'El teléfono fue desactivado y ya no se utilizará para autenticación SMS.');

        $contact->refresh();
        $this->assertFalse($contact->is_active);
        $this->assertFalse($contact->sms_auth_consent);
        $this->assertNotNull($contact->sms_auth_revoked_at);
    }

    public function test_deactivate_phone_cancels_open_challenges(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $this->sentMessages[0]['code']));

        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = new PhoneVerificationChallenge;
        $challenge->forceFill([
            'user_phone_contact_id' => $contact->getKey(),
            'status' => PhoneVerificationChallengeStatus::Pending,
            'code_hash' => str_repeat('a', 64),
            'expires_at' => now()->addMinutes(10),
            'sent_at' => now(),
        ])->save();

        $this->actingAs($user)->post(route('profile.phone.deactivate'), $this->contactPayload($user));

        $challenge->refresh();
        $this->assertSame(PhoneVerificationChallengeStatus::Invalidated, $challenge->status);
        $this->assertNotNull($challenge->invalidated_at);
    }

    public function test_deactivate_phone_requires_authentication(): void
    {
        $this->post(route('profile.phone.deactivate'))
            ->assertRedirect(route('login'));
    }

    public function test_deactivate_prevents_sms_2fa_on_next_login(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->actingAs($user)
            ->post(route('profile.phone.verify'), $this->verificationPayload($user, $this->sentMessages[0]['code']));

        $contact = UserPhoneContact::query()->firstOrFail();
        $this->actingAs($user)->post(route('profile.phone.deactivate'), $this->contactPayload($user));

        $contact->refresh();
        $this->assertFalse($contact->is_active);
        $this->assertFalse($contact->sms_auth_consent);

        $verifiedContact = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereNotNull('verified_at')
            ->where('is_active', true)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->first();

        $this->assertNull($verifiedContact);
    }

    public function test_expired_queued_dispatch_is_expired_without_sending(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $this->app->forgetInstance(PhoneVerificationSender::class);
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));

        $this->travel(11)->minutes();
        $this->artisan('phone-verification:process-dispatches --batch=20')->assertExitCode(0);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Expired, $dispatch->status);
        $this->assertNull($dispatch->encrypted_code);
        $this->assertSame(PhoneVerificationChallengeStatus::Expired, $challenge->status);
        Http::assertNothingSent();
    }

    public function test_inalambria_failure_is_normalized_and_does_not_mark_challenge_sent_or_log_sensitive_data(): void
    {
        $user = User::factory()->active()->create();
        $this->configureInalambriaSender();
        $handler = $this->useInstrumentationLogHandler();
        $verificationCode = null;
        Http::fake([
            'https://rest.inalambria.com/token' => Http::response([
                'access_token' => 'private-bearer-token',
                'expires_in' => 14400,
            ]),
            'https://rest.inalambria.com/mtmessage' => function (HttpRequest $request) use (&$verificationCode) {
                preg_match('/\b(\d{6})\b/', $request->data()['MessageText'], $matches);
                $verificationCode = $matches[1] ?? null;

                return Http::response([
                    'error' => 'private provider response',
                ], 503);
            },
        ]);
        Cache::flush();
        $this->app->forgetInstance(PhoneVerificationSender::class);

        $response = $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ]);

        $response->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'Se solicitó el envío del código. El número anterior continúa activo hasta completar la verificación.');

        Http::assertNothingSent();
        $this->artisan('phone-verification:process-dispatches --batch=20')->assertExitCode(0);
        Http::assertSentCount(2);
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertSame(PhoneVerificationChallengeStatus::Pending, $challenge->status);
        $this->assertNull($challenge->sent_at);
        $this->assertSame(
            PhoneVerificationDispatchStatus::Uncertain,
            PhoneVerificationDispatch::query()->firstOrFail()->status,
        );
        $this->assertNotNull($verificationCode);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('573001234567', $logOutput);
        $this->assertStringNotContainsString((string) $verificationCode, $logOutput);
        $this->assertStringNotContainsString('test-password', $logOutput);
        $this->assertStringNotContainsString('private-bearer-token', $logOutput);
        $this->assertStringNotContainsString('private provider response', $logOutput);
    }

    public function test_resend_cannot_use_another_users_pending_contact(): void
    {
        $owner = User::factory()->active()->create();
        $anotherUser = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($owner, '3001234567');
        $challengeCount = PhoneVerificationChallenge::query()->count();

        $response = $this->actingAs($anotherUser)->post(route('profile.phone.resend'), [
            'contact_id' => UserPhoneContact::query()->value('id'),
        ]);

        $response->assertSessionHasErrors('contact_id');
        $this->assertSame($challengeCount, PhoneVerificationChallenge::query()->count());
        $this->assertCount(1, $this->sentMessages);
        $contact = UserPhoneContact::query()->firstOrFail();
        $this->assertSame((int) $owner->getKey(), (int) $contact->user_id);
        $this->assertTrue($contact->sms_auth_consent);
    }

    public function test_keeps_the_old_phone_active_until_a_replacement_is_verified(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->verifyPhone($user, $this->sentMessages[0]['code'])
            ->assertRedirect(route('profile.phone'));
        $oldContact = UserPhoneContact::query()->firstOrFail();
        $this->travel(2)->minutes();

        $this->registerPhone($user, '3112345678')
            ->assertRedirect(route('profile.phone'));

        $this->assertTrue($oldContact->fresh()->is_active);
        $this->assertFalse(UserPhoneContact::query()->latest('id')->firstOrFail()->is_active);

        $this->verifyPhone($user, $this->sentMessages[1]['code'])
            ->assertRedirect(route('profile.phone'));

        $this->assertFalse($oldContact->fresh()->is_active);
        $this->assertTrue(UserPhoneContact::query()->latest('id')->firstOrFail()->is_active);
    }

    public function test_replacing_a_pending_phone_invalidates_its_old_challenge(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $oldChallenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->travel(1)->minute();

        $this->registerPhone($user, '3112345678')
            ->assertRedirect(route('profile.phone'));

        $this->assertNotNull($oldChallenge->fresh()->invalidated_at);
        $this->assertSame(2, UserPhoneContact::query()->count());
        $this->assertSame('+573112345678', UserPhoneContact::query()->latest('id')->firstOrFail()->phone_e164);
        $this->assertFalse(UserPhoneContact::query()->oldest('id')->firstOrFail()->sms_auth_consent);
    }

    public function test_registering_another_phone_requires_explicit_pending_contact_selection(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->travel(1)->minute();

        $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3112345678',
            'sms_auth_consent' => '1',
        ])->assertSessionHasErrors('replace_contact_id');

        $this->assertSame(1, UserPhoneContact::query()->count());
        $this->assertTrue($contact->fresh()->sms_auth_consent);
        $this->assertNull($contact->fresh()->sms_auth_revoked_at);
        $this->assertNull($challenge->fresh()->invalidated_at);
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_revokes_consent_and_deactivates_the_verified_phone(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->verifyPhone($user, $this->sentMessages[0]['code'])
            ->assertRedirect(route('profile.phone'));

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), $this->contactPayload($user, ['sms_auth_consent' => false]))
            ->assertRedirect(route('profile.phone'))
            ->assertSessionHas('success', 'La autorización para SMS de autenticación fue revocada.');

        $contact = UserPhoneContact::query()->firstOrFail();

        $this->assertTrue($contact->verified_at !== null);
        $this->assertFalse($contact->sms_auth_consent);
        $this->assertFalse($contact->is_active);
        $this->assertNotNull($contact->sms_auth_revoked_at);
    }

    public function test_revoking_consent_while_a_phone_is_pending_invalidates_its_code(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $pendingProfile = $this->actingAs($user)->get(route('profile.phone'));

        $pendingProfile->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pendingPhones.0.maskedNumber', '+57 *** *** **67')
                ->where('pendingPhones.0.smsAuthConsent', true))
            ->assertDontSee('+573001234567');

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), $this->contactPayload($user, ['sms_auth_consent' => false]))
            ->assertRedirect(route('profile.phone'));

        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();

        $this->assertFalse($contact->sms_auth_consent);
        $this->assertFalse($contact->is_active);
        $this->assertSame(PhoneVerificationChallengeStatus::Invalidated, $challenge->status);
        $this->assertNotNull($challenge->invalidated_at);

        $this->actingAs($user)->get(route('profile.phone'))
            ->assertInertia(fn ($page) => $page->where('pendingPhones', []));
    }

    public function test_revoked_verified_phone_is_history_not_the_current_phone(): void
    {
        $user = User::factory()->active()->create();
        $contact = $this->createContact($user, '3001234567', [
            'verified_at' => now()->subDay(),
            'sms_auth_consent' => false,
            'sms_auth_revoked_at' => now()->subHour(),
        ]);

        $this->actingAs($user)->get(route('profile.phone'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activePhone', null)
                ->where('pendingPhones', [])
                ->where('historicalPhones.0.id', (int) $contact->getKey())
                ->where('historicalPhones.0.verified', true)
                ->where('historicalPhones.0.revoked', true))
            ->assertDontSee('+573001234567');

        $this->assertModelExists($contact);
        $this->assertFalse($contact->fresh()->is_active);
    }

    public function test_revoking_consent_changes_only_the_selected_contact(): void
    {
        $user = User::factory()->active()->create();
        $firstContact = $this->createContact($user, '3001234567', [
            'verified_at' => now()->subDay(),
            'is_active' => true,
        ]);
        $secondContact = $this->createContact($user, '3112345678', [
            'verified_at' => now()->subDay(),
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), [
                'contact_id' => $firstContact->getKey(),
                'sms_auth_consent' => false,
            ])
            ->assertRedirect(route('profile.phone'));

        $this->assertFalse($firstContact->fresh()->sms_auth_consent);
        $this->assertFalse($firstContact->fresh()->is_active);
        $this->assertNotNull($firstContact->fresh()->sms_auth_revoked_at);
        $this->assertTrue($secondContact->fresh()->sms_auth_consent);
        $this->assertTrue($secondContact->fresh()->is_active);
        $this->assertNull($secondContact->fresh()->sms_auth_revoked_at);
    }

    public function test_revoking_one_pending_contact_does_not_change_another_pending_contact(): void
    {
        $user = User::factory()->active()->create();
        $firstContact = $this->createContact($user, '3001234567');
        $secondContact = $this->createContact($user, '3112345678');
        $firstChallenge = $this->createChallenge($firstContact, '123456');
        $secondChallenge = $this->createChallenge($secondContact, '654321');
        $firstDispatch = $this->createQueuedDispatch($firstChallenge);
        $secondDispatch = $this->createQueuedDispatch($secondChallenge);

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), [
                'contact_id' => $firstContact->getKey(),
                'sms_auth_consent' => false,
            ])
            ->assertRedirect(route('profile.phone'));

        $this->assertFalse($firstContact->fresh()->sms_auth_consent);
        $this->assertNotNull($firstContact->fresh()->sms_auth_revoked_at);
        $this->assertSame(PhoneVerificationChallengeStatus::Invalidated, $firstChallenge->fresh()->status);
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $firstDispatch->fresh()->status);
        $this->assertTrue($secondContact->fresh()->sms_auth_consent);
        $this->assertNull($secondContact->fresh()->sms_auth_revoked_at);
        $this->assertSame(PhoneVerificationChallengeStatus::Pending, $secondChallenge->fresh()->status);
        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $secondDispatch->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_verification_uses_the_contact_id_submitted_with_its_code(): void
    {
        $user = User::factory()->active()->create();
        $firstContact = $this->createContact($user, '3001234567');
        $secondContact = $this->createContact($user, '3112345678');
        $this->createChallenge($firstContact, '123456');
        $this->createChallenge($secondContact, '654321');

        $this->actingAs($user)->post(route('profile.phone.verify'), [
            'contact_id' => $secondContact->getKey(),
            'code' => '654321',
        ])->assertRedirect(route('profile.phone'));

        $this->assertNull($firstContact->fresh()->verified_at);
        $this->assertFalse($firstContact->fresh()->is_active);
        $this->assertNotNull($secondContact->fresh()->verified_at);
        $this->assertTrue($secondContact->fresh()->is_active);
    }

    public function test_another_user_cannot_revoke_or_deactivate_a_contact(): void
    {
        $owner = User::factory()->active()->create();
        $anotherUser = User::factory()->active()->create();
        $contact = $this->createContact($owner, '3001234567');

        $this->actingAs($anotherUser)
            ->patch(route('profile.phone.consent'), [
                'contact_id' => $contact->getKey(),
                'sms_auth_consent' => false,
            ])
            ->assertSessionHasErrors('contact_id');

        $this->actingAs($anotherUser)
            ->post(route('profile.phone.deactivate'), ['contact_id' => $contact->getKey()])
            ->assertSessionHasErrors('contact_id');

        $this->actingAs($anotherUser)->post(route('profile.phone.store'), [
            'phone' => '3112345678',
            'sms_auth_consent' => '1',
            'replace_contact_id' => $contact->getKey(),
        ])->assertSessionHasErrors('replace_contact_id');

        $this->assertTrue($contact->fresh()->sms_auth_consent);
        $this->assertNull($contact->fresh()->sms_auth_revoked_at);
        Http::assertNothingSent();
    }

    public function test_does_not_allow_consent_to_activate_an_unverified_phone(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), $this->contactPayload($user, ['sms_auth_consent' => true]))
            ->assertSessionHasErrors([
                'sms_auth_consent' => 'Primero debes verificar la propiedad de un número.',
            ]);

        $this->assertFalse(UserPhoneContact::query()->firstOrFail()->is_active);
    }

    public function test_revoked_phone_requires_new_verification_before_it_can_be_used_again(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($user, '3001234567');
        $this->verifyPhone($user, $this->sentMessages[0]['code'])->assertRedirect(route('profile.phone'));
        $contact = UserPhoneContact::query()->firstOrFail();
        $this->updateConsent($user, (int) $contact->getKey(), false);

        $this->actingAs($user)
            ->patch(route('profile.phone.consent'), $this->contactPayload($user, ['sms_auth_consent' => true]))
            ->assertSessionHasErrors('sms_auth_consent');

        $this->assertFalse($contact->fresh()->sms_auth_consent);
        $this->assertFalse($contact->fresh()->is_active);
        $this->assertNotNull($contact->fresh()->sms_auth_revoked_at);

        $this->travel(1)->minute();
        $this->registerPhone($user, '3001234567')->assertRedirect(route('profile.phone'));
        $this->assertFalse($contact->fresh()->is_active);
        $this->verifyPhone($user, $this->sentMessages[1]['code'])->assertRedirect(route('profile.phone'));
        $this->assertTrue($contact->fresh()->is_active);
        $this->assertSame('auth-sms-v1', $contact->consent_version);
    }

    public function test_phone_records_are_isolated_between_users_and_ignore_submitted_owner_ids(): void
    {
        $owner = User::factory()->active()->create();
        $anotherUser = User::factory()->active()->create();
        $this->bindSender();
        $this->registerPhone($owner, '3001234567');

        $profile = $this->actingAs($anotherUser)->get(route('profile.phone'));

        $profile->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('activePhone', null)
                ->where('pendingPhones', [])
                ->where('historicalPhones', []))
            ->assertDontSee('+573001234567');

        $this->actingAs($anotherUser)
            ->post(route('profile.phone.verify'), [
                'contact_id' => UserPhoneContact::query()->where('user_id', $owner->getKey())->value('id'),
                'code' => $this->sentMessages[0]['code'],
            ])
            ->assertSessionHasErrors('contact_id');

        $this->assertNull(UserPhoneContact::query()->firstOrFail()->verified_at);

        $this->actingAs($anotherUser)->post(route('profile.phone.store'), [
            'phone' => '3112345678',
            'sms_auth_consent' => '1',
            'user_id' => $owner->getKey(),
        ])->assertRedirect(route('profile.phone'));

        $this->assertSame(2, UserPhoneContact::query()->count());
        $this->assertSame(
            (int) $anotherUser->getKey(),
            (int) UserPhoneContact::query()->latest('id')->value('user_id'),
        );
    }

    public function test_allows_the_same_phone_number_to_be_shared_by_different_users(): void
    {
        $firstUser = User::factory()->active()->create();
        $secondUser = User::factory()->active()->create();
        $this->bindSender();

        $this->registerPhone($firstUser, '3001234567')->assertRedirect(route('profile.phone'));
        $this->registerPhone($secondUser, '3001234567')->assertRedirect(route('profile.phone'));

        $contacts = UserPhoneContact::query()->orderBy('user_id')->get();

        $this->assertCount(2, $contacts);
        $this->assertSame($contacts[0]->phone_fingerprint, $contacts[1]->phone_fingerprint);
        $this->assertSame('+573001234567', $contacts[0]->phone_e164);
        $this->assertSame('+573001234567', $contacts[1]->phone_e164);
    }

    public function test_hides_delivery_exceptions_and_retains_uncertain_dispatch_state(): void
    {
        $user = User::factory()->active()->create();
        $sensitiveDetails = '+573001234567-123456';
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->andReturnTrue();
        $sender->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException($sensitiveDetails));
        $this->app->instance(PhoneVerificationSender::class, $sender);

        $response = $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ]);

        $response->assertRedirect(route('profile.phone'))
            ->assertSessionHas('error', 'No fue posible enviar el código. Inténtalo más tarde.')
            ->assertDontSee($sensitiveDetails);

        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $this->assertSame(PhoneVerificationChallengeStatus::Pending, $challenge->status);
        $this->assertNull($challenge->invalidated_at);
        $this->assertNull($challenge->sent_at);
        $this->assertSame(
            PhoneVerificationDispatchStatus::Uncertain,
            PhoneVerificationDispatch::query()->firstOrFail()->status,
        );
    }

    public function test_shows_simulated_codes_only_in_the_local_profile_ui(): void
    {
        $user = User::factory()->active()->create();
        $limiter = new AtomicRateLimiter(Cache::store(), $this->app);
        $this->app->instance(AtomicRateLimiter::class, $limiter);
        $this->app->instance('env', 'local');
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ])->assertRedirect(route('profile.phone'));

        $postResponse = session('phone_verification_simulated_code');
        $this->assertIsString($postResponse);
        $this->assertSame(6, strlen($postResponse));
        $page = $this->actingAs($user)->get(route('profile.phone'));

        $page->assertOk()
            ->assertInertia(fn ($inertiaPage) => $inertiaPage
                ->where('simulatedCode', $postResponse));

        $this->actingAs($user)->post(route('profile.phone.verify'), $this->verificationPayload($user, $postResponse))
            ->assertRedirect(route('profile.phone'));
    }

    public function test_does_not_expose_simulated_codes_in_non_local_inertia_responses(): void
    {
        $user = User::factory()->active()->create();
        $this->app->instance(AtomicRateLimiter::class, Mockery::mock(AtomicRateLimiter::class));

        foreach (['testing', 'production', 'staging'] as $environment) {
            $this->app->instance('env', $environment);

            $this->actingAs($user)
                ->get(route('profile.phone'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('simulatedCode', null));
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createContact(User $user, string $phone, array $attributes = []): UserPhoneContact
    {
        $phoneE164 = '+57'.$phone;
        $contact = new UserPhoneContact;
        $contact->forceFill(array_merge([
            'user_id' => $user->getKey(),
            'phone_e164' => $phoneE164,
            'phone_fingerprint' => hash('sha256', $phoneE164),
            'verified_at' => null,
            'sms_auth_consent' => true,
            'consented_at' => now(),
            'consent_version' => 'auth-sms-v1',
            'sms_auth_revoked_at' => null,
            'is_active' => false,
        ], $attributes))->save();

        return $contact;
    }

    private function createChallenge(UserPhoneContact $contact, string $code): PhoneVerificationChallenge
    {
        $challenge = new PhoneVerificationChallenge;
        $challenge->forceFill([
            'user_phone_contact_id' => $contact->getKey(),
            'status' => PhoneVerificationChallengeStatus::Pending,
            'code_hash' => hash_hmac(
                'sha256',
                'phone-verification:'.$contact->getKey().':'.$code,
                (string) config('app.key'),
            ),
            'failed_attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'sent_at' => now(),
            'verified_at' => null,
            'invalidated_at' => null,
        ])->save();

        return $challenge;
    }

    private function createQueuedDispatch(PhoneVerificationChallenge $challenge): PhoneVerificationDispatch
    {
        $dispatch = new PhoneVerificationDispatch;
        $dispatch->forceFill([
            'uuid' => (string) Str::uuid(),
            'phone_verification_challenge_id' => $challenge->getKey(),
            'status' => PhoneVerificationDispatchStatus::Queued,
            'encrypted_code' => '123456',
            'available_at' => now(),
        ])->save();

        return $dispatch;
    }

    private function bindSender(
        bool $processInline = true,
        ?PhoneVerificationSendResult $result = null,
    ): void {
        $sender = Mockery::mock(PhoneVerificationSender::class);
        $sender->shouldReceive('shouldProcessInline')->andReturn($processInline);
        $sendResult = $result ?? PhoneVerificationSendResult::accepted();
        $sender->shouldReceive('send')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (string $phone, string $code) use ($sendResult): PhoneVerificationSendResult {
                $this->sentMessages[] = ['phone' => $phone, 'code' => $code];

                return $sendResult;
            });

        $this->app->instance(PhoneVerificationSender::class, $sender);
    }

    private function registerPhone(User $user, string $phone): TestResponse
    {
        $replaceContactId = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereNull('verified_at')
            ->where('is_active', false)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->orderByDesc('id')
            ->value('id');

        return $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => $phone,
            'sms_auth_consent' => '1',
            'replace_contact_id' => $replaceContactId,
        ]);
    }

    private function verifyPhone(User $user, string $code): TestResponse
    {
        return $this->actingAs($user)->post(
            route('profile.phone.verify'),
            $this->verificationPayload($user, $code),
        );
    }

    private function updateConsent(User $user, int $contactId, bool $consent): TestResponse
    {
        return $this->actingAs($user)->patch(route('profile.phone.consent'), [
            'contact_id' => $contactId,
            'sms_auth_consent' => $consent,
        ]);
    }

    /**
     * @return array{contact_id: int|null}
     */
    private function contactPayload(User $user, array $attributes = []): array
    {
        $contactId = UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->value('id');

        return array_merge(['contact_id' => $contactId === null ? null : (int) $contactId], $attributes);
    }

    /**
     * @return array{contact_id: int, code: string}
     */
    private function verificationPayload(User $user, string $code): array
    {
        return [
            'contact_id' => $this->pendingContactId($user),
            'code' => $code,
        ];
    }

    private function pendingContactId(User $user): int
    {
        return (int) UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereNull('verified_at')
            ->where('is_active', false)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->orderByDesc('id')
            ->firstOrFail()
            ->getKey();
    }

    private function configureInalambriaSender(): void
    {
        config([
            'cache.default' => 'array',
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => true,
            'services.inalambria.base_url' => 'https://rest.inalambria.com',
            'services.inalambria.username' => 'test-user',
            'services.inalambria.password' => 'test-password',
            'services.inalambria.connect_timeout' => 3,
            'services.inalambria.timeout' => 10,
        ]);
    }

    private function useInstrumentationLogHandler(): TestHandler
    {
        config([
            'logging.channels.phone_verification_test' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
        ]);
        Log::forgetChannel('phone_verification_test');
        Log::setDefaultDriver('phone_verification_test');

        $handler = Log::channel()->getLogger()->getHandlers()[0] ?? null;

        if (! $handler instanceof TestHandler) {
            throw new \LogicException('The phone verification test log handler was not configured.');
        }

        return $handler;
    }

    private function serializedLogOutput(TestHandler $handler): string
    {
        return json_encode(array_map(
            static fn (LogRecord $record): array => [
                'message' => $record->message,
                'context' => $record->context,
                'extra' => $record->extra,
            ],
            $handler->getRecords(),
        ), JSON_THROW_ON_ERROR);
    }

    public function test_process_batch_counts_accepted_dispatches_and_does_not_send_them_twice(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender(
            processInline: false,
            result: PhoneVerificationSendResult::accepted(httpStatus: 200, providerStatus: 0),
        );
        $this->registerPhone($user, '3001234567');

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(20);
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        $this->assertSame(1, $counts['accepted']);
        $this->assertSame(PhoneVerificationDispatchStatus::Accepted, $dispatch->status);
        $this->assertSame(
            PhoneVerificationDispatchAttemptOutcome::Accepted,
            $dispatch->attempts()->firstOrFail()->outcome,
        );

        $secondCounts = $processor->processBatch(20);

        $this->assertSame(0, $secondCounts['accepted']);
        $this->assertSame(1, $dispatch->attempts()->count());
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_process_batch_counts_rejected_dispatches_without_retrying_them(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender(
            processInline: false,
            result: PhoneVerificationSendResult::rejected('simulated_rejection'),
        );
        $this->registerPhone($user, '3001234567');

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(20);
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        $this->assertSame(1, $counts['rejected']);
        $this->assertSame(PhoneVerificationDispatchStatus::Rejected, $dispatch->status);
        $this->assertSame(
            PhoneVerificationDispatchAttemptOutcome::Rejected,
            $dispatch->attempts()->firstOrFail()->outcome,
        );

        $secondCounts = $processor->processBatch(20);

        $this->assertSame(0, $secondCounts['rejected']);
        $this->assertSame(1, $dispatch->attempts()->count());
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_process_batch_counts_uncertain_dispatches_without_retrying_them(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender(
            processInline: false,
            result: PhoneVerificationSendResult::uncertain(failureCode: 'simulated_unknown_result'),
        );
        $this->registerPhone($user, '3001234567');

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(20);
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        $this->assertSame(1, $counts['uncertain']);
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->status);
        $this->assertSame(
            PhoneVerificationDispatchAttemptOutcome::Uncertain,
            $dispatch->attempts()->firstOrFail()->outcome,
        );

        $secondCounts = $processor->processBatch(20);

        $this->assertSame(0, $secondCounts['uncertain']);
        $this->assertSame(1, $dispatch->attempts()->count());
        $this->assertCount(1, $this->sentMessages);
    }

    public function test_process_batch_counts_expired_dispatches_correctly(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender(processInline: false);
        $this->registerPhone($user, '3001234567');

        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        // Expire the challenge so the dispatch will be expired during claim
        $challenge->forceFill([
            'expires_at' => now()->subMinute(),
        ])->save();

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(20);

        $this->assertSame(1, $counts['expired']);
        $this->assertSame(0, $counts['accepted']);
        $this->assertSame(0, $counts['rejected']);
        $this->assertSame(0, $counts['uncertain']);
        $this->assertSame(0, $counts['cancelled']);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Expired, $dispatch->status);
        $this->assertCount(0, $this->sentMessages);
    }

    public function test_process_batch_counts_cancelled_dispatches_correctly(): void
    {
        $user = User::factory()->active()->create();
        $this->bindSender(processInline: false);
        $this->registerPhone($user, '3001234567');

        $contact = UserPhoneContact::query()->firstOrFail();
        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();

        // Revoke consent so the dispatch will be cancelled during claim
        $contact->forceFill([
            'sms_auth_consent' => false,
            'sms_auth_revoked_at' => now(),
        ])->save();

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(20);

        $this->assertSame(1, $counts['cancelled']);
        $this->assertSame(0, $counts['accepted']);
        $this->assertSame(0, $counts['rejected']);
        $this->assertSame(0, $counts['uncertain']);
        $this->assertSame(0, $counts['expired']);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Cancelled, $dispatch->status);
        $this->assertCount(0, $this->sentMessages);
    }
}
