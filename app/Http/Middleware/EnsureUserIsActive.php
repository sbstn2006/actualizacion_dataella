<?php

namespace App\Http\Middleware;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Esta cuenta está inactiva. Contacta al administrador.',
            ]);
        }

        if ($user && ($user->company_id !== null || $request->session()->exists('auth.company_id'))) {
            $hasCompanyContext = $request->session()->exists('auth.company_id');
            $sessionCompanyId = $request->session()->get('auth.company_id');
            $userCompanyId = $user->company_id;
            $companyContextMatches = $userCompanyId === null
                ? $hasCompanyContext
                    && $sessionCompanyId === null
                    && $user->identity_type === IdentityType::DataellaEmployee
                : $hasCompanyContext
                    && is_numeric($sessionCompanyId)
                    && (int) $sessionCompanyId === (int) $userCompanyId
                    && $user->identity_type === IdentityType::CompanyEmployee;
            $companyIsActive = $userCompanyId === null
                || Company::query()
                    ->whereKey($userCompanyId)
                    ->where('status', RecordStatus::Active->value)
                    ->exists();

            if (! $companyContextMatches || ! $companyIsActive) {
                Auth::logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => 'El contexto de empresa cambió. Inicia sesión nuevamente.',
                ]);
            }
        }

        return $next($request);
    }
}
