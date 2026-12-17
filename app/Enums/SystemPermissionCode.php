<?php

namespace App\Enums;

enum SystemPermissionCode: string
{
    case PlatformConfigure = 'platform.configure';

    case CatalogManage = 'catalog.manage';

    case ClientsManage = 'clients.manage';

    case ClientsManageGlobal = 'clients.manage_global';

    case CommercialPortfolioManage = 'commercial_portfolio.manage';

    case CommercialPortfolioAssign = 'commercial_portfolio.assign';

    case PurchaseOrdersManage = 'purchase_orders.manage';

    case ProjectsManage = 'projects.manage';

    case ProjectReportsView = 'project_reports.view';

    case CommercialUsersCreate = 'commercial_users.create';

    case CommercialUsersRoleAssign = 'commercial_users.role.assign';

    case CompanyUsersManage = 'company_users.manage';

    case UserModuleAssignmentsManage = 'user_module_assignments.manage';

    case SupportSessionsOpen = 'support_sessions.open';

    case DataellaUsersView = 'dataella_users.view';

    case DataellaUsersRolesAssign = 'dataella_users.roles.assign';

    public function requiresDataellaEmployee(): bool
    {
        return in_array($this, [
            self::DataellaUsersView,
            self::DataellaUsersRolesAssign,
            self::ProjectsManage,
            self::ProjectReportsView,
        ], true);
    }

    /**
     * @return list<string>
     */
    public function allowedRoleCodes(): array
    {
        return match ($this) {
            self::PlatformConfigure,
            self::ClientsManageGlobal => [
                RoleCode::Root->value,
            ],
            self::CatalogManage,
            self::ClientsManage => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ],
            self::CommercialPortfolioManage,
            self::PurchaseOrdersManage,
            self::ProjectsManage,
            self::ProjectReportsView => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
                RoleCode::DataellaCommercial->value,
            ],
            self::CommercialPortfolioAssign,
            self::CommercialUsersCreate,
            self::CommercialUsersRoleAssign => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ],
            self::CompanyUsersManage => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
                RoleCode::CompanyAdministrator->value,
            ],
            self::DataellaUsersView,
            self::DataellaUsersRolesAssign => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ],
            self::UserModuleAssignmentsManage => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
                RoleCode::CompanyAdministrator->value,
            ],
            self::SupportSessionsOpen => [
                RoleCode::DataellaSupport->value,
            ],
        };
    }
}
