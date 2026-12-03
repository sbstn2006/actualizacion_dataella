<?php

namespace Tests\Feature;

use App\Enums\IdentityType;
use App\Enums\OtpChallengeStatus;
use App\Enums\RecordStatus;
use App\Models\Company;
use App\Models\OtpChallenge;
use App\Models\PhoneVerificationDispatch;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Auth\ColombianNit;
use App\Services\Otp\OtpChallengeService;
use App\Services\Otp\OtpEmailSender;
use App\Services\PhoneVerification\PhoneVerificationDispatchProcessor;
use App\Services\PhoneVerification\PhoneVerificationSender;
use App\Services\PhoneVerification\PhoneVerificationSendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CompanyLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $sentEmailCodes = [];

    /**
     * @var list<array{phone: string, code: string}>
     */
    private array $sentSmsMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'services.phone_verification.driver' => 'inalambria',
            'services.phone_verification.inalambria_enabled' => true,
        ]);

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

    public function test_same_email_can_log_in_to_distinct_companies_by_validated_nit(): void
    {
        $firstCompany = Company::factory()->create(['nit' => '900373913']);
        $secondCompany = Company::factory()->create(['nit' => '800197268']);
        $firstUser = $this->companyUser($firstCompany, 'same@example.test');
        $this->companyUser($secondCompany, 'same@example.test');
        $this->assertArrayNotHasKey('email_scope', $firstUser->refresh()->toArray());
        $this->assertArrayNotHasKey('email_normalized', $firstUser->refresh()->toArray());

        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => '900373913',
            'dv' => '4',
            'email' => 'same@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.channels'));

        $this->assertGuest();
        $this->assertDatabaseCount('users', 2);
        $this->get(route('otp.channels'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/ChooseOtpChannel')
                ->where('channels.email', 's***@example.test')
                ->missing('channels.sms'));
        $this->assertCount(0, $this->sentEmailCodes);

        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $this->assertCount(1, $this->sentEmailCodes);

        $verifyResponse = $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]]);
        $verifyResponse->assertRedirect(route('home'))
            ->assertSessionHas('auth.company_id', $firstCompany->getKey());

        $this->get(route('home'))->assertOk();
        $this->assertAuthenticatedAs($firstUser);
    }

    public function test_company_login_rejects_an_incorrect_nit_verification_digit(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $this->companyUser($company, 'owner@example.test');

        $this->from(route('login'))
            ->post(route('login.post'), [
                'login_type' => 'company',
                'nit' => '900373913',
                'dv' => '5',
                'email' => 'owner@example.test',
                'password' => 'Secret123!',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'dv' => 'El dígito de verificación no corresponde al NIT.',
            ]);

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_valid_nit_for_a_company_that_does_not_exist_is_rejected(): void
    {
        $company = Company::factory()->create(['nit' => '800197268']);
        $this->companyUser($company, 'owner@example.test');

        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => '900373913',
            'dv' => '4',
            'email' => 'owner@example.test',
            'password' => 'Secret123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_same_email_can_exist_in_internal_and_company_scopes(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $companyUser = $this->companyUser($company, 'shared@example.test');
        $internalUser = User::factory()->active()->internal()->create([
            'email' => 'shared@example.test',
            'password' => Hash::make('Secret123!'),
        ]);

        $this->post(route('login.post'), [
            'login_type' => 'internal',
            'email' => 'shared@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.channels'));
        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($internalUser);

        $this->post(route('logout'));
        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => '900373913',
            'dv' => '4',
            'email' => 'shared@example.test',
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.channels'));
        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[1]])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($companyUser);
        $this->assertSame($company->getKey(), session('auth.company_id'));
    }

    public function test_company_account_cannot_authenticate_as_an_internal_user(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $this->companyUser($company, 'company-only@example.test');

        $this->post(route('login.post'), [
            'login_type' => 'internal',
            'email' => 'company-only@example.test',
            'password' => 'Secret123!',
        ])->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertSame([], $this->sentEmailCodes);
    }

    public function test_company_user_cannot_log_in_using_another_company_nit(): void
    {
        $associatedCompany = Company::factory()->create(['nit' => '900373913']);
        Company::factory()->create(['nit' => '800197268']);
        $this->companyUser($associatedCompany, 'scoped@example.test');

        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => '800197268',
            'dv' => '4',
            'email' => 'scoped@example.test',
            'password' => 'Secret123!',
        ])->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertSame([], $this->sentEmailCodes);
    }

    public function test_inactive_company_cannot_start_login_or_otp(): void
    {
        $company = Company::factory()->create([
            'nit' => '900373913',
            'status' => RecordStatus::Inactive->value,
        ]);
        $this->companyUser($company, 'inactive-company@example.test');

        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => '900373913',
            'dv' => '4',
            'email' => 'inactive-company@example.test',
            'password' => 'Secret123!',
        ])->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertSame([], $this->sentEmailCodes);
    }

    public function test_selecting_email_sends_only_email_even_when_sms_is_available(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $user = $this->companyUser($company, 'channel@example.test');
        $this->verifiedPhone($user);

        $this->beginCompanyLogin($company, 'channel@example.test');
        $this->get(route('otp.channels'))
            ->assertInertia(fn ($page) => $page
                ->where('channels.email', 'c******@example.test')
                ->where('channels.sms', '+57 *** *** **67'));

        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));

        $this->assertCount(1, $this->sentEmailCodes);
        $this->assertCount(0, $this->sentSmsMessages);
        $this->assertDatabaseCount('login_sms_challenges', 0);

        $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_is_available_after_valid_credentials_even_if_not_marked_verified(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $user = $this->companyUser($company, 'test@example.test');
        $user->forceFill(['email_verified_at' => null])->save();

        $this->beginCompanyLogin($company, 'test@example.test');
        $this->assertSame([], $this->sentEmailCodes);
        $this->get(route('otp.channels'))
            ->assertInertia(fn ($page) => $page
                ->where('channels.email', 't***@example.test')
                ->missing('channels.sms'));

        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $this->assertCount(1, $this->sentEmailCodes);
        $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_selecting_sms_sends_only_sms_and_authenticates_with_one_code(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $user = $this->companyUser($company, 'sms@example.test');
        $this->verifiedPhone($user);

        $this->beginCompanyLogin($company, 'sms@example.test');
        $this->post(route('otp.channels.post'), ['channel' => 'sms'])
            ->assertRedirect(route('otp.sms.verify'));

        $this->assertCount(0, $this->sentEmailCodes);
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertDatabaseCount('login_sms_challenges', 1);
        $dispatch = PhoneVerificationDispatch::query()->firstOrFail();
        $this->app->make(PhoneVerificationDispatchProcessor::class)
            ->process((int) $dispatch->getKey());
        $this->assertCount(1, $this->sentSmsMessages);
        $this->get(route('otp.sms.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'ready'));

        $verifyResponse = $this->post(route('otp.sms.verify.post'), [
            'code' => $this->sentSmsMessages[0]['code'],
        ]);
        $verifyResponse->assertRedirect(route('home'))
            ->assertSessionHas('auth.company_id', $company->getKey());

        $this->assertAuthenticatedAs($user);
    }

    public function test_sms_is_not_an_available_channel_without_a_verified_consented_phone(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $user = $this->companyUser($company, 'no-phone@example.test');
        $this->verifiedPhone($user, verified: false);

        $this->beginCompanyLogin($company, 'no-phone@example.test');
        $this->get(route('otp.channels'))
            ->assertInertia(fn ($page) => $page
                ->has('channels.email')
                ->missing('channels.sms'));

        $this->post(route('otp.channels.post'), ['channel' => 'sms'])
            ->assertRedirect(route('otp.channels'))
            ->assertSessionHasErrors('channel');

        $this->assertCount(0, $this->sentSmsMessages);
        $this->assertDatabaseCount('login_sms_challenges', 0);
    }

    public function test_otp_endpoints_cannot_skip_channel_selection(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $this->companyUser($company, 'channel-bypass@example.test');

        $this->beginCompanyLogin($company, 'channel-bypass@example.test');
        $this->assertSame([], $this->sentEmailCodes);
        $this->assertDatabaseCount('otp_challenges', 0);

        $this->post(route('otp.verify.post'), ['code' => '123456'])
            ->assertRedirect(route('login'));
        $this->post(route('otp.sms.verify.post'), ['code' => '123456'])
            ->assertRedirect(route('login'));
        $this->post(route('otp.sms.resend'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame([], $this->sentEmailCodes);
        $this->assertCount(0, $this->sentSmsMessages);
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertDatabaseCount('login_sms_challenges', 0);
    }

    public function test_otp_challenge_cannot_be_reused_between_accounts_with_same_email(): void
    {
        $firstCompany = Company::factory()->create(['nit' => '900373913']);
        $secondCompany = Company::factory()->create(['nit' => '800197268']);
        $firstUser = $this->companyUser($firstCompany, 'duplicate@example.test');
        $secondUser = $this->companyUser($secondCompany, 'duplicate@example.test');

        $this->beginCompanyLogin($firstCompany, 'duplicate@example.test');
        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $firstChallenge = OtpChallenge::query()
            ->where('user_id', $firstUser->getKey())
            ->firstOrFail();
        $firstCode = $this->sentEmailCodes[0];

        $this->beginCompanyLogin($secondCompany, 'duplicate@example.test');
        $this->post(route('otp.channels.post'), ['channel' => 'email'])
            ->assertRedirect(route('otp.verify'));
        $secondChallenge = OtpChallenge::query()
            ->where('user_id', $secondUser->getKey())
            ->firstOrFail();
        $this->withSession([
            'auth.otp_user_id' => $secondUser->getKey(),
            'auth.otp_login_type' => 'company',
            'auth.otp_company_id' => $secondCompany->getKey(),
            'auth.otp_channel' => 'email',
            'auth.otp_challenge_token' => $firstChallenge->challenge_token,
        ])->post(route('otp.verify.post'), ['code' => $firstCode])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(0, $firstChallenge->fresh()->failed_attempts);
        $this->assertSame(0, $secondChallenge->fresh()->failed_attempts);
    }

    public function test_email_otp_rejects_wrong_and_expired_codes(): void
    {
        $company = Company::factory()->create(['nit' => '900373913']);
        $this->companyUser($company, 'expiry@example.test');
        $this->beginCompanyLogin($company, 'expiry@example.test');
        $this->post(route('otp.channels.post'), ['channel' => 'email']);

        $this->post(route('otp.verify.post'), [
            'code' => $this->differentCode($this->sentEmailCodes[0]),
        ])
            ->assertSessionHasErrors('code');

        $challenge = OtpChallenge::query()->firstOrFail();
        $this->assertSame(1, $challenge->failed_attempts);
        $challenge->forceFill(['expires_at' => now()->subSecond()])->save();

        $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(OtpChallengeStatus::Expired, $this->app
            ->make(OtpChallengeService::class)
            ->status((int) $challenge->user_id, $challenge->challenge_token));
    }

    public function test_submitted_company_id_cannot_change_the_company_bound_to_the_login_session(): void
    {
        $firstCompany = Company::factory()->create(['nit' => '900373913']);
        $otherCompany = Company::factory()->create(['nit' => '800197268']);
        $user = $this->companyUser($firstCompany, 'bound@example.test');

        $this->beginCompanyLogin($firstCompany, 'bound@example.test');
        $this->post(route('otp.channels.post'), [
            'channel' => 'email',
            'company_id' => $otherCompany->getKey(),
        ]);
        $verifyResponse = $this->post(route('otp.verify.post'), ['code' => $this->sentEmailCodes[0]]);

        $this->assertAuthenticatedAs($user);
        $verifyResponse->assertSessionHas('auth.company_id', $firstCompany->getKey());
        $this->get(route('home'))->assertOk();
    }

    public function test_colombian_nit_check_digit_matches_the_official_weighted_calculation(): void
    {
        $this->assertTrue(ColombianNit::isValid('900373913', '4'));
        $this->assertFalse(ColombianNit::isValid('900373913', '5'));
        $this->assertFalse(ColombianNit::isValid('90-0373913', '4'));
    }

    public function test_migration_rollback_refuses_global_duplicate_emails_without_changing_schema_or_data(): void
    {
        $firstCompany = Company::factory()->create();
        $secondCompany = Company::factory()->create();
        $this->companyUser($firstCompany, 'duplicate-rollback@example.test');
        $this->companyUser($secondCompany, 'duplicate-rollback@example.test');
        $migration = require database_path('migrations/2026_12_01_194044_add_company_nit_and_scoped_user_email.php');

        try {
            $migration->down();
            $this->fail('The rollback must refuse to restore global email uniqueness.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('correos duplicados', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('users', 'email_scope'));
        $this->assertTrue(Schema::hasColumn('users', 'email_normalized'));
        $this->assertDatabaseCount('users', 2);
    }

    private function beginCompanyLogin(Company $company, string $email): void
    {
        $this->post(route('login.post'), [
            'login_type' => 'company',
            'nit' => $company->nit,
            'dv' => ColombianNit::verificationDigit($company->nit),
            'email' => $email,
            'password' => 'Secret123!',
        ])->assertRedirect(route('otp.channels'));
    }

    private function companyUser(Company $company, string $email): User
    {
        $user = User::factory()->active()->create([
            'email' => $email,
            'password' => Hash::make('Secret123!'),
        ]);
        $user->forceFill([
            'company_id' => $company->getKey(),
            'identity_type' => IdentityType::CompanyEmployee,
        ])->save();

        return $user;
    }

    private function verifiedPhone(User $user, bool $verified = true): UserPhoneContact
    {
        $contact = new UserPhoneContact;
        $contact->forceFill([
            'user_id' => $user->getKey(),
            'phone_e164' => '+573001234567',
            'phone_fingerprint' => hash('sha256', '+573001234567'),
            'verified_at' => $verified ? now() : null,
            'sms_auth_consent' => true,
            'consented_at' => now(),
            'consent_version' => 'auth-sms-v1',
            'sms_auth_revoked_at' => null,
            'is_active' => $verified,
        ])->save();

        return $contact;
    }

    private function differentCode(string $code): string
    {
        return ($code[0] === '0' ? '1' : '0').substr($code, 1);
    }
}
