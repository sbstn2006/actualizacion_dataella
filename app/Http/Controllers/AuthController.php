<?php

namespace App\Http\Controllers;

use App\Enums\OtpChallengeStatus;
use App\Exceptions\OtpAccountInactive;
use App\Exceptions\OtpChallengeLocked;
use App\Exceptions\OtpDeliveryException;
use App\Models\User;
use App\Models\UserPhoneContact;
use App\Services\Auth\AtomicRateLimiter;
use App\Services\Otp\LoginSmsChallengeService;
use App\Services\Otp\OtpChallengeService;
use App\Services\Otp\OtpEmailSender;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    private static ?string $dummyPasswordHash = null;

    private const string OTP_USER_ID = 'auth.otp_user_id';

    private const string OTP_CHALLENGE_TOKEN = 'auth.otp_challenge_token';

    private const string OTP_REMEMBER = 'auth.otp_remember';

    private const string OTP_EMAIL_PASSED = 'auth.email_factor_passed';

    private const string OTP_SMS_CHALLENGE_TOKEN = 'auth.sms_challenge_token';

    private const string OTP_MASKED_PHONE = 'auth.masked_phone';

    public function __construct(
        private readonly OtpChallengeService $otpChallenges,
        private readonly OtpEmailSender $otpEmailSender,
        private readonly AtomicRateLimiter $atomicRateLimiter,
        private readonly LoginSmsChallengeService $loginSmsChallenges,
    ) {}

    /**
     * Muestra la pantalla de inicio de sesión.
     * Si el usuario ya está autenticado, lo redirige al portal.
     */
    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        return Inertia::render('Auth/Login', [
            'errors' => session()->get('errors')?->getBag('default')?->toArray() ?? [],
        ]);
    }

    /**
     * Procesa el intento de inicio de sesión.
     *
     * El desafío OTP pendiente permanece separado del guard de autenticación.
     */
    public function login(Request $request): RedirectResponse
    {
        $startedAt = hrtime(true);

        return Context::scope(function () use ($request, $startedAt): RedirectResponse {
            try {
                return $this->processLogin($request);
            } finally {
                Log::info('auth.login.completed', [
                    'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
                ]);
            }
        }, data: ['otp_diagnostic_id' => (string) Str::uuid()]);
    }

    private function processLogin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = Str::lower(trim($credentials['email']));

        $loginRateLimitKey = $this->loginRateLimitKey($request, $credentials['email']);
        $loginMaxAttempts = max(1, (int) config('auth.login_throttle.max_attempts'));
        $loginDecaySeconds = max(1, (int) config('auth.login_throttle.decay_seconds'));

        $loginThrottleMessage = 'Has realizado demasiados intentos. Espera antes de volver a intentarlo.';
        $this->atomicRateLimiter->consume([
            [
                'key' => $loginRateLimitKey,
                'max_attempts' => $loginMaxAttempts,
                'decay_seconds' => $loginDecaySeconds,
            ],
        ], $loginThrottleMessage);

        $dummyPasswordHash = $this->dummyPasswordHash();

        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        $passwordMatches = Hash::check(
            $credentials['password'],
            $user?->password ?? $dummyPasswordHash,
        );

        if (! $user || ! $passwordMatches) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email');
        }

        if (! $user->isActive()) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email');
        }

        $this->atomicRateLimiter->clear($loginRateLimitKey, $loginThrottleMessage);

        $this->enforceOtpIssueRateLimit($request, (int) $user->getKey());

        $request->session()->regenerate();
        $request->session()->forget([self::OTP_USER_ID, self::OTP_CHALLENGE_TOKEN, self::OTP_REMEMBER]);

        try {
            $challenge = $this->otpChallenges->issue($user);
        } catch (OtpAccountInactive) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email');
        } catch (OtpChallengeLocked) {
            return back()->withErrors([
                'email' => 'El acceso está bloqueado temporalmente. Intenta nuevamente más tarde.',
            ])->onlyInput('email');
        }

        $request->session()->put([
            self::OTP_USER_ID => $user->getKey(),
            self::OTP_CHALLENGE_TOKEN => $challenge->token,
            self::OTP_REMEMBER => $request->boolean('remember'),
        ]);

        try {
            $this->otpEmailSender->send($user, $challenge->code);
        } catch (OtpDeliveryException) {
            $this->otpChallenges->invalidate((int) $user->getKey(), $challenge->token);
            $this->forgetOtpSession($request);

            return back()->withErrors([
                'email' => 'No fue posible enviar el código. Intenta iniciar sesión nuevamente.',
            ])->onlyInput('email');
        }

        if (! $this->otpChallenges->markAccepted($user, $challenge->token)) {
            $this->forgetOtpSession($request);

            return back()->withErrors([
                'email' => 'No fue posible iniciar la verificación. Intenta iniciar sesión nuevamente.',
            ])->onlyInput('email');
        }

        return redirect()->route('otp.verify');
    }

    public function showVerifyCode(Request $request): Response|RedirectResponse
    {
        $pending = $this->pendingChallenge($request);

        if ($pending === null) {
            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para solicitar un código.',
            ]);
        }

        $status = $this->otpChallenges->status($pending['user_id'], $pending['token']);

        if ($status === OtpChallengeStatus::Inactive) {
            $this->otpChallenges->invalidate($pending['user_id'], $pending['token']);
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para solicitar un código.',
            ]);
        }

        return Inertia::render('Auth/VerifyOtp', [
            'status' => $status->value,
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingChallenge($request);

        if ($pending === null) {
            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para solicitar un código.',
            ]);
        }

        $validator = Validator::make($request->all(), [
            'code' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $status = $this->otpChallenges->verify(
            $pending['user_id'],
            $pending['token'],
            (string) $validator->validated()['code'],
        );

        if ($status === OtpChallengeStatus::Verified) {
            $user = User::query()->findOrFail($pending['user_id']);

            if (! $user->isActive()) {
                $this->forgetOtpSession($request);

                return redirect()->route('login')->withErrors([
                    'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
                ]);
            }

            $verifiedContact = $this->verifiedPhoneContact($user);

            if ($verifiedContact === null) {
                Auth::login($user, (bool) $request->session()->get(self::OTP_REMEMBER));
                $this->forgetOtpSession($request);
                $request->session()->regenerate();

                return redirect()->intended(route('home'));
            }

            $request->session()->put(self::OTP_EMAIL_PASSED, true);

            try {
                $smsChallenge = $this->loginSmsChallenges->issue($user, $verifiedContact);
            } catch (OtpChallengeLocked) {
                $this->forgetOtpSession($request);

                return redirect()->route('login')->withErrors([
                    'email' => 'El acceso por SMS está bloqueado temporalmente. Intenta más tarde.',
                ]);
            }

            $request->session()->put([
                self::OTP_SMS_CHALLENGE_TOKEN => $smsChallenge->token,
                self::OTP_MASKED_PHONE => $verifiedContact->maskedNumber(),
            ]);

            return redirect()->route('otp.sms.verify');
        }

        if ($status === OtpChallengeStatus::Inactive) {
            $this->otpChallenges->invalidate($pending['user_id'], $pending['token']);
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para solicitar un código.',
            ]);
        }

        $message = match ($status) {
            OtpChallengeStatus::Invalid => 'El código ingresado no es correcto.',
            OtpChallengeStatus::Expired => 'El código venció. Inicia sesión nuevamente para solicitar otro.',
            OtpChallengeStatus::Locked => 'Se alcanzó el límite de intentos. El acceso está bloqueado durante una hora.',
            default => 'No fue posible verificar el código. Intenta iniciar sesión nuevamente.',
        };

        return back()->withErrors(['code' => $message]);
    }

    public function showVerifySms(Request $request): Response|RedirectResponse
    {
        $pending = $this->pendingSmsChallenge($request);

        if ($pending === null) {
            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para continuar con la verificación.',
            ]);
        }

        $status = $this->loginSmsChallenges->status($pending['user_id'], $pending['token']);

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'La sesión de verificación SMS ya no es válida. Inicia sesión nuevamente.',
            ]);
        }

        return Inertia::render('Auth/VerifySmsOtp', [
            'status' => $status->value,
            'maskedPhone' => (string) $request->session()->get(self::OTP_MASKED_PHONE, ''),
        ]);
    }

    public function verifySmsCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingSmsChallenge($request);

        if ($pending === null) {
            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para continuar con la verificación.',
            ]);
        }

        $validator = Validator::make($request->all(), [
            'code' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $status = $this->loginSmsChallenges->verify(
            $pending['user_id'],
            $pending['token'],
            (string) $validator->validated()['code'],
        );

        if ($status === OtpChallengeStatus::Verified) {
            $user = User::query()->findOrFail($pending['user_id']);

            if (! $user->isActive()) {
                $this->forgetOtpSession($request);

                return redirect()->route('login')->withErrors([
                    'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
                ]);
            }

            $contact = $this->verifiedPhoneContact($user);

            if ($contact === null) {
                $this->forgetOtpSession($request);

                return redirect()->route('login')->withErrors([
                    'email' => 'La autorización del teléfono cambió durante el proceso. Inicia sesión nuevamente.',
                ]);
            }

            Auth::login($user, (bool) $request->session()->get(self::OTP_REMEMBER));
            $this->forgetOtpSession($request);
            $request->session()->regenerate();

            return redirect()->intended(route('home'));
        }

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'No fue posible verificar el código SMS. Inicia sesión nuevamente.',
            ]);
        }

        $message = match ($status) {
            OtpChallengeStatus::DeliveryPending => 'El SMS aún está pendiente de envío. Espera un momento y vuelve a intentarlo.',
            OtpChallengeStatus::DeliveryRejected => 'El proveedor rechazó el envío del SMS. Solicita un nuevo código.',
            OtpChallengeStatus::Invalid => 'El código SMS ingresado no es correcto.',
            OtpChallengeStatus::Expired => 'El código SMS venció. Solicita un reenvío o inicia sesión nuevamente.',
            OtpChallengeStatus::Locked => 'Se alcanzó el límite de intentos SMS. El acceso está bloqueado durante una hora.',
            default => 'No fue posible verificar el código SMS. Intenta nuevamente.',
        };

        return back()->withErrors(['code' => $message]);
    }

    public function resendSmsCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingSmsChallenge($request);

        if ($pending === null) {
            return redirect()->route('login')->withErrors([
                'email' => 'Inicia sesión nuevamente para continuar con la verificación.',
            ]);
        }

        $user = User::query()->findOrFail($pending['user_id']);
        $contact = $this->verifiedPhoneContact($user);

        if ($contact === null) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'El teléfono ya no está autorizado. Inicia sesión nuevamente.',
            ]);
        }

        try {
            $newChallenge = $this->loginSmsChallenges->resend(
                $user,
                $pending['token'],
                $request->ip() ?? 'unknown',
            );
        } catch (ThrottleRequestsException $exception) {
            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        $request->session()->put(self::OTP_SMS_CHALLENGE_TOKEN, $newChallenge->token);

        return back()->with('success', 'Se ha solicitado el envío de un nuevo código SMS.');
    }

    /**
     * Cierra la sesión del usuario de forma segura.
     *
     * Pasos:
     * 1. Auth::logout() invalida la sesión activa.
     * 2. session()->invalidate() destruye la sesión en almacenamiento.
     * 3. session()->regenerateToken() emite un nuevo token CSRF.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * @return array{user_id: int, token: string}|null
     */
    private function pendingChallenge(Request $request): ?array
    {
        $userId = $request->session()->get(self::OTP_USER_ID);
        $token = $request->session()->get(self::OTP_CHALLENGE_TOKEN);

        if (! is_numeric($userId) || ! is_string($token)) {
            return null;
        }

        return [
            'user_id' => (int) $userId,
            'token' => $token,
        ];
    }

    /**
     * @return array{user_id: int, token: string}|null
     */
    private function pendingSmsChallenge(Request $request): ?array
    {
        $userId = $request->session()->get(self::OTP_USER_ID);
        $emailPassed = $request->session()->get(self::OTP_EMAIL_PASSED);
        $token = $request->session()->get(self::OTP_SMS_CHALLENGE_TOKEN);

        if (! is_numeric($userId) || $emailPassed !== true || ! is_string($token)) {
            return null;
        }

        return [
            'user_id' => (int) $userId,
            'token' => $token,
        ];
    }

    private function verifiedPhoneContact(User $user): ?UserPhoneContact
    {
        return UserPhoneContact::query()
            ->where('user_id', $user->getKey())
            ->whereNotNull('verified_at')
            ->where('is_active', true)
            ->where('sms_auth_consent', true)
            ->whereNull('sms_auth_revoked_at')
            ->first();
    }

    private function loginRateLimitKey(Request $request, string $normalizedEmail): string
    {
        return 'auth:login:'.hash('sha256', $request->ip().'|'.$normalizedEmail);
    }

    private function enforceOtpIssueRateLimit(Request $request, int $userId): void
    {
        $userSignature = hash('sha256', (string) $userId);
        $ipSignature = hash('sha256', $request->ip());
        $cooldownSeconds = max(1, (int) config('auth.otp_issue_throttle.cooldown_seconds'));
        $maxAttempts = max(1, (int) config('auth.otp_issue_throttle.max_attempts'));
        $decaySeconds = max(1, (int) config('auth.otp_issue_throttle.decay_seconds'));
        $ipMaxAttempts = max(1, (int) config('auth.otp_issue_throttle.ip_max_attempts'));
        $limits = [
            [
                'key' => 'auth:otp-issue:cooldown:user:'.$userSignature,
                'max_attempts' => 1,
                'decay_seconds' => $cooldownSeconds,
            ],
            [
                'key' => 'auth:otp-issue:window:user:'.$userSignature,
                'max_attempts' => $maxAttempts,
                'decay_seconds' => $decaySeconds,
            ],
            [
                'key' => 'auth:otp-issue:window:ip:'.$ipSignature,
                'max_attempts' => $ipMaxAttempts,
                'decay_seconds' => $decaySeconds,
            ],
        ];

        $this->atomicRateLimiter->consume(
            $limits,
            'Por seguridad, espera antes de solicitar otro código.',
        );
    }

    private function forgetOtpSession(Request $request): void
    {
        $request->session()->forget([
            self::OTP_USER_ID,
            self::OTP_CHALLENGE_TOKEN,
            self::OTP_REMEMBER,
            self::OTP_EMAIL_PASSED,
            self::OTP_SMS_CHALLENGE_TOKEN,
            self::OTP_MASKED_PHONE,
        ]);
    }

    private function dummyPasswordHash(): string
    {
        return self::$dummyPasswordHash ??= Hash::make(bin2hex(random_bytes(32)));
    }
}
