<?php

namespace Tests\Feature;

use App\Enums\OtpChallengeStatus;
use App\Exceptions\OtpDeliveryException;
use App\Mail\OtpCodeMail;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Services\Otp\LocalOtpEmailAdapter;
use App\Services\Otp\MasterbaseOtpEmailAdapter;
use App\Services\Otp\OtpChallengeService;
use App\Services\Otp\OtpEmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Mockery;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

/**
 * Suite de pruebas de autenticación real de DATAella.
 *
 * RefreshDatabase garantiza un estado limpio en cada test. phpunit.xml apunta
 * a MySQL; ejecutar con DB_CONNECTION=sqlite y DB_DATABASE=:memory: para aislarlos.
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $sentCodes = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => str_repeat('t', 32)]);

        $sender = Mockery::mock(OtpEmailSender::class);
        $sender->shouldReceive('send')
            ->zeroOrMoreTimes()
            ->andReturnUsing(function (User $user, string $code): void {
                $this->sentCodes[] = $code;
            });

        $this->app->instance(OtpEmailSender::class, $sender);
    }

    // ────────────────────────────────────────────────────────────────────
    // Pantalla de login
    // ────────────────────────────────────────────────────────────────────

    /** La pantalla de login es accesible para invitados. */
    public function test_login_screen_is_accessible_to_guests(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Dataella');
    }

    /** La factoría crea cuentas heredadas inactivas por defecto. */
    public function test_user_factory_creates_inactive_legacy_accounts_by_default(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isActive());
        $this->assertSame(User::INACTIVE_STATE_ID, $user->idEstado);
        $this->assertFalse($user->isFillable('idEstado'));
    }

    /** Un nuevo registro sin estado explícito queda inactivo por defecto. */
    public function test_database_defaults_new_legacy_users_to_inactive(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'New User',
            'email' => 'new-user@example.test',
            'password' => bcrypt('password'),
        ]);

        $this->assertFalse(User::findOrFail($id)->isActive());
    }

    public function test_active_legacy_user_factory_uses_the_active_state_id(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->assertSame(User::ACTIVE_STATE_ID, $user->idEstado);
        $this->assertTrue($user->isActive());
    }

    /** Un usuario ya autenticado que visita /login es redirigido al portal. */
    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)
            ->get('/login')
            ->assertRedirect(route('home'));
    }

    // ────────────────────────────────────────────────────────────────────
    // Rutas protegidas
    // ────────────────────────────────────────────────────────────────────

    /** Un invitado que accede al portal es redirigido a /login. */
    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    /** Un invitado que accede a un módulo es redirigido a /login. */
    public function test_unauthenticated_user_cannot_access_modules(): void
    {
        $this->get('/modulo/cliente')->assertRedirect('/login');
    }

    /** Un usuario autenticado puede acceder al portal. */
    public function test_authenticated_user_can_access_portal(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertStatus(200)
            ->assertSee('Dataella');
    }

    /** Un usuario autenticado sin identidad ni asignación no puede acceder a un módulo. */
    public function test_authenticated_user_without_assignment_cannot_access_module(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)
            ->get('/modulo/cliente')
            ->assertForbidden();
    }

    // ────────────────────────────────────────────────────────────────────
    // Login correcto
    // ────────────────────────────────────────────────────────────────────

    /** Credenciales válidas crean un desafío sin autenticar hasta validar el OTP. */
    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->active()->internal()->create([
            'email' => 'admin@dataella.com',
            'password' => bcrypt('secreto123'),
        ]);

        $response = $this->loginWithEmailOtp([
            'email' => 'admin@dataella.com',
            'password' => 'secreto123',
        ]);

        $response->assertRedirect(route('otp.verify'));
        $this->assertGuest();
        $code = $this->latestSentCode();
        $this->assertSame(64, strlen(OtpChallenge::query()->firstOrFail()->code_hash));
        $this->assertNotSame($code, OtpChallenge::query()->firstOrFail()->code_hash);

        $this->get(route('otp.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'ready'))
            ->assertDontSee($code);

        $this->post(route('otp.verify.post'), ['code' => $code])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_requires_an_explicit_login_type_before_otp_selection(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertSessionHasErrors('login_type');

        $this->assertGuest();
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertSame([], $this->sentCodes);
    }

    public function test_login_logs_correlated_otp_timings_without_sensitive_data(): void
    {
        $user = User::factory()->active()->internal()->create([
            'email' => 'private-login@example.test',
            'password' => bcrypt('private-login-password'),
        ]);
        $endpoint = $this->configureMasterbase();
        $handler = $this->useInstrumentationLogHandler();
        $this->app->instance(OtpEmailSender::class, $this->app->make(MasterbaseOtpEmailAdapter::class));
        Http::preventStrayRequests();
        $sentOtpCode = null;
        Http::fake([
            $endpoint => function (HttpRequest $request) use (&$sentOtpCode) {
                $messageBody = $request->data()['GeneralData']['Message']['Body']['Value'] ?? '';
                preg_match('/\b\d{6}\b/', $messageBody, $matches);
                $sentOtpCode = $matches[0] ?? null;

                return Http::response([
                    'Status' => [
                        'Code' => '200',
                        'Value' => 'OK',
                    ],
                ]);
            },
        ]);

        $response = $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'private-login-password',
        ]);

        $response->assertRedirect(route('otp.verify'));
        $this->assertGuest();
        $challenge = OtpChallenge::query()->firstOrFail();
        $this->assertNotNull($challenge->sent_at);

        $records = collect($handler->getRecords());
        $issueLog = $records->first(
            fn (LogRecord $record): bool => $record->message === 'otp.challenge.issued',
        );
        $loginLog = $records->first(
            fn (LogRecord $record): bool => $record->message === 'auth.login.completed',
        );
        $masterbaseLog = $records->first(
            fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.response',
        );

        $this->assertNotNull($issueLog);
        $this->assertNotNull($loginLog);
        $this->assertNotNull($masterbaseLog);
        $diagnosticId = $loginLog->extra['otp_diagnostic_id'] ?? null;
        $this->assertIsString($diagnosticId);
        $this->assertMatchesRegularExpression(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',
            $diagnosticId,
        );
        $this->assertSame($diagnosticId, $issueLog->extra['otp_diagnostic_id'] ?? null);
        $this->assertSame($diagnosticId, $masterbaseLog->extra['otp_diagnostic_id'] ?? null);
        $this->assertIsString($sentOtpCode);
        $this->assertNotSame($sentOtpCode, $diagnosticId);
        $this->assertIsFloat($issueLog->context['code_generation_duration_ms'] ?? null);
        $this->assertIsFloat($issueLog->context['persistence_duration_ms'] ?? null);
        $this->assertIsFloat($issueLog->context['transaction_duration_ms'] ?? null);
        $this->assertTrue($masterbaseLog->context['accepted'] ?? false);
        $this->assertIsFloat($masterbaseLog->context['request_duration_ms'] ?? null);
        $this->assertIsFloat($loginLog->context['duration_ms'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString($user->email, $logOutput);
        $this->assertStringNotContainsString('private-login-password', $logOutput);
        $this->assertStringNotContainsString($sentOtpCode, $logOutput);
        $this->assertStringNotContainsString($challenge->challenge_token, $logOutput);
        Http::assertSentCount(1);
    }

    public function test_unexpected_challenge_issue_failure_is_logged_safely_with_duration(): void
    {
        $handler = $this->useInstrumentationLogHandler();
        $diagnosticId = 'c65bc45f-1319-4b54-86ad-8c77e9db5e10';
        $missingUser = new User;
        $missingUser->setAttribute($missingUser->getKeyName(), 999999);

        try {
            Context::scope(function () use ($missingUser): void {
                $this->app->make(OtpChallengeService::class)->issue($missingUser);
            }, data: ['otp_diagnostic_id' => $diagnosticId]);

            $this->fail('Issuing a challenge for a missing user should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('OTP challenge issuance failed.', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }

        $failureLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'otp.challenge.issue_failed',
        );
        $this->assertNotNull($failureLog);
        $this->assertSame('unexpected', $failureLog->context['failure_type'] ?? null);
        $this->assertIsFloat($failureLog->context['duration_ms'] ?? null);
        $this->assertSame($diagnosticId, $failureLog->extra['otp_diagnostic_id'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('No query results', $logOutput);
        $this->assertStringNotContainsString('999999', $logOutput);
    }

    public function test_legacy_bcrypt_password_can_start_otp_authentication(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => Hash::make('legacy-password'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'legacy-password',
        ])->assertRedirect(route('otp.verify'));

        $this->assertGuest();
        $this->assertNotEmpty($this->sentCodes);
    }

    public function test_accepting_otp_email_does_not_change_expiration(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertRedirect(route('otp.verify'));

        $challenge = OtpChallenge::query()->firstOrFail();

        $this->assertNotNull($challenge->sent_at);
        $this->assertLessThanOrEqual(
            2,
            abs($challenge->expires_at->getTimestamp() - now()->addMinutes(15)->getTimestamp()),
        );
    }

    /** El acceso al portal solo se concede después de verificar el OTP. */
    public function test_user_can_access_portal_after_login(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertRedirect(route('otp.verify'));

        $this->assertGuest();
        $this->get('/')
            ->assertRedirect('/login');

        $this->post(route('otp.verify.post'), ['code' => $this->latestSentCode()]);
        $this->get('/')->assertStatus(200);
    }

    // ────────────────────────────────────────────────────────────────────
    // Login incorrecto
    // ────────────────────────────────────────────────────────────────────

    /** Una contraseña incorrecta no autentica y devuelve error. */
    public function test_user_cannot_login_with_wrong_password(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $response = $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'contraseña_incorrecta',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);
        $this->assertGuest();
        $this->assertSame([], $this->sentCodes);
    }

    public function test_password_attempt_limit_returns_429_without_exposing_credentials(): void
    {
        config(['auth.login_throttle.max_attempts' => 2]);

        $credentials = [
            'email' => 'unknown@example.test',
            'password' => 'must-not-be-reflected',
        ];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->loginWithEmailOtp($credentials)->assertSessionHasErrors('email');
        }

        $response = $this->loginWithEmailOtp($credentials);

        $response->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $response->assertDontSee($credentials['email'])
            ->assertDontSee($credentials['password']);
        $this->assertGuest();
        $this->assertSame([], $this->sentCodes);
    }

    public function test_password_attempt_limit_normalizes_email_and_counts_unknown_addresses(): void
    {
        config(['auth.login_throttle.max_attempts' => 1]);

        $this->loginWithEmailOtp([
            'email' => 'missing@example.test',
            'password' => 'wrong',
        ])->assertSessionHasErrors('email');

        $this->loginWithEmailOtp([
            'email' => 'MISSING@EXAMPLE.TEST',
            'password' => 'wrong',
        ])->assertTooManyRequests();
    }

    public function test_password_attempt_limit_is_isolated_between_ip_addresses(): void
    {
        config(['auth.login_throttle.max_attempts' => 1]);

        $credentials = [
            'email' => 'missing@example.test',
            'password' => 'wrong',
        ];

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->loginWithEmailOtp($credentials)
            ->assertSessionHasErrors('email');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->loginWithEmailOtp($credentials)
            ->assertSessionHasErrors('email');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->loginWithEmailOtp($credentials)
            ->assertTooManyRequests();
    }

    public function test_valid_password_clears_the_password_attempt_counter_before_otp(): void
    {
        config(['auth.login_throttle.max_attempts' => 2]);

        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $credentials = ['email' => $user->email, 'password' => 'secreto123'];

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'incorrecta',
        ])->assertSessionHasErrors('email');

        $this->loginWithEmailOtp($credentials)->assertRedirect(route('otp.verify'));
        $this->assertGuest();

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'incorrecta',
        ])->assertSessionHasErrors('email');
        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'incorrecta',
        ])->assertSessionHasErrors('email');
        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'incorrecta',
        ])->assertTooManyRequests();
    }

    /** Una cuenta inactiva no inicia sesión aunque la contraseña sea correcta. */
    public function test_inactive_user_cannot_login(): void
    {
        config(['auth.login_throttle.max_attempts' => 1]);

        $user = User::factory()->create([
            'email' => 'inactive@dataella.com',
            'password' => bcrypt('secreto123'),
        ]);

        $response = $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);
        $this->assertGuest();
        $this->assertSame([], $this->sentCodes);
        $this->assertDatabaseMissing('otp_challenges', ['user_id' => $user->id]);
        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertTooManyRequests();
    }

    public function test_user_can_verify_a_valid_code_only_once(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertRedirect(route('otp.verify'));

        $token = (string) session('auth.otp_challenge_token');
        $service = $this->app->make(OtpChallengeService::class);

        $this->assertSame(
            OtpChallengeStatus::Verified,
            $service->verify((int) $user->id, $token, $this->latestSentCode()),
        );
        $this->assertSame(
            OtpChallengeStatus::Unavailable,
            $service->verify((int) $user->id, $token, $this->latestSentCode()),
        );
    }

    public function test_incorrect_code_is_rejected_without_authenticating(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        $this->post(route('otp.verify.post'), ['code' => $this->differentCode($this->latestSentCode())])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(1, OtpChallenge::query()->firstOrFail()->failed_attempts);
    }

    public function test_verification_rejects_missing_pending_challenges(): void
    {
        $this->get(route('otp.verify'))
            ->assertRedirect(route('login'));

        $this->post(route('otp.verify.post'), ['code' => '123456'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_invalid_code_input_is_not_flashed_to_the_session(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        $this->post(route('otp.verify.post'), ['code' => '123'])
            ->assertSessionHasErrors('code');

        $this->assertFalse(session()->has('_old_input.code'));
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);
        $this->travel(15)->minutes();

        $this->get(route('otp.verify'))
            ->assertInertia(fn ($page) => $page->where('status', 'expired'));

        $this->post(route('otp.verify.post'), ['code' => $this->latestSentCode()])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_fifth_incorrect_code_locks_access_for_one_hour(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->post(route('otp.verify.post'), [
                'code' => $this->differentCode($this->latestSentCode()),
            ]);

            $response->assertSessionHasErrors('code');
        }

        $challenge = OtpChallenge::query()->firstOrFail();
        $this->assertSame(5, $challenge->failed_attempts);
        $this->assertLessThanOrEqual(
            2,
            abs($challenge->blocked_until->getTimestamp() - now()->addHour()->getTimestamp()),
        );

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertTooManyRequests();
        $this->assertCount(1, $this->sentCodes);
        $this->travel(61)->seconds();
        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertSessionHasErrors([
            'email' => 'El acceso está bloqueado temporalmente. Intenta nuevamente más tarde.',
        ]);
        $this->assertSame(5, OtpChallenge::query()->firstOrFail()->failed_attempts);
    }

    public function test_lock_expiry_allows_a_new_challenge_without_preserving_old_attempts(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('otp.verify.post'), [
                'code' => $this->differentCode($this->latestSentCode()),
            ]);
        }

        $this->travel(60)->minutes();
        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertRedirect(route('otp.verify'));

        $this->assertSame(0, OtpChallenge::query()->firstOrFail()->failed_attempts);
        $this->post(route('otp.verify.post'), ['code' => $this->latestSentCode()])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_new_challenge_invalidates_the_previous_code_without_resetting_attempts(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $credentials = ['email' => $user->email, 'password' => 'secreto123'];
        $this->loginWithEmailOtp($credentials);
        $oldCode = $this->latestSentCode();
        $this->post(route('otp.verify.post'), [
            'code' => $this->differentCode($this->latestSentCode()),
        ]);

        $this->travel(61)->seconds();
        $this->loginWithEmailOtp($credentials)->assertRedirect(route('otp.verify'));
        $newCode = $this->latestSentCode();

        $this->post(route('otp.verify.post'), ['code' => $oldCode])
            ->assertSessionHasErrors('code');
        $this->assertSame(2, OtpChallenge::query()->firstOrFail()->failed_attempts);

        $this->post(route('otp.verify.post'), ['code' => $newCode])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_repeated_login_during_otp_cooldown_does_not_replace_the_active_challenge(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $credentials = ['email' => $user->email, 'password' => 'secreto123'];

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->loginWithEmailOtp($credentials)
            ->assertRedirect(route('otp.verify'));
        $challenge = OtpChallenge::query()->firstOrFail();
        $originalToken = $challenge->challenge_token;

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->loginWithEmailOtp($credentials)
            ->assertTooManyRequests();

        $this->assertSame($originalToken, $challenge->fresh()->challenge_token);
        $this->assertCount(1, $this->sentCodes);
        $this->assertGuest();
    }

    public function test_otp_issue_limit_caps_codes_per_user_and_ip_within_the_window(): void
    {
        config([
            'auth.otp_issue_throttle.cooldown_seconds' => 60,
            'auth.otp_issue_throttle.max_attempts' => 3,
            'auth.otp_issue_throttle.decay_seconds' => 900,
        ]);

        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $credentials = ['email' => $user->email, 'password' => 'secreto123'];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->loginWithEmailOtp($credentials)->assertRedirect(route('otp.verify'));
            $this->travel(61)->seconds();
        }

        $challenge = OtpChallenge::query()->firstOrFail();
        $latestToken = $challenge->challenge_token;

        $this->loginWithEmailOtp($credentials)->assertTooManyRequests();

        $this->assertSame($latestToken, $challenge->fresh()->challenge_token);
        $this->assertCount(3, $this->sentCodes);
        $this->assertGuest();
    }

    public function test_otp_issue_limit_caps_activity_from_a_single_ip_across_users(): void
    {
        config(['auth.otp_issue_throttle.ip_max_attempts' => 1]);

        $firstUser = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $secondUser = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $firstUser->email,
            'password' => 'secreto123',
        ])->assertRedirect(route('otp.verify'));

        $this->loginWithEmailOtp([
            'email' => $secondUser->email,
            'password' => 'secreto123',
        ])->assertTooManyRequests();

        $this->assertDatabaseMissing('otp_challenges', ['user_id' => $secondUser->id]);
        $this->assertCount(1, $this->sentCodes);
        $this->assertGuest();
    }

    public function test_provider_failure_invalidates_challenge_and_never_authenticates(): void
    {
        $sender = Mockery::mock(OtpEmailSender::class);
        $sender->shouldReceive('send')
            ->once()
            ->andThrow(new OtpDeliveryException('Provider unavailable.'));
        $this->app->instance(OtpEmailSender::class, $sender);

        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->invalidated_at);
        $this->assertFalse(session()->has('auth.otp_challenge_token'));
    }

    public function test_deactivated_account_cannot_complete_pending_otp(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ]);

        $user->forceFill(['idEstado' => User::INACTIVE_STATE_ID])->save();

        $this->post(route('otp.verify.post'), ['code' => $this->latestSentCode()])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->invalidated_at);
    }

    public function test_local_smtp_adapter_completes_login_without_masterbase_or_http_otp_leak(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $csrfToken = str_repeat('a', 40);
        $this->app->instance('env', 'local');
        $this->app->forgetInstance(OtpEmailSender::class);
        $cacheDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dataella-auth-cache-'.bin2hex(random_bytes(8));
        $this->withSession(['_token' => $csrfToken]);
        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $cacheDirectory,
            'cache.stores.file.lock_path' => $cacheDirectory,
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.url' => null,
            'services.otp_email_driver' => 'local',
        ]);

        try {
            $this->assertTrue($this->app->environment('local'));
            $sender = $this->app->make(OtpEmailSender::class);
            $this->assertInstanceOf(LocalOtpEmailAdapter::class, $sender);
            $this->app->instance(OtpEmailSender::class, $sender);

            Mail::fake();
            Http::preventStrayRequests();

            $response = $this->loginWithEmailOtp([
                '_token' => $csrfToken,
                'email' => $user->email,
                'password' => 'secreto123',
            ]);
            $response->assertRedirect(route('otp.verify'));

            $code = null;
            Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use (&$code, $user): bool {
                $code = $mail->code;

                return $mail->hasTo($user->email);
            });

            $this->assertIsString($code);
            $response->assertRedirect(route('otp.verify'))->assertDontSee($code);
            $this->assertGuest();

            $this->post(route('otp.verify.post'), [
                '_token' => session()->token(),
                'code' => $code,
            ])
                ->assertRedirect(route('home'));
            $this->assertAuthenticatedAs($user);
        } finally {
            File::deleteDirectory($cacheDirectory);
        }
    }

    public function test_masterbase_adapter_sends_transactional_json_and_accepts_successful_api_status(): void
    {
        $user = User::factory()->active()->internal()->create();
        $endpoint = $this->configureMasterbase();
        $handler = $this->useInstrumentationLogHandler();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response([
            'Data' => [
                'Mails' => [
                    ['Id' => 'sample-message-id'],
                ],
            ],
            'Service' => 'UniqueMail',
            'Version' => '2021.5.1.0',
            'TransactionId' => 'sample-transaction-id',
            'Status' => [
                'Code' => '200',
                'Value' => 'OK',
            ],
        ])]);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');

        $responseLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.response',
        );
        $this->assertNotNull($responseLog);
        $this->assertSame(200, $responseLog->context['http_status'] ?? null);
        $this->assertTrue($responseLog->context['accepted'] ?? false);
        $this->assertIsFloat($responseLog->context['request_duration_ms'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('123456', $logOutput);
        $this->assertStringNotContainsString($user->email, $logOutput);
        $this->assertStringNotContainsString('test-user', $logOutput);
        $this->assertStringNotContainsString('test-secret', $logOutput);
        $this->assertStringNotContainsString('sample-message-id', $logOutput);
        $this->assertStringNotContainsString('sample-transaction-id', $logOutput);

        Http::assertSent(function (HttpRequest $request) use ($endpoint, $user): bool {
            $payload = $request->data();
            $message = $payload['GeneralData']['Message'] ?? [];

            return $request->url() === $endpoint
                && $request->method() === 'POST'
                && $request->hasHeader('Content-Type', 'application/json')
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-user:test-secret'))
                && ($payload['GeneralData']['FromName'] ?? null) === 'DataElla'
                && ($payload['GeneralData']['From'] ?? null) === 'notifications@example.test'
                && ($payload['GeneralData']['To']['Email'] ?? null) === [$user->email]
                && ($message['Subject'] ?? null) === OtpCodeMail::SUBJECT
                && ($message['Classification'] ?? null) === 'T'
                && ($message['Body']['Format'] ?? null) === 'html'
                && str_contains($message['Body']['Value'] ?? '', '123456')
                && ! array_key_exists('basedOn', $message);
        });
    }

    public function test_masterbase_adapter_fails_closed_when_configuration_is_incomplete(): void
    {
        $user = User::factory()->active()->internal()->create();
        config([
            'services.masterbase.client' => null,
            'services.masterbase.username' => null,
            'services.masterbase.password' => null,
            'services.masterbase.from_email' => null,
        ]);
        Http::preventStrayRequests();

        $this->expectException(OtpDeliveryException::class);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');
    }

    public function test_masterbase_http_failure_does_not_authenticate_or_keep_the_pending_challenge(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $endpoint = $this->configureMasterbase();
        $handler = $this->useInstrumentationLogHandler();
        $this->app->instance(OtpEmailSender::class, $this->app->make(MasterbaseOtpEmailAdapter::class));
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(['error' => 'private response test-secret'], 503)]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertSessionHasErrors('email')
            ->assertDontSee('private response');

        $responseLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.response',
        );
        $this->assertNotNull($responseLog);
        $this->assertSame(503, $responseLog->context['http_status'] ?? null);
        $this->assertFalse($responseLog->context['accepted'] ?? true);
        $this->assertSame('http_error', $responseLog->context['failure_type'] ?? null);
        $issueLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'otp.challenge.issued',
        );
        $loginLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'auth.login.completed',
        );
        $this->assertNotNull($issueLog);
        $this->assertNotNull($loginLog);
        $diagnosticId = $loginLog->extra['otp_diagnostic_id'] ?? null;
        $this->assertIsString($diagnosticId);
        $this->assertSame($diagnosticId, $issueLog->extra['otp_diagnostic_id'] ?? null);
        $this->assertSame($diagnosticId, $responseLog->extra['otp_diagnostic_id'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString($user->email, $logOutput);
        $this->assertStringNotContainsString('secreto123', $logOutput);
        $this->assertStringNotContainsString('test-user', $logOutput);
        $this->assertStringNotContainsString('test-secret', $logOutput);
        $this->assertStringNotContainsString('private response', $logOutput);

        $this->assertGuest();
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->invalidated_at);
        $this->assertFalse(session()->has('auth.otp_challenge_token'));
    }

    public function test_masterbase_connection_failure_does_not_authenticate_or_keep_the_pending_challenge(): void
    {
        $user = User::factory()->active()->internal()->create([
            'password' => bcrypt('secreto123'),
        ]);
        $endpoint = $this->configureMasterbase();
        $handler = $this->useInstrumentationLogHandler();
        $this->app->instance(OtpEmailSender::class, $this->app->make(MasterbaseOtpEmailAdapter::class));
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::failedConnection('simulated timeout')]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'secreto123',
        ])->assertSessionHasErrors('email');

        $failureLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.request_failed',
        );
        $this->assertNotNull($failureLog);
        $this->assertNull($failureLog->context['http_status'] ?? null);
        $this->assertFalse($failureLog->context['accepted'] ?? true);
        $this->assertSame('connection', $failureLog->context['failure_type'] ?? null);
        $this->assertIsFloat($failureLog->context['request_duration_ms'] ?? null);
        $issueLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'otp.challenge.issued',
        );
        $loginLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'auth.login.completed',
        );
        $this->assertNotNull($issueLog);
        $this->assertNotNull($loginLog);
        $diagnosticId = $loginLog->extra['otp_diagnostic_id'] ?? null;
        $this->assertIsString($diagnosticId);
        $this->assertSame($diagnosticId, $issueLog->extra['otp_diagnostic_id'] ?? null);
        $this->assertSame($diagnosticId, $failureLog->extra['otp_diagnostic_id'] ?? null);

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString($user->email, $logOutput);
        $this->assertStringNotContainsString('secreto123', $logOutput);
        $this->assertStringNotContainsString('test-user', $logOutput);
        $this->assertStringNotContainsString('test-secret', $logOutput);
        $this->assertStringNotContainsString('simulated timeout', $logOutput);

        $this->assertGuest();
        $this->assertNotNull(OtpChallenge::query()->firstOrFail()->invalidated_at);
        $this->assertFalse(session()->has('auth.otp_challenge_token'));
    }

    public function test_unexpected_masterbase_exception_is_safely_logged_and_keeps_server_error(): void
    {
        $user = User::factory()->active()->internal()->create([
            'email' => 'private-unexpected@example.test',
            'password' => bcrypt('private-unexpected-password'),
        ]);
        $endpoint = $this->configureMasterbase();
        config(['app.debug' => false]);
        $handler = $this->useInstrumentationLogHandler();
        $this->app->instance(OtpEmailSender::class, $this->app->make(MasterbaseOtpEmailAdapter::class));
        Http::preventStrayRequests();
        Http::fake([
            $endpoint => static function (): never {
                throw new \RuntimeException(
                    'unexpected secret response private-unexpected@example.test private-unexpected-password test-secret',
                );
            },
        ]);

        $this->loginWithEmailOtp([
            'email' => $user->email,
            'password' => 'private-unexpected-password',
        ])->assertServerError();

        $failureLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.request_failed',
        );
        $loginLog = collect($handler->getRecords())->first(
            fn (LogRecord $record): bool => $record->message === 'auth.login.completed',
        );
        $this->assertNotNull($failureLog);
        $this->assertSame('unexpected', $failureLog->context['failure_type'] ?? null);
        $this->assertIsFloat($failureLog->context['adapter_duration_ms'] ?? null);
        $this->assertNotNull($loginLog);
        $diagnosticId = $loginLog->extra['otp_diagnostic_id'] ?? null;
        $this->assertIsString($diagnosticId);
        $this->assertSame($diagnosticId, $failureLog->extra['otp_diagnostic_id'] ?? null);
        $this->assertSame(
            1,
            collect($handler->getRecords())
                ->filter(fn (LogRecord $record): bool => $record->message === 'masterbase.otp_email.request_failed')
                ->count(),
        );

        $logOutput = $this->serializedLogOutput($handler);
        $this->assertStringNotContainsString('unexpected secret response', $logOutput);
        $this->assertStringNotContainsString($user->email, $logOutput);
        $this->assertStringNotContainsString('private-unexpected-password', $logOutput);
        $this->assertStringNotContainsString('test-secret', $logOutput);
        $this->assertStringNotContainsString('Authorization', $logOutput);
        $this->assertGuest();
    }

    public function test_masterbase_adapter_rejects_invalid_credentials(): void
    {
        $user = User::factory()->active()->internal()->create();
        $endpoint = $this->configureMasterbase();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->expectException(OtpDeliveryException::class);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');
    }

    public function test_masterbase_adapter_rejects_api_error_status_even_when_http_is_successful(): void
    {
        $user = User::factory()->active()->internal()->create();
        $endpoint = $this->configureMasterbase();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response([
            'Status' => [
                'Code' => '403',
                'Value' => 'Unauthorized',
            ],
        ])]);

        $this->expectException(OtpDeliveryException::class);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');
    }

    public function test_masterbase_adapter_rejects_invalid_json_response(): void
    {
        $user = User::factory()->active()->internal()->create();
        $endpoint = $this->configureMasterbase();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response('not-json', 200, [
            'Content-Type' => 'application/json',
        ])]);

        $this->expectException(OtpDeliveryException::class);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');
    }

    public function test_masterbase_adapter_rejects_unexpected_json_response(): void
    {
        $user = User::factory()->active()->internal()->create();
        $endpoint = $this->configureMasterbase();
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(['accepted' => true], 200)]);

        $this->expectException(OtpDeliveryException::class);

        $this->app->make(MasterbaseOtpEmailAdapter::class)->send($user, '123456');
    }

    public function test_non_local_environment_resolves_the_masterbase_adapter(): void
    {
        $this->app->instance('env', 'production');
        config(['services.otp_email_driver' => null]);
        $this->app->forgetInstance(OtpEmailSender::class);

        $this->assertInstanceOf(
            MasterbaseOtpEmailAdapter::class,
            $this->app->make(OtpEmailSender::class),
        );
    }

    public function test_local_email_adapter_rejects_smtp_hosts_outside_loopback(): void
    {
        $user = User::factory()->active()->internal()->create();
        $adapter = $this->app->make(LocalOtpEmailAdapter::class);
        $this->app->instance('env', 'local');
        config([
            'mail.mailers.smtp.host' => 'mail.example.com',
            'mail.mailers.smtp.url' => null,
        ]);

        $this->expectException(OtpDeliveryException::class);

        $adapter->send($user, '123456');
    }

    public function test_local_email_adapter_refuses_to_send_outside_local_environment(): void
    {
        $user = User::factory()->active()->internal()->create();
        $adapter = $this->app->make(LocalOtpEmailAdapter::class);

        $this->expectException(OtpDeliveryException::class);

        $adapter->send($user, '123456');
    }

    /** Una sesión existente se invalida al desactivar la cuenta. */
    public function test_inactive_user_is_logged_out_on_next_protected_request(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)->get('/')->assertOk();

        $user->idEstado = User::INACTIVE_STATE_ID;
        $user->save();

        $this->get('/')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);

        $this->assertGuest();
        $this->get('/login')->assertOk();
    }

    /** Una sesión inactiva que visita login no queda en un ciclo de redirección. */
    public function test_inactive_session_can_reach_public_login_without_redirect_loop(): void
    {
        $user = User::factory()->active()->internal()->create();
        $this->actingAs($user);

        $user->idEstado = User::INACTIVE_STATE_ID;
        $user->save();

        $this->followingRedirects()
            ->get('/login')
            ->assertOk();

        $this->assertGuest();
    }

    /** Un correo que no existe no autentica y devuelve error. */
    public function test_user_cannot_login_with_nonexistent_email(): void
    {
        Hash::shouldReceive('check')
            ->once()
            ->with('cualquier_cosa', Mockery::type('string'))
            ->andReturnFalse();

        $response = $this->loginWithEmailOtp([
            'email' => 'noexiste@dataella.com',
            'password' => 'cualquier_cosa',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Las credenciales no coinciden con nuestros registros.',
        ]);
        $this->assertGuest();
    }

    /** Sin email no pasa la validación. */
    public function test_login_requires_email(): void
    {
        $this->loginWithEmailOtp(['password' => 'secreto123'])
            ->assertSessionHasErrors('email');
    }

    /** Sin contraseña no pasa la validación. */
    public function test_login_requires_password(): void
    {
        $this->loginWithEmailOtp(['email' => 'admin@dataella.com'])
            ->assertSessionHasErrors('password');
    }

    // ────────────────────────────────────────────────────────────────────
    // Logout real
    // ────────────────────────────────────────────────────────────────────

    /** El logout cierra la sesión y redirige a /login. */
    public function test_user_can_logout(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /** Tras el logout, el usuario ya no puede acceder al portal. */
    public function test_user_cannot_access_portal_after_logout(): void
    {
        $user = User::factory()->active()->internal()->create();

        $this->actingAs($user)->post('/logout');

        $this->get('/')->assertRedirect('/login');
    }

    /** Un invitado que hace POST a /logout es redirigido al login sin error. */
    public function test_guest_logout_redirects_to_login(): void
    {
        $this->post('/logout')
            ->assertRedirect(route('login'));
    }

    // ────────────────────────────────────────────────────────────────────
    // Datos compartidos (Inertia shared props)
    // ────────────────────────────────────────────────────────────────────

    /** El portal comparte el usuario autenticado con Inertia. */
    public function test_authenticated_user_data_is_shared_with_inertia(): void
    {
        $user = User::factory()->active()->internal()->create([
            'name' => 'María López',
            'email' => 'maria@dataella.com',
        ]);

        $response = $this->actingAs($user)->get('/');

        $response->assertInertia(
            fn ($page) => $page
                ->has('auth.user')
                ->where('auth.user.name', 'María López')
                ->where('auth.user.email', 'maria@dataella.com')
        );
    }

    /** El login no comparte datos sensibles como password o remember_token. */
    public function test_auth_shared_data_does_not_expose_sensitive_fields(): void
    {
        $user = User::factory()->active()->internal()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertInertia(
            fn ($page) => $page
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
        );
    }

    /**
     * Existing email-OTP tests explicitly select the internal login and email channel.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function loginWithEmailOtp(array $credentials): TestResponse
    {
        $response = $this->post('/login', ['login_type' => 'internal'] + $credentials);

        if ($response->headers->get('Location') === route('otp.channels')) {
            $channelPayload = ['channel' => 'email'];

            if (isset($credentials['_token'])) {
                $channelPayload['_token'] = $credentials['_token'];
            }

            return $this->post(route('otp.channels.post'), $channelPayload);
        }

        return $response;
    }

    private function latestSentCode(): string
    {
        return $this->sentCodes[array_key_last($this->sentCodes)];
    }

    private function useInstrumentationLogHandler(): TestHandler
    {
        config([
            'logging.channels.otp_instrumentation_test' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'debug',
            ],
        ]);
        Log::forgetChannel('otp_instrumentation_test');
        Log::setDefaultDriver('otp_instrumentation_test');

        $handler = Log::channel()->getLogger()->getHandlers()[0] ?? null;

        if (! $handler instanceof TestHandler) {
            throw new \LogicException('The instrumentation test log handler was not configured.');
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

    private function configureMasterbase(): string
    {
        $endpoint = 'https://api2023.masterbase.com/UniqueMail/v3/gdndataella';
        config([
            'services.masterbase.client' => 'gdndataella',
            'services.masterbase.username' => 'test-user',
            'services.masterbase.password' => 'test-secret',
            'services.masterbase.from_name' => 'DataElla',
            'services.masterbase.from_email' => 'notifications@example.test',
            'services.masterbase.timeout' => 10,
        ]);

        return $endpoint;
    }

    private function differentCode(string $code): string
    {
        return str_pad((string) ((int) $code + 1) % 1_000_000, 6, '0', STR_PAD_LEFT);
    }
}
