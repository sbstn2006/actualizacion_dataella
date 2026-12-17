<?php

namespace App\Services\Projects;

use App\Enums\IdentityType;
use App\Enums\ProjectActionCode;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\Project;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProjectAccessService
{
    public function __construct(
        private readonly CompanyAdministrationService $companyAdministration,
        private readonly UserAccessAssignmentService $assignmentService,
    ) {}

    public function canManageProjects(User $actor): bool
    {
        return $actor->isActive()
            && $actor->identity_type === IdentityType::DataellaEmployee
            && $actor->can(SystemPermissionCode::ProjectsManage->value);
    }

    public function authorizeProjectManagement(User $actor): void
    {
        abort_unless($this->canManageProjects($actor), 403);
    }

    public function canUseProjectAction(User $actor, ProjectActionCode $actionCode): bool
    {
        if ($this->canManageProjects($actor)) {
            return true;
        }

        $module = Module::query()
            ->where('code', Module::PROJECTS_CODE)
            ->where('status', RecordStatus::Active->value)
            ->first();

        if ($module === null) {
            return false;
        }

        $action = ModuleAction::query()
            ->where('module_id', $module->getKey())
            ->where('code', $actionCode->value)
            ->where('status', RecordStatus::Active->value)
            ->first();

        return $action !== null
            && $this->assignmentService->canUseAction($actor, (int) $action->getKey());
    }

    public function authorizeProjectAction(User $actor, ProjectActionCode $actionCode): void
    {
        abort_unless($this->canUseProjectAction($actor, $actionCode), 403);
    }

    /**
     * @return list<int>
     */
    public function companyIdsForProjectAccess(User $actor): array
    {
        if ($actor->identity_type === IdentityType::DataellaEmployee) {
            $this->authorizeProjectManagement($actor);

            return $this->companyAdministration
                ->companiesForBudgetManagement($actor)
                ->modelKeys();
        }

        abort_unless(
            $actor->isActive()
                && $actor->identity_type === IdentityType::CompanyEmployee
                && $actor->company_id !== null,
            403,
        );

        $module = Module::query()
            ->where('code', Module::PROJECTS_CODE)
            ->where('status', RecordStatus::Active->value)
            ->first();

        abort_unless(
            $module instanceof Module
                && $this->assignmentService->canUseModule($actor, (int) $module->getKey()),
            403,
        );

        return [(int) $actor->company_id];
    }

    public function projectsFor(User $actor): Builder
    {
        return Project::query()
            ->whereIn('company_id', $this->companyIdsForProjectAccess($actor));
    }

    public function projectFor(User $actor, int $projectId): Project
    {
        return $this->projectsFor($actor)->findOrFail($projectId);
    }

    /**
     * @return Collection<int, Company>
     */
    public function companiesForProjectManagement(User $actor): Collection
    {
        $this->authorizeProjectManagement($actor);

        return $this->companyAdministration->companiesForBudgetManagement($actor);
    }
}
