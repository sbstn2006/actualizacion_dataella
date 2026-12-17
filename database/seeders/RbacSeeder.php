<?php

namespace Database\Seeders;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Role;
use App\Models\SystemPermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            /** @var array<string, SystemPermission> $permissions */
            $permissions = [];

            foreach ($this->permissionDefinitions() as $code => $definition) {
                $permissions[$code] = SystemPermission::query()->firstOrCreate(
                    ['code' => $code],
                    [
                        'name' => $definition['name'],
                        'description' => $definition['description'],
                        'status' => RecordStatus::Active->value,
                    ],
                );
            }

            /** @var array<string, Role> $roles */
            $roles = [];

            foreach ($this->roleDefinitions() as $code => $definition) {
                $roles[$code] = Role::query()->firstOrCreate(
                    ['code' => $code],
                    [
                        'name' => $definition['name'],
                        'description' => $definition['description'],
                        'status' => RecordStatus::Active->value,
                    ],
                );
            }

            /** @var array<string, list<int|string>> $rolePermissionIds */
            $rolePermissionIds = [];

            foreach (SystemPermissionCode::cases() as $permissionCode) {
                foreach ($permissionCode->allowedRoleCodes() as $roleCode) {
                    $rolePermissionIds[$roleCode][] = $permissions[$permissionCode->value]->getKey();
                }
            }

            foreach ($rolePermissionIds as $roleCode => $permissionIds) {
                $roles[$roleCode]->systemPermissions()->syncWithoutDetaching($permissionIds);
            }
        });
    }

    /**
     * @return array<string, array{name: string, description: string}>
     */
    private function permissionDefinitions(): array
    {
        return [
            SystemPermissionCode::PlatformConfigure->value => [
                'name' => 'Configurar plataforma',
                'description' => 'Consultar y administrar la configuración global de la plataforma.',
            ],
            SystemPermissionCode::CatalogManage->value => [
                'name' => 'Administrar catálogo',
                'description' => 'Administrar el catálogo y los productos de DATAella.',
            ],
            SystemPermissionCode::ClientsManage->value => [
                'name' => 'Administrar clientes',
                'description' => 'Realizar operaciones administrativas sobre clientes dentro del ámbito autorizado.',
            ],
            SystemPermissionCode::ClientsManageGlobal->value => [
                'name' => 'Administrar clientes globalmente',
                'description' => 'Realizar operaciones administrativas sobre cualquier cliente; exclusivo de Root.',
            ],
            SystemPermissionCode::CommercialPortfolioManage->value => [
                'name' => 'Gestionar cartera comercial',
                'description' => 'Gestionar operaciones comerciales dentro de la cartera asignada.',
            ],
            SystemPermissionCode::CommercialPortfolioAssign->value => [
                'name' => 'Asignar cartera comercial',
                'description' => 'Asignar o revocar carteras comerciales para otras identidades autorizadas.',
            ],
            SystemPermissionCode::PurchaseOrdersManage->value => [
                'name' => 'Gestionar órdenes de compra',
                'description' => 'Gestionar órdenes de compra y renovaciones dentro del ámbito autorizado.',
            ],
            SystemPermissionCode::ProjectsManage->value => [
                'name' => 'Gestionar proyectos',
                'description' => 'Crear y administrar proyectos, requerimientos y archivos dentro del ámbito autorizado.',
            ],
            SystemPermissionCode::ProjectReportsView->value => [
                'name' => 'Consultar informes de proyectos',
                'description' => 'Consultar informes de proyectos y métricas de negocio dentro del ámbito autorizado.',
            ],
            SystemPermissionCode::CommercialUsersCreate->value => [
                'name' => 'Crear usuarios comerciales',
                'description' => 'Crear identidades comerciales mediante una operación administrativa autorizada.',
            ],
            SystemPermissionCode::CommercialUsersRoleAssign->value => [
                'name' => 'Asignar roles comerciales',
                'description' => 'Asignar roles comerciales mediante una operación administrativa autorizada.',
            ],
            SystemPermissionCode::CompanyUsersManage->value => [
                'name' => 'Administrar usuarios de empresa',
                'description' => 'Administrar usuarios dentro del ámbito empresarial autorizado.',
            ],
            SystemPermissionCode::UserModuleAssignmentsManage->value => [
                'name' => 'Administrar asignaciones de usuarios',
                'description' => 'Administrar concesiones individuales de módulos y acciones contratados.',
            ],
            SystemPermissionCode::SupportSessionsOpen->value => [
                'name' => 'Abrir sesiones de soporte',
                'description' => 'Solicitar o abrir sesiones temporales de soporte sujetas a sus controles.',
            ],
            SystemPermissionCode::DataellaUsersView->value => [
                'name' => 'Consultar usuarios internos',
                'description' => 'Consultar identidades clasificadas como empleados de DATAella.',
            ],
            SystemPermissionCode::DataellaUsersRolesAssign->value => [
                'name' => 'Asignar roles globales',
                'description' => 'Asignar roles globales a otros empleados de DATAella, sujeto a las restricciones de privilegio.',
            ],
        ];
    }

    /**
     * @return array<string, array{name: string, description: string}>
     */
    private function roleDefinitions(): array
    {
        return [
            RoleCode::Root->value => [
                'name' => 'Root',
                'description' => 'Administración global y configuración explícita de la plataforma.',
            ],
            RoleCode::DataellaAdministrator->value => [
                'name' => 'Administrador DATAella',
                'description' => 'Administración de catálogo, clientes y operaciones administrativas dentro del ámbito asignado.',
            ],
            RoleCode::DataellaCommercial->value => [
                'name' => 'Comercial DATAella',
                'description' => 'Gestión comercial limitada a la cartera asignada.',
            ],
            RoleCode::DataellaSupport->value => [
                'name' => 'Soporte DATAella',
                'description' => 'Atención mediante sesiones temporales, controladas y auditadas.',
            ],
            RoleCode::CompanyAdministrator->value => [
                'name' => 'Administrador de empresa',
                'description' => 'Administración de usuarios y concesiones dentro de su propia empresa.',
            ],
            RoleCode::OperationalUser->value => [
                'name' => 'Usuario operativo',
                'description' => 'Uso de módulos y acciones asignados explícitamente; sin permisos administrativos.',
            ],
        ];
    }
}
