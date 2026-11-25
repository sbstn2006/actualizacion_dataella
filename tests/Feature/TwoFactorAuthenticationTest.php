<?php

namespace Tests\Feature;

use App\Enums\PhoneVerificationDispatchStatus;
use App\Models\LoginSmsChallenge;
use App\Models\PhoneVerificationChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Otp\OtpEmailSender;
use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationSendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private array $sentEmailCodes = [];

    private array $sentSmsMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => true,
        ]);

        $this->sentEmailCodes = [];
        $this->sentSmsMessages = [];

        $emailSender = Mockery::mock(OtpEmailSender::class);
        $emailSender->shouldReceive('send')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (User $user, string $code): void {
                $this->sentEmailCodes[] = $code;
            });
        $this->app->instance(OtpEmailSender::class, $emailSender);

        $smsSender = Mockery::mock(PhoneVerificationSender::class);
        $smsSender->shouldReceive('shouldProcessInline')->andReturnFalse();
        $smsSender->shouldReceive('send')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (string $phone, string $code): PhoneVerificationSendResult {
                $this->sentSmsMessages[] = ['phone' => $phone, 'code' => $code];

                return PhoneVerificationSendResult::accepted();
            });
        $this->app->instance(PhoneVerificationSender::class, $smsSender);
    }

    public function test_user_without_phone_authenticates_with_email_otp_only(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'user@example.test',
            'password' => Hash::make('Secret123!'),
        ]);

        $loginResponse = $this->post(route('login.post'), [
            'email' => 'user@example.test',
            'password' => 'Secret123!',
        ]);

        $loginResponse->assertRedirect(route('otp.verify'));
        $this->assertCount(1, $this->sentEmailCodes);
        $emailCode = $this->sentEmailCodes[0];

        $verifyResponse = $this->post(route('otp.verify.post'), [
            'code' => $emailCode,
        ]);

        $verifyResponse->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('login_sms_challenges', 0);
    }

    public function test_user_with_unverified_phone_authenticates_with_email_otp_only(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'unverified-phone@example.test',
            'password' => Hash::make('Secret123!'),
        ]);

        (new UserPhoneContact)->forceFill([
            'user_id' => $user->getKey(),
            'phone_e164' => '+573001234567',
            'phone_fingerprint' => hash('sha256', '+573001234567'),
            'verified_at' => null,
            'sms_auth_consent' => true,
            'consented_at' => now(),
            'consent_version' => 'auth-sms-v1',
            'sms_auth_revoked_at' => null,
            'is_active' => false,
        ])->save();

        $this->post(route('login.post'), [
            'email' => 'unverified-phone@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.verify'));

        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('login_sms_challenges', 0);
    }

    public function test_user_with_verified_phone_but_revoked_consent_authenticates_with_email_otp_only(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'revoked-phone@example.test',
            'password' => Hash::make('Secret123!'),
        ]);

        (new UserPhoneContact)->forceFill([
            'user_id' => $user->getKey(),
            'phone_e164' => '+573001234567',
            'phone_fingerprint' => hash('sha256', '+573001234567'),
            'verified_at' => now()->subDays(5),
            'sms_auth_consent' => false,
            'consented_at' => now()->subDays(5),
            'consent_version' => 'auth-sms-v1',
            'sms_auth_revoked_at' => now()->subDay(),
            'is_active' => false,
        ])->save();

        $this->post(route('login.post'), [
            'email' => 'revoked-phone@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.verify'));

        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('login_sms_challenges', 0);
    }

    public function test_user_with_verified_phone_requires_sms_otp_after_email(): void
    {
        $user = User::factory()->active()->create([
            'email' => '2fa-user@example.test',
            'password' => Hash::make('Secret123!'),
        ]);

        $contact = $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => '2fa-user@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.verify'));

        $emailVerifyResponse = $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        // MUST NOT be authenticated yet!
        $this->assertGuest();
        $emailVerifyResponse->assertRedirect(route('otp.sms.verify'));

        // Challenge and outbox dispatch must exist
        $this->assertDatabaseCount('login_sms_challenges', 1);
        $this->assertDatabaseCount('phone_verification_dispatches', 1);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertSame((int) $user->getKey(), (int) $challenge->user_id);
        $this->assertSame((int) $contact->getKey(), (int) $challenge->user_phone_contact_id);
        $this->assertNull($challenge->consumed_at);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame((int) $challenge->getKey(), (int) $dispatch->login_sms_challenge_id);
        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $dispatch->status);

        $this->get(route('otp.sms.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'delivery_pending'));
    }

    public function test_unauthenticated_user_cannot_access_protected_routes_before_completing_2fa(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'step-jump@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        // Login + email OTP verified
        $this->post(route('login.post'), [
            'email' => 'step-jump@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        // Attempt direct access to protected routes
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/modulo/dashboard')->assertRedirect(route('login'));
        $this->get('/perfil/telefono')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_cannot_access_sms_verify_screen_without_completing_email_factor(): void
    {
        // Direct access without login
        $this->get(route('otp.sms.verify'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email']);

        $this->post(route('otp.sms.verify.post'), ['code' => '123456'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email']);
    }

    public function test_submitting_incorrect_sms_code_fails_and_increments_attempts(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'wrong-code@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'wrong-code@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        app(PhoneVerificationDispatchProcessor::class)->processBatch(10);

        $response = $this->post(route('otp.sms.verify.post'), [
            'code' => '000000',
        ]);

        $response->assertSessionHasErrors(['code' => 'El código SMS ingresado no es correcto.']);
        $this->assertGuest();

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertSame(1, $challenge->failed_attempts);
        $this->assertNull($challenge->consumed_at);
    }

    public function test_submitting_expired_sms_code_fails(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'expired-sms@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'expired-sms@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $challenge->forceFill(['expires_at' => now()->subMinute()])->save();

        $response = $this->post(route('otp.sms.verify.post'), [
            'code' => '123456',
        ]);

        $response->assertSessionHasErrors(['code']);
        $this->assertGuest();
    }

    public function test_five_failed_sms_attempts_locks_access(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'lockout@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'lockout@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        app(PhoneVerificationDispatchProcessor::class)->processBatch(10);

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('otp.sms.verify.post'), ['code' => '000000'])
                ->assertSessionHasErrors(['code' => 'El código SMS ingresado no es correcto.']);
        }

        // 5th attempt locks
        $this->post(route('otp.sms.verify.post'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => 'Se alcanzó el límite de intentos SMS. El acceso está bloqueado durante una hora.']);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertSame(5, $challenge->failed_attempts);
        $this->assertNotNull($challenge->blocked_until);
        $this->assertTrue($challenge->blocked_until->isFuture());

        // Subsequent attempt also fails
        $this->post(route('otp.sms.verify.post'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => 'Se alcanzó el límite de intentos SMS. El acceso está bloqueado durante una hora.']);
    }

    public function test_submitting_valid_sms_code_authenticates_user_and_consumes_challenge(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'valid-sms@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'valid-sms@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $dispatch->status);

        $this->assertGuest();
        $counts = app(PhoneVerificationDispatchProcessor::class)->processBatch(10);
        $this->assertSame(1, $counts['accepted']);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Accepted, $dispatch->status);
        $smsCode = $this->sentSmsMessages[0]['code'];
        $this->assertSame(6, strlen($smsCode));

        $response = $this->post(route('otp.sms.verify.post'), [
            'code' => $smsCode,
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertNotNull($challenge->consumed_at);
        $this->assertSame(0, $challenge->failed_attempts);

        // Session keys cleaned up
        $this->assertNull(session('auth.otp_user_id'));
        $this->assertNull(session('auth.sms_challenge_token'));
    }

    public function test_sms_code_cannot_be_verified_before_dispatch_is_accepted(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'pending-sms@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'pending-sms@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $challenge = LoginSmsChallenge::query()->firstOrFail();

        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $dispatch->status);
        $this->assertGuest();

        $this->post(route('otp.sms.verify.post'), ['code' => $dispatch->encrypted_code])
            ->assertSessionHasErrors([
                'code' => 'El SMS aún está pendiente de envío. Espera un momento y vuelve a intentarlo.',
            ]);

        $challenge->refresh();
        $this->assertNull($challenge->sent_at);
        $this->assertSame(0, $challenge->failed_attempts);
        $this->assertGuest();
    }

    public function test_cannot_reuse_consumed_sms_challenge(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'reuse@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'reuse@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        app(PhoneVerificationDispatchProcessor::class)->processBatch(10);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $smsCode = $this->sentSmsMessages[0]['code'];

        $this->post(route('otp.sms.verify.post'), ['code' => $smsCode])
            ->assertRedirect(route('home'));

        // Logout
        $this->post(route('logout'));
        $this->assertGuest();

        // Attempt to replay the same code with spoofed session
        session([
            'auth.otp_user_id' => $user->getKey(),
            'auth.email_factor_passed' => true,
            'auth.sms_challenge_token' => LoginSmsChallenge::query()->first()->challenge_token,
        ]);

        $this->post(route('otp.sms.verify.post'), ['code' => $smsCode])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_resending_sms_code_respects_rate_limit_and_invalidates_prior_challenge(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'resend-sms@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'resend-sms@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $firstChallenge = LoginSmsChallenge::query()->firstOrFail();

        // First resend
        $this->post(route('otp.sms.resend'))
            ->assertSessionHas('success');

        $firstChallenge->refresh();
        $this->assertNotNull($firstChallenge->invalidated_at);

        $this->assertDatabaseCount('login_sms_challenges', 2);
        $secondChallenge = LoginSmsChallenge::query()->latest('id')->firstOrFail();
        $this->assertNotSame($firstChallenge->challenge_token, $secondChallenge->challenge_token);

        // Immediate second resend hits 60s cooldown limit
        $this->post(route('otp.sms.resend'))
            ->assertSessionHasErrors(['code']);
    }

    public function test_revoking_phone_during_2fa_process_safely_terminates_login(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'revoked-during@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $contact = $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'revoked-during@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $smsCode = $dispatch->encrypted_code;

        // Concurrent revocation occurs while user is on SMS verify page
        $contact->forceFill([
            'sms_auth_consent' => false,
            'sms_auth_revoked_at' => now(),
            'is_active' => false,
        ])->save();

        // User submits the code
        $response = $this->post(route('otp.sms.verify.post'), [
            'code' => $smsCode,
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivating_phone_during_2fa_process_safely_terminates_login(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'deactivated-during@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $contact = $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'deactivated-during@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $smsCode = $dispatch->encrypted_code;

        // Phone is deactivated (is_active = false) while user is on SMS verify page
        $contact->forceFill([
            'is_active' => false,
        ])->save();

        // User submits the code
        $response = $this->post(route('otp.sms.verify.post'), [
            'code' => $smsCode,
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_outbox_processor_processes_login_sms_dispatches_cleanly(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'processor-test@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $this->post(route('login.post'), [
            'email' => 'processor-test@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Queued, $dispatch->status);

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(10);

        $this->assertSame(1, $counts['accepted']);
        $this->assertSame(0, $counts['rejected']);

        $dispatch->refresh();
        $this->assertSame(PhoneVerificationDispatchStatus::Accepted, $dispatch->status);
        $this->assertNotNull($dispatch->accepted_at);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertNotNull($challenge->sent_at);
        $this->assertCount(1, $this->sentSmsMessages);
        $this->assertSame('+573001234567', $this->sentSmsMessages[0]['phone']);
    }

    public function test_outbox_processor_handles_uncertain_result_without_auto_retry(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'uncertain-test@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        // Swap sender to return uncertain result
        $uncertainSender = Mockery::mock(PhoneVerificationSender::class);
        $uncertainSender->shouldReceive('shouldProcessInline')->andReturnFalse();
        $uncertainSender->shouldReceive('send')
            ->andReturnUsing(function (string $phone, string $code): PhoneVerificationSendResult {
                $this->sentSmsMessages[] = ['phone' => $phone, 'code' => $code];

                return PhoneVerificationSendResult::uncertain(failureCode: 'timeout');
            });
        $this->app->instance(PhoneVerificationSender::class, $uncertainSender);

        $this->post(route('login.post'), [
            'email' => 'uncertain-test@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $processor = app(PhoneVerificationDispatchProcessor::class);
        $counts = $processor->processBatch(10);

        $this->assertSame(0, $counts['accepted']);
        $this->assertSame(1, $counts['uncertain']);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Uncertain, $dispatch->status);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertNull($challenge->sent_at);
        $this->get(route('otp.sms.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'delivery_uncertain'));
        $this->post(route('otp.sms.verify.post'), ['code' => $this->sentSmsMessages[0]['code']])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($challenge->fresh()->consumed_at);
        $this->assertSame(0, $challenge->fresh()->failed_attempts);

        // Running processor again must NOT retry uncertain dispatch
        $secondCounts = $processor->processBatch(10);
        $this->assertSame(0, $secondCounts['uncertain']);
        $this->assertSame(0, $secondCounts['accepted']);
    }

    public function test_rejected_sms_dispatch_cannot_complete_login(): void
    {
        $user = User::factory()->active()->create([
            'email' => 'rejected-sms@example.test',
            'password' => Hash::make('Secret123!'),
        ]);
        $this->createVerifiedContact($user, '+573001234567');

        $rejectedSender = Mockery::mock(PhoneVerificationSender::class);
        $rejectedSender->shouldReceive('shouldProcessInline')->andReturnFalse();
        $rejectedSender->shouldReceive('send')
            ->andReturnUsing(function (string $phone, string $code): PhoneVerificationSendResult {
                $this->sentSmsMessages[] = ['phone' => $phone, 'code' => $code];

                return PhoneVerificationSendResult::rejected('provider_rejected');
            });
        $this->app->instance(PhoneVerificationSender::class, $rejectedSender);

        $this->post(route('login.post'), [
            'email' => 'rejected-sms@example.test',
            'password' => 'Secret123!',
        ]);
        $this->post(route('otp.verify.post'), [
            'code' => $this->sentEmailCodes[0],
        ]);

        $counts = app(PhoneVerificationDispatchProcessor::class)->processBatch(10);
        $this->assertSame(1, $counts['rejected']);

        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->assertSame(PhoneVerificationDispatchStatus::Rejected, $dispatch->status);
        $this->get(route('otp.sms.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'delivery_rejected'));

        $this->post(route('otp.sms.verify.post'), ['code' => $this->sentSmsMessages[0]['code']])
            ->assertSessionHasErrors([
                'code' => 'El proveedor rechazó el envío del SMS. Solicita un nuevo código.',
            ]);

        $challenge = LoginSmsChallenge::query()->firstOrFail();
        $this->assertNull($challenge->sent_at);
        $this->assertSame(0, $challenge->failed_attempts);
        $this->assertGuest();
    }

    public function test_regression_existing_profile_phone_verification_still_works(): void
    {
        $user = User::factory()->active()->create();

        // Simulate local profile phone registration
        config(['services.phone_verification.driver' => 'simulated']);

        $response = $this->actingAs($user)->post(route('profile.phone.store'), [
            'phone' => '3001234567',
            'sms_auth_consent' => '1',
        ]);

        $response->assertRedirect(route('profile.phone'));
        $this->assertDatabaseCount('phone_verification_challenges', 1);

        $challenge = PhoneVerificationChallenge::query()->firstOrFail();
        $contact = UserPhoneContact::query()->firstOrFail();

        $this->assertSame('pending', $challenge->status->value);
        $this->assertFalse($contact->is_active);
    }

    private function createVerifiedContact(User $user, string $phoneE164): UserPhoneContact
    {
        $contact = new UserPhoneContact;
        $contact->forceFill([
            'user_id' => $user->getKey(),
            'phone_e164' => $phoneE164,
            'phone_fingerprint' => hash('sha256', $phoneE164),
            'verified_at' => now()->subDay(),
            'sms_auth_consent' => true,
            'consented_at' => now()->subDay(),
            'consent_version' => 'auth-sms-v1',
            'sms_auth_revoked_at' => null,
            'is_active' => true,
        ])->save();

        return $contact;
    }
}
