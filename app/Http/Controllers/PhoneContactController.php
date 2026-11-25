<?php

namespace App\Http\Controllers;

use App\Enums\PhoneVerificationOutcome;
use App\Exceptions\PhoneVerificationDeliveryException;
use App\Http\Requests\StorePhoneContactRequest;
use App\Http\Requests\UpdatePhoneConsentRequest;
use App\Http\Requests\VerifyPhoneContactRequest;
use App\Models\User;
use App\Services\PhoneVerification\PhoneVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PhoneContactController extends Controller
{
    public function show(Request $request, PhoneVerificationService $service): Response
    {
        $user = $this->authenticatedUser($request);

        return Inertia::render('Profile/Phone', [
            ...$service->overview($user),
            'simulatedCode' => app()->environment('local')
                ? $request->session()->get('phone_verification_simulated_code')
                : null,
        ]);
    }

    public function store(
        StorePhoneContactRequest $request,
        PhoneVerificationService $service,
    ): RedirectResponse {
        try {
            $issue = $service->start(
                $this->authenticatedUser($request),
                $request->phone(),
                $request->ip() ?? 'unknown',
                $request->replaceContactId(),
            );
        } catch (PhoneVerificationDeliveryException) {
            return redirect()->route('profile.phone')
                ->with('error', 'No fue posible enviar el código. Inténtalo más tarde.');
        }

        if ($issue->simulatedCode !== null) {
            $request->session()->flash('phone_verification_simulated_code', $issue->simulatedCode);
        } else {
            $request->session()->forget('phone_verification_simulated_code');
        }

        return redirect()->route('profile.phone')->with('success', $issue->alreadyVerified
            ? 'Este número ya está verificado y autorizado.'
            : 'Se solicitó el envío del código. El número anterior continúa activo hasta completar la verificación.');
    }

    public function verify(
        VerifyPhoneContactRequest $request,
        PhoneVerificationService $service,
    ): RedirectResponse {
        $outcome = $service->verify(
            $this->authenticatedUser($request),
            $request->contactId(),
            $request->code(),
            $request->ip() ?? 'unknown',
        );

        return match ($outcome) {
            PhoneVerificationOutcome::Verified => redirect()->route('profile.phone')->with('success', 'El número fue verificado y quedó autorizado para autenticación SMS.'),
            PhoneVerificationOutcome::IncorrectCode => redirect()->route('profile.phone')->withErrors(['code' => 'El código no es válido.']),
            PhoneVerificationOutcome::Expired => redirect()->route('profile.phone')->withErrors(['code' => 'El código venció. Solicita uno nuevo.']),
            PhoneVerificationOutcome::AttemptsExceeded => redirect()->route('profile.phone')->withErrors(['code' => 'Se alcanzó el límite de intentos. Solicita un nuevo código más tarde.']),
            PhoneVerificationOutcome::Unavailable => redirect()->route('profile.phone')->withErrors(['code' => 'No hay un desafío pendiente para verificar.']),
        };
    }

    public function resend(Request $request, PhoneVerificationService $service): RedirectResponse
    {
        $user = $this->authenticatedUser($request);

        try {
            $issue = $service->resend(
                $user,
                $this->validatedContactId($request, $user),
                $request->ip() ?? 'unknown',
            );
        } catch (PhoneVerificationDeliveryException) {
            return redirect()->route('profile.phone')
                ->with('error', 'No fue posible enviar el código. Inténtalo más tarde.');
        }

        if ($issue->simulatedCode !== null) {
            $request->session()->flash('phone_verification_simulated_code', $issue->simulatedCode);
        } else {
            $request->session()->forget('phone_verification_simulated_code');
        }

        return redirect()->route('profile.phone')->with('success', 'Se solicitó un nuevo código para el número pendiente.');
    }

    public function updateConsent(
        UpdatePhoneConsentRequest $request,
        PhoneVerificationService $service,
    ): RedirectResponse {
        $service->setConsent(
            $this->authenticatedUser($request),
            $request->contactId(),
            $request->boolean('sms_auth_consent'),
        );

        return redirect()->route('profile.phone')->with(
            'success',
            $request->boolean('sms_auth_consent')
                ? 'La autorización para SMS de autenticación quedó activa.'
                : 'La autorización para SMS de autenticación fue revocada.',
        );
    }

    public function deactivate(Request $request, PhoneVerificationService $service): RedirectResponse
    {
        $user = $this->authenticatedUser($request);
        $service->deactivatePhone($user, $this->validatedContactId($request, $user));

        return redirect()->route('profile.phone')->with(
            'success',
            'El teléfono fue desactivado y ya no se utilizará para autenticación SMS.',
        );
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function validatedContactId(Request $request, User $user): int
    {
        $validated = $request->validate([
            'contact_id' => [
                'required',
                'integer',
                Rule::exists('user_phone_contacts', 'id')
                    ->where('user_id', $user->getKey()),
            ],
        ]);

        return (int) $validated['contact_id'];
    }
}
