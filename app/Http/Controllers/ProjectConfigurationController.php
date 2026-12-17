<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProjectConfigurationRequest;
use App\Models\Company;
use App\Models\ProjectConfiguration;
use App\Models\User;
use App\Services\Projects\ProjectAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectConfigurationController extends Controller
{
    public function __construct(
        private readonly ProjectAccessService $projectAccess,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $companies = $this->projectAccess->companiesForProjectManagement($actor);
        $companyIds = $companies->modelKeys();
        $configurations = ProjectConfiguration::query()
            ->whereIn('company_id', $companyIds)
            ->get()
            ->keyBy('company_id');

        return Inertia::render('Projects/Configuration', [
            'companies' => $companies->map(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'nit' => $company->nit,
            ])->values()->all(),
            'configurations' => $configurations->map(static fn (ProjectConfiguration $configuration): array => [
                'companyId' => (int) $configuration->company_id,
                'status' => $configuration->status->value,
            ])->values()->all(),
        ]);
    }

    public function update(
        UpdateProjectConfigurationRequest $request,
        Company $company,
    ): RedirectResponse {
        $actor = $this->actor($request);
        $companies = $this->projectAccess->companiesForProjectManagement($actor);
        abort_unless($companies->contains(fn (Company $allowedCompany): bool => $allowedCompany->is($company)), 403);

        $configuration = ProjectConfiguration::query()->firstOrNew([
            'company_id' => $company->getKey(),
        ]);
        $configuration->status = $request->validated('status');

        if (! $configuration->exists) {
            $configuration->created_by_user_id = $actor->getKey();
        }

        $configuration->save();

        return back()->with('success', 'Configuración de proyectos actualizada.');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $this->projectAccess->authorizeProjectManagement($actor);

        return $actor;
    }
}
