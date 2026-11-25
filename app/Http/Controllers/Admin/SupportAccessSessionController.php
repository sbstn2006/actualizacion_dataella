<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportAccessSessionRequest;
use App\Http\Requests\SupportSessionReasonRequest;
use App\Models\User;
use App\Services\Rbac\SupportAccessSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupportAccessSessionController extends Controller
{
    public function index(Request $request, int $companyId, SupportAccessSessionService $service): Response
    {
        return Inertia::render(
            'Admin/Companies/SupportSessions',
            $service->companyDashboard($this->authenticatedUser($request), $companyId),
        );
    }

    public function scope(
        Request $request,
        int $companyId,
        int $targetUserId,
        SupportAccessSessionService $service,
    ): JsonResponse {
        return response()->json([
            'modules' => $service->availableScopeForTarget(
                $this->authenticatedUser($request),
                $companyId,
                $targetUserId,
            ),
        ]);
    }

    public function store(
        StoreSupportAccessSessionRequest $request,
        int $companyId,
        SupportAccessSessionService $service,
    ): RedirectResponse {
        $service->createSession(
            $this->authenticatedUser($request),
            $companyId,
            $request->validated(),
        );

        return redirect()->route('admin.companies.support-sessions.index', $companyId)
            ->with('success', 'El acceso temporal de soporte fue autorizado por una hora.');
    }

    public function revoke(
        SupportSessionReasonRequest $request,
        int $companyId,
        int $sessionId,
        SupportAccessSessionService $service,
    ): RedirectResponse {
        $service->revokeByAdministrator(
            $this->authenticatedUser($request),
            $companyId,
            $sessionId,
            $request->string('reason')->toString(),
        );

        return back()->with('success', 'El acceso temporal de soporte fue revocado.');
    }

    public function supportIndex(Request $request, SupportAccessSessionService $service): Response
    {
        return Inertia::render(
            'Support/Sessions/Index',
            $service->supportDashboard($this->authenticatedUser($request)),
        );
    }

    public function supportShow(
        Request $request,
        int $sessionId,
        SupportAccessSessionService $service,
    ): Response {
        return Inertia::render(
            'Support/Sessions/Show',
            ['session' => $service->supportSession($this->authenticatedUser($request), $sessionId)],
        );
    }

    public function module(
        Request $request,
        int $sessionId,
        int $moduleId,
        SupportAccessSessionService $service,
    ): Response {
        return Inertia::render(
            'Support/Sessions/Module',
            $service->accessModule($this->authenticatedUser($request), $sessionId, $moduleId),
        );
    }

    public function close(
        SupportSessionReasonRequest $request,
        int $sessionId,
        SupportAccessSessionService $service,
    ): RedirectResponse {
        $service->closeBySupport(
            $this->authenticatedUser($request),
            $sessionId,
            $request->string('reason')->toString(),
        );

        return redirect()->route('support.sessions.index')
            ->with('success', 'La sesión de soporte fue cerrada.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
