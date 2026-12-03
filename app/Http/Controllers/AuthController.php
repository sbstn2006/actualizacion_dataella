<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\OtpChallengeStatus;
use App\Enums\RecordStatus;
use App\Exceptions\OtpAccountInactive;
use App\Exceptions\OtpChallengeLocked;
use App\Exceptions\OtpDeliveryException;
use App\Http\Requests\LoginRequest;
use App\Models\Company;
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
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    private static ?string $dummyPasswordHash = null;

    private const string OTP_USER_ID = 'auth.otp_user_id';

    private const string OTP_CHALLENGE_TOKEN = 'auth.otp_challenge_token';

    private const string OTP_CHANNEL = 'auth.otp_channel';

    private const string OTP_DIAGNOSTIC_ID = 'auth.otp_diagnostic_id';

    private const string OTP_REMEMBER = 'auth.otp_remember';

    private const string OTP_LOGIN_TYPE = 'auth.otp_login_type';

    private const string OTP_COMPANY_ID = 'auth.otp_company_id';

    private const string OTP_SMS_CHALLENGE_TOKEN = 'auth.sms_challenge_token';

    private const string OTP_MASKED_PHONE = 'auth.masked_phone';

    private const string AUTH_COMPANY_ID = 'auth.company_id';

    public function __construct(
        private readonly OtpChallengeService $otpChallenges,
        private readonly OtpEmailSender $otpEmailSender,
        private readonly AtomicRateLimiter $atomicRateLimiter,
        private readonly LoginSmsChallengeService $loginSmsChallenges,
    ) {}

    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        return Inertia::render('Auth/Login', [
            'errors' => session()->get('errors')?->getBag('default')?->toArray() ?? [],
        ]);
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $startedAt = hrtime(true);
        $diagnosticId = (string) Str::uuid();

        return Context::scope(function () use ($request, $startedAt): RedirectResponse {
            try {
                return $this->processLogin($request);
            } finally {
                Log::info('auth.login.completed', [
                    'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
                ]);
            }
        }, data: ['otp_diagnostic_id' => $diagnosticId]);
    }

    private function processLogin(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();
        $loginType = $credentials['login_type'];
        $email = Str::lower(trim($credentials['email']));
        $company = null;

        if ($loginType === 'company') {
            $company = Company::query()
                ->where('nit', $credentials['nit'])
                ->where('status', RecordStatus::Active->value)
                ->first();
        }

        $rateLimitKey = $this->loginRateLimitKey($request, $email);
        $this->atomicRateLimiter->consume([
            [
                'key' => $rateLimitKey,
                'max_attempts' => max(1, (int) config('auth.login_throttle.max_attempts')),
                'decay_seconds' => max(1, (int) config('auth.login_throttle.decay_seconds')),
            ],
        ], 'Has realizado demasiados intentos. Espera antes de volver a intentarlo.');

        $userQuery = User::query()
            ->where('email_scope', $loginType === 'company' ? ($company?->getKey() ?? 0) : 0)
            ->where('email_normalized', $email);

        if ($loginType === 'company') {
            $userQuery
                ->where('company_id', $company?->getKey() ?? 0)
                ->where('identity_type', IdentityType::CompanyEmployee->value);
        } else {
            $userQuery
                ->whereNull('company_id')
                ->where('identity_type', IdentityType::DataellaEmployee->value);
        }

        $user = $userQuery->first();
        $passwordMatches = Hash::check(
            $credentials['password'],
            $user?->password ?? $this->dummyPasswordHash(),
        );

        if (! $user || ! $passwordMatches || ! $user->isActive()) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email', 'nit', 'dv', 'login_type');
        }

        if ($this->availableOtpChannels($user) === []) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email', 'nit', 'dv', 'login_type');
        }

        $this->atomicRateLimiter->clear(
            $rateLimitKey,
            'Has realizado demasiados intentos. Espera antes de volver a intentarlo.',
        );

        if ($company !== null && (int) $user->company_id !== (int) $company->getKey()) {
            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->onlyInput('email', 'nit', 'dv', 'login_type');
        }

        $request->session()->regenerate();
        $request->session()->forget(self::AUTH_COMPANY_ID);
        $this->forgetOtpSession($request);
        $request->session()->put([
            self::OTP_USER_ID => $user->getKey(),
            self::OTP_REMEMBER => (bool) ($credentials['remember'] ?? false),
            self::OTP_LOGIN_TYPE => $loginType,
            self::OTP_COMPANY_ID => $company?->getKey(),
            self::OTP_DIAGNOSTIC_ID => Context::get('otp_diagnostic_id'),
        ]);

        return redirect()->route('otp.channels');
    }

    public function showOtpChannels(Request $request): Response|RedirectResponse
    {
        $pending = $this->pendingLoginContext($request);

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $channels = $this->availableOtpChannels($pending['user']);

        if ($channels === []) {
            return $this->redirectToLogin($request);
        }

        return Inertia::render('Auth/ChooseOtpChannel', ['channels' => $channels]);
    }

    public function chooseOtpChannel(Request $request): RedirectResponse
    {
        $pending = $this->pendingLoginContext($request);

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $data = $request->validate([
            'channel' => ['required', 'string', 'in:email,sms'],
        ]);
        $channels = $this->availableOtpChannels($pending['user']);

        if (! array_key_exists($data['channel'], $channels)) {
            return back()->withErrors([
                'channel' => 'El canal seleccionado no está disponible para esta cuenta.',
            ]);
        }

        $this->enforceOtpIssueRateLimit($request, (int) $pending['user']->getKey());

        $diagnosticId = $request->session()->get(self::OTP_DIAGNOSTIC_ID);

        return Context::scope(
            fn (): RedirectResponse => $this->issueOtpForChannel($request, $data['channel']),
            data: ['otp_diagnostic_id' => is_string($diagnosticId) ? $diagnosticId : (string) Str::uuid()],
        );
    }

    public function showVerifyCode(Request $request): Response|RedirectResponse
    {
        $pending = $this->pendingChallenge($request, 'email');

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $status = $this->otpChallenges->status($pending['user_id'], $pending['token']);

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            return $this->redirectToLogin($request);
        }

        return Inertia::render('Auth/VerifyOtp', [
            'status' => $status->value,
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingChallenge($request, 'email');

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);
        $status = $this->otpChallenges->verify(
            $pending['user_id'],
            $pending['token'],
            (string) $data['code'],
        );

        if ($status === OtpChallengeStatus::Verified) {
            return $this->completeLogin($request, $pending['context']);
        }

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            return $this->redirectToLogin($request);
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
        $pending = $this->pendingChallenge($request, 'sms');

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $status = $this->loginSmsChallenges->status($pending['user_id'], $pending['token']);

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            return $this->redirectToLogin($request);
        }

        return Inertia::render('Auth/VerifySmsOtp', [
            'status' => $status->value,
            'maskedPhone' => (string) $request->session()->get(self::OTP_MASKED_PHONE, ''),
        ]);
    }

    public function verifySmsCode(Request $request): RedirectResponse
    {
        $pending = $this->pendingChallenge($request, 'sms');

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);
        $status = $this->loginSmsChallenges->verify(
            $pending['user_id'],
            $pending['token'],
            (string) $data['code'],
        );

        if ($status === OtpChallengeStatus::Verified) {
            $contact = $this->verifiedPhoneContact($pending['context']['user']);

            if ($contact === null) {
                $this->forgetOtpSession($request);

                return redirect()->route('login')->withErrors([
                    'email' => 'La autorización del teléfono cambió durante el proceso. Inicia sesión nuevamente.',
                ]);
            }

            return $this->completeLogin($request, $pending['context']);
        }

        if ($status === OtpChallengeStatus::Inactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($status === OtpChallengeStatus::Unavailable) {
            return $this->redirectToLogin($request);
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
        $pending = $this->pendingChallenge($request, 'sms');

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        $user = $pending['context']['user'];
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

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function issueOtpForChannel(Request $request, string $channel): RedirectResponse
    {
        $pending = $this->pendingLoginContext($request);

        if ($pending === null) {
            return $this->redirectToLogin($request);
        }

        try {
            if ($channel === 'email') {
                $challenge = $this->otpChallenges->issue($pending['user']);
                $request->session()->forget([
                    self::OTP_SMS_CHALLENGE_TOKEN,
                    self::OTP_MASKED_PHONE,
                ]);
                $request->session()->put([
                    self::OTP_CHANNEL => 'email',
                    self::OTP_CHALLENGE_TOKEN => $challenge->token,
                ]);

                try {
                    $this->otpEmailSender->send($pending['user'], $challenge->code);
                } catch (OtpDeliveryException) {
                    $this->otpChallenges->invalidate((int) $pending['user']->getKey(), $challenge->token);
                    $this->forgetOtpSession($request);

                    return redirect()->route('login')->withErrors([
                        'email' => 'No fue posible enviar el código. Intenta iniciar sesión nuevamente.',
                    ]);
                }

                if (! $this->otpChallenges->markAccepted($pending['user'], $challenge->token)) {
                    $this->forgetOtpSession($request);

                    return redirect()->route('login')->withErrors([
                        'email' => 'No fue posible iniciar la verificación. Intenta iniciar sesión nuevamente.',
                    ]);
                }

                return redirect()->route('otp.verify');
            }

            $contact = $this->verifiedPhoneContact($pending['user']);

            if ($contact === null) {
                return back()->withErrors([
                    'channel' => 'No hay un teléfono verificado disponible para esta cuenta.',
                ]);
            }

            $challenge = $this->loginSmsChallenges->issue($pending['user'], $contact);
            $request->session()->forget(self::OTP_CHALLENGE_TOKEN);
            $request->session()->put([
                self::OTP_CHANNEL => 'sms',
                self::OTP_SMS_CHALLENGE_TOKEN => $challenge->token,
                self::OTP_MASKED_PHONE => $contact->maskedNumber(),
            ]);

            return redirect()->route('otp.sms.verify');
        } catch (OtpAccountInactive) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        } catch (OtpChallengeLocked) {
            $this->forgetOtpSession($request);

            return redirect()->route('login')->withErrors([
                'email' => 'El acceso está bloqueado temporalmente. Intenta nuevamente más tarde.',
            ]);
        }
    }

    /**
     * @return array{user_id: int, token: string, context: array{user: User, company_id: ?int, login_type: string, remember: bool}}|null
     */
    private function pendingChallenge(Request $request, string $channel): ?array
    {
        $context = $this->pendingLoginContext($request);
        $userId = $request->session()->get(self::OTP_USER_ID);
        $storedChannel = $request->session()->get(self::OTP_CHANNEL);
        $token = $channel === 'email'
            ? $request->session()->get(self::OTP_CHALLENGE_TOKEN)
            : $request->session()->get(self::OTP_SMS_CHALLENGE_TOKEN);

        if ($context === null || ! is_numeric($userId)
            || (int) $userId !== (int) $context['user']->getKey()
            || $storedChannel !== $channel
            || ! is_string($token)) {
            return null;
        }

        return [
            'user_id' => (int) $userId,
            'token' => $token,
            'context' => $context,
        ];
    }

    /**
     * @return array{user: User, company_id: ?int, login_type: string, remember: bool}|null
     */
    private function pendingLoginContext(Request $request): ?array
    {
        $userId = $request->session()->get(self::OTP_USER_ID);
        $loginType = $request->session()->get(self::OTP_LOGIN_TYPE);
        $companyId = $request->session()->get(self::OTP_COMPANY_ID);

        if (! is_numeric($userId) || ! in_array($loginType, ['company', 'internal'], true)) {
            return null;
        }

        $user = User::query()->find((int) $userId);

        if ($user === null) {
            return null;
        }

        if ($loginType === 'company') {
            if (! is_numeric($companyId)
                || (int) $user->company_id !== (int) $companyId
                || $user->identity_type !== IdentityType::CompanyEmployee) {
                return null;
            }

            $company = Company::query()
                ->whereKey((int) $companyId)
                ->where('status', RecordStatus::Active->value)
                ->first();

            if ($company === null) {
                return null;
            }
        } elseif ($companyId !== null
            || $user->company_id !== null
            || $user->identity_type !== IdentityType::DataellaEmployee) {
            return null;
        }

        return [
            'user' => $user,
            'company_id' => $loginType === 'company' ? (int) $companyId : null,
            'login_type' => $loginType,
            'remember' => (bool) $request->session()->get(self::OTP_REMEMBER),
        ];
    }

    /**
     * @return array{email: string, sms?: string}
     */
    private function availableOtpChannels(User $user): array
    {
        $channels = [
            'email' => $this->maskedEmail($user->email),
        ];

        $contact = $this->verifiedPhoneContact($user);

        if ($contact !== null) {
            $channels['sms'] = $contact->maskedNumber();
        }

        return $channels;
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

    private function maskedEmail(string $email): string
    {
        [$localPart, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visibleCharacters = mb_substr($localPart, 0, 1);
        $hiddenCharacters = str_repeat('*', max(1, mb_strlen($localPart) - 1));

        return $visibleCharacters.$hiddenCharacters.'@'.$domain;
    }

    /**
     * @param  array{user: User, company_id: ?int, login_type: string, remember: bool}  $context
     */
    private function completeLogin(Request $request, array $context): RedirectResponse
    {
        Auth::login($context['user'], $context['remember']);
        $request->session()->put(self::AUTH_COMPANY_ID, $context['company_id']);
        $this->forgetOtpSession($request);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    private function redirectToLogin(Request $request): RedirectResponse
    {
        $this->forgetOtpSession($request);

        return redirect()->route('login')->withErrors([
            'email' => 'Inicia sesión nuevamente para solicitar un código.',
        ]);
    }

    private function loginRateLimitKey(Request $request, string $normalizedEmail): string
    {
        return 'auth:login:'.hash('sha256', $request->ip().'|'.$normalizedEmail);
    }

    private function enforceOtpIssueRateLimit(Request $request, int $userId): void
    {
        $userSignature = hash('sha256', (string) $userId);
        $ipSignature = hash('sha256', $request->ip());
        $decaySeconds = max(1, (int) config('auth.otp_issue_throttle.decay_seconds'));
        $this->atomicRateLimiter->consume([
            [
                'key' => 'auth:otp-issue:cooldown:user:'.$userSignature,
                'max_attempts' => 1,
                'decay_seconds' => max(1, (int) config('auth.otp_issue_throttle.cooldown_seconds')),
            ],
            [
                'key' => 'auth:otp-issue:window:user:'.$userSignature,
                'max_attempts' => max(1, (int) config('auth.otp_issue_throttle.max_attempts')),
                'decay_seconds' => $decaySeconds,
            ],
            [
                'key' => 'auth:otp-issue:window:ip:'.$ipSignature,
                'max_attempts' => max(1, (int) config('auth.otp_issue_throttle.ip_max_attempts')),
                'decay_seconds' => $decaySeconds,
            ],
        ], 'Por seguridad, espera antes de solicitar otro código.');
    }

    private function forgetOtpSession(Request $request): void
    {
        $request->session()->forget([
            self::OTP_USER_ID,
            self::OTP_CHALLENGE_TOKEN,
            self::OTP_CHANNEL,
            self::OTP_REMEMBER,
            self::OTP_LOGIN_TYPE,
            self::OTP_COMPANY_ID,
            self::OTP_DIAGNOSTIC_ID,
            self::OTP_SMS_CHALLENGE_TOKEN,
            self::OTP_MASKED_PHONE,
        ]);
    }

    private function dummyPasswordHash(): string
    {
        return self::$dummyPasswordHash ??= Hash::make(bin2hex(random_bytes(32)));
    }
}
