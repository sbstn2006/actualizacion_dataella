<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\ProjectStatus;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Presupuesto;
use App\Models\Project;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectReportController extends Controller
{
    public function __construct(
        private readonly CompanyAdministrationService $companyAdministration,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $companies = $this->companyAdministration->companiesForBudgetManagement($actor);
        $companyIds = $companies->modelKeys();
        $filters = $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $companyId = isset($filters['company_id']) ? (int) $filters['company_id'] : null;
        abort_if($companyId !== null && ! in_array($companyId, $companyIds, true), 403);
        $scopedCompanyIds = $companyId === null ? $companyIds : [$companyId];

        $projectsByStatus = DB::table('projects')
            ->whereIn('company_id', $scopedCompanyIds)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status,
                'label' => self::projectStatusLabel((string) $row->status),
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $productsByStatus = DB::table('company_products')
            ->whereIn('company_id', $scopedCompanyIds)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status,
                'label' => (string) $row->status === 'active' ? 'Activo' : 'Inactivo',
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $ordersByStatus = DB::table('purchase_orders')
            ->whereIn('company_id', $scopedCompanyIds)
            ->select('status_id')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status_id')
            ->orderBy('status_id')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status_id,
                'label' => match ((int) $row->status_id) {
                    1 => 'Activo',
                    2 => 'Inactivo',
                    default => 'Estado '.$row->status_id,
                },
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $legacyBudgetsAvailable = Schema::hasTable((new Presupuesto)->getTable())
            && Schema::hasColumn((new Presupuesto)->getTable(), 'idEmpresa')
            && Schema::hasColumn((new Presupuesto)->getTable(), 'idEstado');
        $budgetsByStatus = $legacyBudgetsAvailable
            ? Presupuesto::query()
                ->whereIn('idEmpresa', $scopedCompanyIds)
                ->select('idEstado')
                ->selectRaw('COUNT(*) AS total')
                ->groupBy('idEstado')
                ->orderBy('idEstado')
                ->get()
                ->map(static fn (object $row): array => [
                    'status' => (string) $row->idEstado,
                    'label' => match ((int) $row->idEstado) {
                        Presupuesto::ACTIVE_STATE_ID => 'Activo',
                        Presupuesto::INACTIVE_STATE_ID => 'Inactivo',
                        default => 'Estado '.$row->idEstado,
                    },
                    'total' => (int) $row->total,
                ])
                ->values()
                ->all()
            : [];

        $projects = $this->projectQuery($scopedCompanyIds, $companyId)
            ->with(['company:id,name'])
            ->withCount('requirements')
            ->orderByDesc('projects.updated_at')
            ->paginate(50)
            ->withQueryString()
            ->through(static fn (Project $project): array => [
                'id' => (int) $project->getKey(),
                'name' => $project->name,
                'companyName' => $project->company->name,
                'status' => $project->status->value,
                'priority' => $project->priority->value,
                'dueAt' => $project->due_at?->toDateString(),
                'requirementsCount' => $project->requirements_count,
            ]);

        return Inertia::render('Projects/Reports', [
            'companies' => $companies->map(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
            ])->values()->all(),
            'filters' => ['companyId' => $companyId],
            'projectsByStatus' => $projectsByStatus,
            'productsByStatus' => $productsByStatus,
            'ordersByStatus' => $ordersByStatus,
            'legacyBudgets' => [
                'available' => $legacyBudgetsAvailable,
                'byStatus' => $budgetsByStatus,
            ],
            'projects' => $projects,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $actor = $this->actor($request);
        $companies = $this->companyAdministration->companiesForBudgetManagement($actor);
        $companyIds = $companies->modelKeys();
        $filters = $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);
        $companyId = isset($filters['company_id']) ? (int) $filters['company_id'] : null;
        abort_if($companyId !== null && ! in_array($companyId, $companyIds, true), 403);
        $scopedCompanyIds = $companyId === null ? $companyIds : [$companyId];
        $requirementsCount = DB::table('project_requirements')
            ->select('project_id')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('project_id');
        $rows = DB::table('projects')
            ->join('companies', 'companies.id', '=', 'projects.company_id')
            ->leftJoinSub($requirementsCount, 'requirements', 'requirements.project_id', '=', 'projects.id')
            ->whereIn('projects.company_id', $scopedCompanyIds)
            ->when($companyId !== null, fn ($query) => $query->where('projects.company_id', $companyId))
            ->orderBy('projects.id')
            ->select([
                'projects.id',
                'companies.name as company_name',
                'projects.name',
                'projects.status',
                'projects.priority',
                'projects.starts_at',
                'projects.due_at',
                'requirements.total as requirements_count',
            ]);

        return response()->streamDownload(static function () use ($rows): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('No se pudo generar el archivo de informes.');
            }

            fputcsv($output, ['ID', 'Empresa', 'Proyecto', 'Estado', 'Prioridad', 'Inicio', 'Vencimiento', 'Requerimientos'], ',', '"', '');

            foreach ($rows->cursor() as $row) {
                fputcsv($output, [
                    $row->id,
                    self::safeCsvValue($row->company_name),
                    self::safeCsvValue($row->name),
                    self::safeCsvValue($row->status),
                    self::safeCsvValue($row->priority),
                    $row->starts_at,
                    $row->due_at,
                    (int) ($row->requirements_count ?? 0),
                ], ',', '"', '');
            }

            fclose($output);
        }, 'informe-proyectos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless(
            $actor instanceof User
                && $actor->isActive()
                && $actor->identity_type === IdentityType::DataellaEmployee
                && $actor->can(SystemPermissionCode::ProjectReportsView->value),
            403,
        );

        return $actor;
    }

    /**
     * @param  list<int>  $companyIds
     * @return Builder<Project>
     */
    private function projectQuery(array $companyIds, ?int $companyId): Builder
    {
        return Project::query()
            ->whereIn('company_id', $companyIds)
            ->when($companyId !== null, fn (Builder $query) => $query->where('company_id', $companyId));
    }

    private static function projectStatusLabel(string $status): string
    {
        return match ($status) {
            ProjectStatus::Planning->value => 'Por iniciar',
            ProjectStatus::InProgress->value => 'En progreso',
            ProjectStatus::Review->value => 'En revisión',
            ProjectStatus::Completed->value => 'Completado',
            ProjectStatus::Cancelled->value => 'Cancelado',
            default => $status,
        };
    }

    private static function safeCsvValue(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
