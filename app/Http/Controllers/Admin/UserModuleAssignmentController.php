<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IdentityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssociateCompanyUserRequest;
use App\Http\Requests\UserAccessReasonRequest;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserModuleAssignmentController extends Controller
{
    public function index(
        Request $request,
        int $companyId,
        UserAccessAssignmentService $service,
    ): Response {
        $actor = $this->authenticatedUser($request);
        $data = $service->companyAccess($actor, $companyId);

        return Inertia::render('Admin/Companies/UserAccess', [
            'company' => [
                'id' => (int) $data['company']->getKey(),
                'name' => $data['company']->name,
            ],
            'backUrl' => $actor->identity_type === IdentityType::CompanyEmployee
                ? route('home')
                : route('admin.companies.show', $companyId),
            'users' => $data['users'],
            'eligibleUsers' => $data['eligible_users']
                ->map(fn (User $user): array => [
                    'id' => (int) $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                ])
                ->all(),
            'coverage' => $data['coverage'],
            'canManage' => $data['canManage'],
            'history' => $data['history']
                ->map(fn ($event): array => [
                    'id' => (int) $event->getKey(),
                    'action' => $event->action->value,
                    'result' => $event->result,
                    'occurredAt' => $event->occurred_at->toIso8601String(),
                    'reason' => $event->reason,
                    'actor' => $event->actor?->name,
                    'target' => $event->targetUser?->name,
                    'module' => $event->module?->name,
                    'moduleAction' => $event->moduleAction?->name,
                ])
                ->all(),
        ]);
    }

    public function associate(
        AssociateCompanyUserRequest $request,
        int $companyId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $service->associateCompanyUser(
            $this->authenticatedUser($request),
            $companyId,
            $data['user_id'],
            $data['reason'],
        );

        return back()->with('success', 'La identidad fue asociada a la empresa y quedó auditada.');
    }

    public function assignModule(
        UserAccessReasonRequest $request,
        int $companyId,
        int $userId,
        int $moduleId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $service->assignModule(
            $this->authenticatedUser($request),
            $companyId,
            $userId,
            $moduleId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La asignación del módulo fue registrada o confirmada.');
    }

    public function revokeModule(
        UserAccessReasonRequest $request,
        int $companyId,
        int $userId,
        int $moduleId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $service->revokeModule(
            $this->authenticatedUser($request),
            $companyId,
            $userId,
            $moduleId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La asignación del módulo fue revocada y conservada en el historial.');
    }

    public function assignAction(
        UserAccessReasonRequest $request,
        int $companyId,
        int $userId,
        int $moduleId,
        int $actionId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $service->assignAction(
            $this->authenticatedUser($request),
            $companyId,
            $userId,
            $moduleId,
            $actionId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La asignación de la acción fue registrada o confirmada.');
    }

    public function revokeAction(
        UserAccessReasonRequest $request,
        int $companyId,
        int $userId,
        int $moduleId,
        int $actionId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $service->revokeAction(
            $this->authenticatedUser($request),
            $companyId,
            $userId,
            $moduleId,
            $actionId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La asignación de la acción fue revocada y conservada en el historial.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
