<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\ProjectActionCode;
use App\Enums\ProjectPriority;
use App\Enums\ProjectRequirementStatus;
use App\Enums\ProjectStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Http\Requests\StoreProjectCommentRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\StoreProjectRequirementRequest;
use App\Http\Requests\UpdateProjectStatusRequest;
use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\Project;
use App\Models\ProjectConfiguration;
use App\Models\ProjectRequirement;
use App\Models\User;
use App\Services\Projects\ProjectAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectAccessService $projectAccess,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
        ]);
        $companyIds = $this->projectAccess->companyIdsForProjectAccess($actor);
        $companyId = isset($filters['company_id']) ? (int) $filters['company_id'] : null;
        abort_if($companyId !== null && ! in_array($companyId, $companyIds, true), 403);

        $query = $this->projectAccess->projectsFor($actor)
            ->with(['company:id,name', 'manager:id,name'])
            ->withCount('requirements')
            ->orderBy('sort_order')
            ->orderByDesc('updated_at');

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $projects = $query->paginate(100)->withQueryString()->through(
            static fn (Project $project): array => [
                'id' => (int) $project->getKey(),
                'companyId' => (int) $project->company_id,
                'companyName' => $project->company->name,
                'name' => $project->name,
                'description' => $project->description,
                'status' => $project->status->value,
                'priority' => $project->priority->value,
                'startsAt' => $project->starts_at?->toDateString(),
                'dueAt' => $project->due_at?->toDateString(),
                'managerName' => $project->manager?->name,
                'requirementsCount' => $project->requirements_count,
            ],
        );

        $canManage = $this->projectAccess->canManageProjects($actor);
        $companies = $canManage
            ? $this->projectAccess->companiesForProjectManagement($actor)
            : Company::query()->whereIn('id', $companyIds)->orderBy('name')->get(['id', 'name', 'nit']);
        $enabledCompanyIds = ProjectConfiguration::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', 'active')
            ->pluck('company_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $legacyBudgetsAvailable = Schema::hasTable('presupuestos')
            && Schema::hasColumn('presupuestos', 'idEmpresa')
            && Schema::hasColumn('presupuestos', 'nombre');
        $legacyBudgets = $legacyBudgetsAvailable
            ? DB::table('presupuestos')
                ->whereIn('idEmpresa', $companyIds)
                ->orderByDesc('id')
                ->get(['id', 'idEmpresa', 'nombre'])
                ->map(static fn (object $budget): array => [
                    'id' => (int) $budget->id,
                    'companyId' => (int) $budget->idEmpresa,
                    'name' => (string) $budget->nombre,
                ])
                ->all()
            : [];
        $managerOptions = User::query()
            ->where('idEstado', User::ACTIVE_STATE_ID)
            ->where(function ($query) use ($companyIds): void {
                $query->where(function ($employeeQuery): void {
                    $employeeQuery->where('identity_type', IdentityType::DataellaEmployee->value)
                        ->whereHas('role', function ($roleQuery): void {
                            $roleQuery->where('status', 'active')
                                ->whereIn('code', [
                                    RoleCode::Root->value,
                                    RoleCode::DataellaAdministrator->value,
                                    RoleCode::DataellaCommercial->value,
                                ]);
                        });
                })->orWhere(function ($companyUserQuery) use ($companyIds): void {
                    $companyUserQuery->where('identity_type', IdentityType::CompanyEmployee->value)
                        ->whereIn('company_id', $companyIds)
                        ->whereHas('role', fn ($roleQuery) => $roleQuery->where('status', 'active'));
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'identity_type', 'company_id'])
            ->map(static fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'companyId' => $user->company_id === null ? null : (int) $user->company_id,
                'identityType' => $user->identity_type->value,
            ])
            ->values()
            ->all();

        $companyProducts = CompanyProduct::query()
            ->whereIn('company_id', $companyIds)
            ->where('status', 'active')
            ->with('product:id,name,code')
            ->orderBy('custom_name')
            ->get(['id', 'company_id', 'product_id', 'custom_name'])
            ->map(static fn (CompanyProduct $companyProduct): array => [
                'id' => (int) $companyProduct->getKey(),
                'companyId' => (int) $companyProduct->company_id,
                'name' => $companyProduct->custom_name ?: $companyProduct->product?->name,
                'code' => $companyProduct->product?->code,
            ])
            ->values()
            ->all();

        return Inertia::render('Projects/Index', [
            'projects' => $projects,
            'companies' => $companies->map(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'nit' => $company->nit,
                'projectsEnabled' => in_array((int) $company->getKey(), $enabledCompanyIds, true),
            ])->values()->all(),
            'companyProducts' => $companyProducts,
            'legacyBudgets' => $legacyBudgets,
            'legacyBudgetsAvailable' => $legacyBudgetsAvailable,
            'managerOptions' => $managerOptions,
            'canManage' => $canManage,
            'filters' => [
                'companyId' => $companyId,
                'status' => $filters['status'] ?? null,
            ],
            'statusOptions' => $this->projectStatusOptions(),
            'priorityOptions' => $this->projectPriorityOptions(),
        ]);
    }

    public function show(Request $request, int $projectId): Response
    {
        $actor = $this->actor($request);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $project->load([
            'company:id,name,nit',
            'manager:id,name',
            'companyProducts.product:id,name,code',
            'requirements.requestedBy:id,name',
            'requirements.assignedTo:id,name',
            'comments.user:id,name',
            'attachments.uploadedBy:id,name',
        ]);

        return Inertia::render('Projects/Show', [
            'project' => [
                'id' => (int) $project->getKey(),
                'companyId' => (int) $project->company_id,
                'companyName' => $project->company->name,
                'name' => $project->name,
                'description' => $project->description,
                'status' => $project->status->value,
                'priority' => $project->priority->value,
                'startsAt' => $project->starts_at?->toDateString(),
                'dueAt' => $project->due_at?->toDateString(),
                'managerName' => $project->manager?->name,
                'products' => $project->companyProducts->map(static fn (CompanyProduct $companyProduct): array => [
                    'id' => (int) $companyProduct->getKey(),
                    'name' => $companyProduct->custom_name ?: $companyProduct->product?->name,
                ])->values()->all(),
                'requirements' => $project->requirements->map(static fn (ProjectRequirement $requirement): array => [
                    'id' => (int) $requirement->getKey(),
                    'title' => $requirement->title,
                    'description' => $requirement->description,
                    'status' => $requirement->status->value,
                    'priority' => $requirement->priority->value,
                    'dueAt' => $requirement->due_at?->toDateString(),
                    'requestedBy' => $requirement->requestedBy?->name,
                    'assignedTo' => $requirement->assignedTo?->name,
                ])->values()->all(),
                'comments' => $project->comments
                    ->sortBy('created_at')
                    ->map(static fn ($comment): array => [
                        'id' => (int) $comment->getKey(),
                        'body' => $comment->body,
                        'author' => $comment->user?->name ?? 'Usuario eliminado',
                        'createdAt' => $comment->created_at?->toIso8601String(),
                    ])->values()->all(),
                'attachments' => $project->attachments
                    ->map(static fn ($attachment): array => [
                        'id' => (int) $attachment->getKey(),
                        'fileKind' => $attachment->file_kind,
                        'originalName' => $attachment->original_name,
                        'sizeBytes' => (int) $attachment->size_bytes,
                        'uploadedBy' => $attachment->uploadedBy?->name,
                        'downloadUrl' => route('projects.attachments.download', [
                            'projectId' => $project->getKey(),
                            'attachmentId' => $attachment->getKey(),
                        ]),
                    ])->values()->all(),
            ],
            'canManage' => $this->projectAccess->canManageProjects($actor),
            'canCreateRequirement' => $this->projectAccess->canUseProjectAction(
                $actor,
                ProjectActionCode::RequirementsCreate,
            ),
            'canCreateComment' => $this->projectAccess->canUseProjectAction(
                $actor,
                ProjectActionCode::CommentsCreate,
            ),
            'canUploadAttachment' => $this->projectAccess->canUseProjectAction(
                $actor,
                ProjectActionCode::AttachmentsUpload,
            ),
            'statusOptions' => $this->projectStatusOptions(),
            'requirementStatusOptions' => $this->requirementStatusOptions(),
            'priorityOptions' => $this->projectPriorityOptions(),
        ]);
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->projectAccess->authorizeProjectManagement($actor);
        $validated = $request->validated();
        $companyId = (int) $validated['company_id'];
        abort_unless(
            in_array($companyId, $this->projectAccess->companyIdsForProjectAccess($actor), true),
            403,
        );

        $configuration = ProjectConfiguration::query()
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->first();

        if ($configuration === null) {
            throw ValidationException::withMessages([
                'company_id' => 'Activa la configuración de proyectos para esta empresa antes de crear proyectos.',
            ]);
        }

        $this->validateManager($validated['manager_user_id'] ?? null, $companyId);

        $project = DB::transaction(function () use ($validated, $actor, $companyId, $configuration): Project {
            $project = Project::query()->create([
                'company_id' => $companyId,
                'project_configuration_id' => $configuration->getKey(),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'priority' => $validated['priority'],
                'starts_at' => $validated['starts_at'] ?? null,
                'due_at' => $validated['due_at'] ?? null,
                'legacy_budget_id' => $validated['legacy_budget_id'] ?? null,
                'created_by_user_id' => $actor->getKey(),
                'manager_user_id' => $validated['manager_user_id'] ?? null,
            ]);

            $project->companyProducts()->sync($validated['company_product_ids'] ?? []);

            return $project;
        });

        return redirect()
            ->route('projects.show', $project->getKey())
            ->with('success', 'Proyecto creado correctamente.');
    }

    public function updateStatus(
        UpdateProjectStatusRequest $request,
        int $projectId,
    ): RedirectResponse {
        $actor = $this->actor($request);
        $this->projectAccess->authorizeProjectManagement($actor);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $project->update(['status' => $request->validated('status')]);

        return back()->with('success', 'Estado del proyecto actualizado.');
    }

    public function storeRequirement(
        StoreProjectRequirementRequest $request,
        int $projectId,
    ): RedirectResponse {
        $actor = $this->actor($request);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $this->projectAccess->authorizeProjectAction($actor, ProjectActionCode::RequirementsCreate);
        $project->requirements()->create([
            ...$request->validated(),
            'requested_by_user_id' => $actor->getKey(),
        ]);

        return back()->with('success', 'Requerimiento agregado al proyecto.');
    }

    public function updateRequirementStatus(Request $request, int $projectId, int $requirementId): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->projectAccess->authorizeProjectManagement($actor);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $requirement = $project->requirements()->findOrFail($requirementId);
        $validated = $request->validate([
            'status' => ['required', Rule::enum(ProjectRequirementStatus::class)],
        ]);
        $requirement->update(['status' => $validated['status']]);

        return back()->with('success', 'Estado del requerimiento actualizado.');
    }

    public function storeComment(
        StoreProjectCommentRequest $request,
        int $projectId,
    ): RedirectResponse {
        $actor = $this->actor($request);
        $project = $this->projectAccess->projectFor($actor, $projectId);
        $this->projectAccess->authorizeProjectAction($actor, ProjectActionCode::CommentsCreate);
        $project->comments()->create([
            'user_id' => $actor->getKey(),
            'body' => $request->validated('body'),
        ]);

        return back()->with('success', 'Comentario agregado al proyecto.');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function validateManager(mixed $managerId, int $companyId): void
    {
        if ($managerId === null) {
            return;
        }

        $manager = User::query()->find((int) $managerId);
        $isEligible = $manager instanceof User
            && $manager->isActive()
            && (($manager->identity_type === IdentityType::DataellaEmployee
                    && $manager->can(SystemPermissionCode::ProjectsManage->value))
                || ($manager->identity_type === IdentityType::CompanyEmployee
                    && (int) $manager->company_id === $companyId
                    && $manager->role()->where('status', 'active')->exists()));

        if (! $isEligible) {
            throw ValidationException::withMessages([
                'manager_user_id' => 'El responsable debe ser un usuario activo de DATAella o de la empresa seleccionada.',
            ]);
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function projectStatusOptions(): array
    {
        return [
            ['value' => ProjectStatus::Planning->value, 'label' => 'Por iniciar'],
            ['value' => ProjectStatus::InProgress->value, 'label' => 'En progreso'],
            ['value' => ProjectStatus::Review->value, 'label' => 'En revisión'],
            ['value' => ProjectStatus::Completed->value, 'label' => 'Completado'],
            ['value' => ProjectStatus::Cancelled->value, 'label' => 'Cancelado'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function requirementStatusOptions(): array
    {
        return [
            ['value' => ProjectRequirementStatus::Open->value, 'label' => 'Abierto'],
            ['value' => ProjectRequirementStatus::InProgress->value, 'label' => 'En progreso'],
            ['value' => ProjectRequirementStatus::Done->value, 'label' => 'Resuelto'],
            ['value' => ProjectRequirementStatus::Cancelled->value, 'label' => 'Cancelado'],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function projectPriorityOptions(): array
    {
        return [
            ['value' => ProjectPriority::Low->value, 'label' => 'Baja'],
            ['value' => ProjectPriority::Normal->value, 'label' => 'Normal'],
            ['value' => ProjectPriority::High->value, 'label' => 'Alta'],
            ['value' => ProjectPriority::Urgent->value, 'label' => 'Urgente'],
        ];
    }
}
