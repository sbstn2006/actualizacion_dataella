<?php

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Http\Controllers\Admin\CatalogActionController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CentralUserController;
use App\Http\Controllers\Admin\CompanyAdministrationController;
use App\Http\Controllers\Admin\CompanyContactController;
use App\Http\Controllers\Admin\CompanyProductController;
use App\Http\Controllers\Admin\CompanyRoleController;
use App\Http\Controllers\Admin\CompanyUserAdministrationController;
use App\Http\Controllers\Admin\ContractAdministrationController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RbacCatalogController;
use App\Http\Controllers\Admin\SupportAccessSessionController;
use App\Http\Controllers\Admin\UserAdministrationController;
use App\Http\Controllers\Admin\UserCompanyAccessController;
use App\Http\Controllers\Admin\UserModuleAssignmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\OrdenCompraController;
use App\Http\Controllers\PhoneContactController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\ProjectAttachmentController;
use App\Http\Controllers\ProjectConfigurationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectReportController;
use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes - DATAella Portal
|--------------------------------------------------------------------------
*/

// ── Rutas públicas (accesibles sin autenticación) ────────────────────────

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest')->name('login.post');
Route::get('/login/otp-channel', [AuthController::class, 'showOtpChannels'])
    ->middleware('guest')
    ->name('otp.channels');
Route::post('/login/otp-channel', [AuthController::class, 'chooseOtpChannel'])
    ->middleware('guest')
    ->name('otp.channels.post');
Route::get('/login/verify', [AuthController::class, 'showVerifyCode'])
    ->middleware('guest')
    ->name('otp.verify');
Route::post('/login/verify', [AuthController::class, 'verifyCode'])
    ->middleware('guest')
    ->name('otp.verify.post');
Route::get('/login/verify-sms', [AuthController::class, 'showVerifySms'])
    ->middleware('guest')
    ->name('otp.sms.verify');
Route::post('/login/verify-sms', [AuthController::class, 'verifySmsCode'])
    ->middleware('guest')
    ->name('otp.sms.verify.post');
Route::post('/login/verify-sms/reenviar', [AuthController::class, 'resendSmsCode'])
    ->middleware('guest')
    ->name('otp.sms.resend');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// ── Rutas protegidas (requieren una cuenta activa y sesión autenticada) ──
Route::middleware(['auth', 'user.active'])->group(function () {
    Route::get('/admin/rbac/catalog', RbacCatalogController::class)
        ->middleware('can:platform.configure')
        ->name('admin.rbac.catalog');

    Route::prefix('admin/actions')->name('admin.actions.')
        ->middleware('can:catalog.manage')
        ->group(function (): void {
            Route::get('/', [CatalogActionController::class, 'index'])->name('index');
            Route::post('/', [CatalogActionController::class, 'store'])->name('store');
            Route::put('/{catalogAction}', [CatalogActionController::class, 'update'])
                ->whereNumber('catalogAction')
                ->name('update');
            Route::delete('/{catalogAction}', [CatalogActionController::class, 'destroy'])
                ->whereNumber('catalogAction')
                ->name('destroy');
        });

    Route::prefix('admin/categories')->name('admin.categories.')
        ->middleware('can:catalog.manage')
        ->group(function (): void {
            Route::get('/', [CategoryController::class, 'index'])->name('index');
            Route::get('/export', [CategoryController::class, 'export'])->name('export');
            Route::post('/', [CategoryController::class, 'store'])->name('store');
            Route::put('/{category}', [CategoryController::class, 'update'])
                ->whereNumber('category')
                ->name('update');
            Route::delete('/{category}', [CategoryController::class, 'destroy'])
                ->whereNumber('category')
                ->name('destroy');
        });

    Route::prefix('admin/products')->name('admin.products.')
        ->middleware('can:catalog.manage')
        ->group(function (): void {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::put('/{product}', [ProductController::class, 'update'])
                ->whereNumber('product')
                ->name('update');
            Route::delete('/{product}', [ProductController::class, 'destroy'])
                ->whereNumber('product')
                ->name('destroy');
        });

    Route::get('/admin/custom-products', [CompanyProductController::class, 'directory'])
        ->middleware('can:clients.manage')
        ->name('admin.custom_products.index');

    Route::prefix('admin/users')->name('admin.users.')->group(function (): void {
        Route::get('/', [UserAdministrationController::class, 'index'])
            ->middleware('can:dataella_users.view')
            ->name('index');
        Route::get('/{userId}/access', [UserCompanyAccessController::class, 'show'])
            ->whereNumber('userId')
            ->middleware('can:dataella_users.view')
            ->name('access');
        Route::get('/{userId}', [UserAdministrationController::class, 'show'])
            ->whereNumber('userId')
            ->middleware('can:dataella_users.view')
            ->name('show');
        Route::patch('/{userId}/role', [UserAdministrationController::class, 'updateRole'])
            ->whereNumber('userId')
            ->middleware('can:dataella_users.view')
            ->name('role.update');
        Route::patch('/{userId}/classify-internal', [UserAdministrationController::class, 'classifyAsDataellaEmployee'])
            ->whereNumber('userId')
            ->middleware('can:platform.configure')
            ->name('classify-internal');
    });

    Route::prefix('admin/central-users')->name('admin.central-users.')->group(function (): void {
        Route::get('/', [CentralUserController::class, 'index'])
            ->middleware('can:dataella_users.view')
            ->name('index');
        Route::post('/', [CentralUserController::class, 'store'])
            ->middleware('can:dataella_users.roles.assign')
            ->name('store');
        Route::put('/{userId}', [CentralUserController::class, 'update'])
            ->whereNumber('userId')
            ->middleware('can:dataella_users.roles.assign')
            ->name('update');
        Route::patch('/{userId}/company-global-role', [CentralUserController::class, 'updateCompanyGlobalRole'])
            ->whereNumber('userId')
            ->middleware('can:dataella_users.roles.assign')
            ->name('company-global-role.update');
    });

    Route::get('/admin/company-users', [CompanyUserAdministrationController::class, 'directory'])
        ->middleware([
            'can:clients.manage',
            'can:company_users.manage',
            'can:user_module_assignments.manage',
        ])
        ->name('admin.company-users.index');

    Route::prefix('admin/companies')->name('admin.companies.')->group(function (): void {
        Route::get('/', [CompanyAdministrationController::class, 'index'])->name('index');
        Route::get('/create', [CompanyAdministrationController::class, 'create'])->name('create');
        Route::post('/', [CompanyAdministrationController::class, 'store'])->name('store');
        Route::prefix('{companyId}/users')->name('users.')
            ->whereNumber('companyId')
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->group(function (): void {
                Route::get('/', [CompanyUserAdministrationController::class, 'index'])->name('index');
                Route::post('/', [CompanyUserAdministrationController::class, 'store'])->name('store');
                Route::put('/{userId}', [CompanyUserAdministrationController::class, 'update'])
                    ->whereNumber('userId')
                    ->name('update');
                Route::post('/roles', [CompanyRoleController::class, 'store'])->name('roles.store');
                Route::put('/roles/{roleId}', [CompanyRoleController::class, 'update'])
                    ->whereNumber('roleId')
                    ->name('roles.update');
                Route::patch('/roles/{roleId}/status', [CompanyRoleController::class, 'updateStatus'])
                    ->whereNumber('roleId')
                    ->name('roles.status');
            });
        Route::get('/{companyId}/custom-products', [CompanyProductController::class, 'index'])
            ->whereNumber('companyId')
            ->middleware('can:clients.manage')
            ->name('custom-products.index');
        Route::post('/{companyId}/custom-products', [CompanyProductController::class, 'store'])
            ->whereNumber('companyId')
            ->middleware('can:clients.manage')
            ->name('custom-products.store');
        Route::put('/{companyId}/custom-products/{companyProductId}', [CompanyProductController::class, 'update'])
            ->whereNumber(['companyId', 'companyProductId'])
            ->middleware('can:clients.manage')
            ->name('custom-products.update');
        Route::delete('/{companyId}/custom-products/{companyProductId}', [CompanyProductController::class, 'destroy'])
            ->whereNumber(['companyId', 'companyProductId'])
            ->middleware('can:clients.manage')
            ->name('custom-products.destroy');
        Route::get('/{companyId}/functional-users', [CompanyContactController::class, 'index'])
            ->whereNumber('companyId')
            ->middleware(['can:clients.manage', 'can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('functional-users.index');
        Route::post('/{companyId}/functional-users', [CompanyContactController::class, 'store'])
            ->whereNumber('companyId')
            ->middleware(['can:clients.manage', 'can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('functional-users.store');
        Route::put('/{companyId}/functional-users/{contactId}', [CompanyContactController::class, 'update'])
            ->whereNumber(['companyId', 'contactId'])
            ->middleware(['can:clients.manage', 'can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('functional-users.update');
        Route::delete('/{companyId}/functional-users/{contactId}', [CompanyContactController::class, 'destroy'])
            ->whereNumber(['companyId', 'contactId'])
            ->middleware(['can:clients.manage', 'can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('functional-users.destroy');
        Route::get('/{companyId}', [CompanyAdministrationController::class, 'show'])
            ->whereNumber('companyId')
            ->name('show');
        Route::put('/{companyId}', [CompanyAdministrationController::class, 'update'])
            ->whereNumber('companyId')
            ->name('update');
        Route::patch('/{companyId}/status', [CompanyAdministrationController::class, 'updateStatus'])
            ->whereNumber('companyId')
            ->name('status.update');
        Route::post('/{companyId}/access-grants', [CompanyAdministrationController::class, 'assignAccess'])
            ->whereNumber('companyId')
            ->name('access-grants.store');
        Route::patch('/{companyId}/access-grants/{grantId}/revoke', [CompanyAdministrationController::class, 'revokeAccess'])
            ->whereNumber(['companyId', 'grantId'])
            ->name('access-grants.revoke');
        Route::get('/{companyId}/contracts', [ContractAdministrationController::class, 'index'])
            ->whereNumber('companyId')
            ->middleware('can:purchase_orders.manage')
            ->name('contracts.index');
        Route::post('/{companyId}/contracts', [ContractAdministrationController::class, 'store'])
            ->whereNumber('companyId')
            ->middleware('can:purchase_orders.manage')
            ->name('contracts.store');
        Route::get('/{companyId}/user-access', [UserModuleAssignmentController::class, 'index'])
            ->whereNumber('companyId')
            ->name('user-access.index');
        Route::get('/{companyId}/support-sessions', [SupportAccessSessionController::class, 'index'])
            ->whereNumber('companyId')
            ->middleware('can:clients.manage')
            ->name('support-sessions.index');
        Route::get('/{companyId}/support-sessions/targets/{targetUserId}/scope', [SupportAccessSessionController::class, 'scope'])
            ->whereNumber(['companyId', 'targetUserId'])
            ->middleware('can:clients.manage')
            ->name('support-sessions.scope');
        Route::post('/{companyId}/support-sessions', [SupportAccessSessionController::class, 'store'])
            ->whereNumber('companyId')
            ->middleware('can:clients.manage')
            ->name('support-sessions.store');
        Route::patch('/{companyId}/support-sessions/{sessionId}/revoke', [SupportAccessSessionController::class, 'revoke'])
            ->whereNumber(['companyId', 'sessionId'])
            ->middleware('can:clients.manage')
            ->name('support-sessions.revoke');
        Route::post('/{companyId}/users/associate', [UserModuleAssignmentController::class, 'associate'])
            ->whereNumber('companyId')
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('user-access.users.associate');
        Route::post('/{companyId}/users/{userId}/modules/{moduleId}', [UserModuleAssignmentController::class, 'assignModule'])
            ->whereNumber(['companyId', 'userId', 'moduleId'])
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('user-access.modules.assign');
        Route::patch('/{companyId}/users/{userId}/modules/{moduleId}/revoke', [UserModuleAssignmentController::class, 'revokeModule'])
            ->whereNumber(['companyId', 'userId', 'moduleId'])
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('user-access.modules.revoke');
        Route::post('/{companyId}/users/{userId}/modules/{moduleId}/actions/{actionId}', [UserModuleAssignmentController::class, 'assignAction'])
            ->whereNumber(['companyId', 'userId', 'moduleId', 'actionId'])
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('user-access.actions.assign');
        Route::patch('/{companyId}/users/{userId}/modules/{moduleId}/actions/{actionId}/revoke', [UserModuleAssignmentController::class, 'revokeAction'])
            ->whereNumber(['companyId', 'userId', 'moduleId', 'actionId'])
            ->middleware(['can:company_users.manage', 'can:user_module_assignments.manage'])
            ->name('user-access.actions.revoke');
    });

    Route::prefix('support/sessions')->name('support.sessions.')
        ->middleware('can:support_sessions.open')
        ->group(function (): void {
            Route::get('/', [SupportAccessSessionController::class, 'supportIndex'])->name('index');
            Route::get('/{sessionId}', [SupportAccessSessionController::class, 'supportShow'])
                ->whereNumber('sessionId')
                ->name('show');
            Route::get('/{sessionId}/modules/{moduleId}', [SupportAccessSessionController::class, 'module'])
                ->whereNumber(['sessionId', 'moduleId'])
                ->name('modules.show');
            Route::patch('/{sessionId}/close', [SupportAccessSessionController::class, 'close'])
                ->whereNumber('sessionId')
                ->name('close');
        });

    Route::prefix('admin/contracts')->name('admin.contracts.')->middleware('can:purchase_orders.manage')->group(function (): void {
        Route::get('/{contractId}', [ContractAdministrationController::class, 'show'])
            ->whereNumber('contractId')
            ->name('show');
        Route::post('/{contractId}/renew', [ContractAdministrationController::class, 'renew'])
            ->whereNumber('contractId')
            ->name('renew');
        Route::post('/{contractId}/periods/{periodId}/products', [ContractAdministrationController::class, 'addProduct'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('products.store');
        Route::post('/{contractId}/periods/{periodId}/modules', [ContractAdministrationController::class, 'addDirectModule'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('modules.store');
        Route::patch('/{contractId}/periods/{periodId}/activate', [ContractAdministrationController::class, 'activate'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('periods.activate');
        Route::patch('/{contractId}/periods/{periodId}/suspend', [ContractAdministrationController::class, 'suspend'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('periods.suspend');
        Route::patch('/{contractId}/periods/{periodId}/resume', [ContractAdministrationController::class, 'resume'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('periods.resume');
        Route::patch('/{contractId}/periods/{periodId}/cancel', [ContractAdministrationController::class, 'cancelPeriod'])
            ->whereNumber(['contractId', 'periodId'])
            ->name('periods.cancel');
        Route::patch('/{contractId}/periods/{periodId}/products/{itemId}/cancel', [ContractAdministrationController::class, 'cancelProduct'])
            ->whereNumber(['contractId', 'periodId', 'itemId'])
            ->name('products.cancel');
        Route::patch('/{contractId}/periods/{periodId}/modules/{itemId}/cancel', [ContractAdministrationController::class, 'cancelDirectModule'])
            ->whereNumber(['contractId', 'periodId', 'itemId'])
            ->name('modules.cancel');
    });

    Route::prefix('presupuestos')->name('presupuestos.')->group(function () {
        Route::get('/', [PresupuestoController::class, 'index'])->name('index');
        Route::get('/crear', [PresupuestoController::class, 'create'])->name('create');
        Route::post('/', [PresupuestoController::class, 'store'])->name('store');
        Route::get('/{presupuesto}', [PresupuestoController::class, 'show'])
            ->whereNumber('presupuesto')
            ->name('show');
        Route::patch('/{presupuesto}/toggle-active', [PresupuestoController::class, 'toggleActive'])->name('toggle-active');
    });

    Route::prefix('catalogo')
        ->name('catalogo.')
        ->middleware('can:catalog.manage')
        ->group(function (): void {
            Route::get('/', [CatalogoController::class, 'index'])->name('index');
            Route::post('/', [CatalogoController::class, 'store'])->name('store');
            Route::put('/{catalogo}', [CatalogoController::class, 'update'])
                ->whereNumber('catalogo')
                ->name('update');
        });

    Route::prefix('orden-de-compra')
        ->name('orden-de-compra.')
        ->middleware('can:purchase_orders.manage')
        ->group(function (): void {
            Route::get('/', [OrdenCompraController::class, 'index'])->name('index');
            Route::post('/', [OrdenCompraController::class, 'store'])->name('store');
            Route::patch('/{orden}/status', [OrdenCompraController::class, 'updateStatus'])->name('status.update');
        });

    Route::prefix('projects')->name('projects.')->group(function (): void {
        Route::get('/', [ProjectController::class, 'index'])->name('index');
        Route::post('/', [ProjectController::class, 'store'])
            ->middleware('can:projects.manage')
            ->name('store');
        Route::get('/{projectId}', [ProjectController::class, 'show'])
            ->whereNumber('projectId')
            ->name('show');
        Route::patch('/{projectId}/status', [ProjectController::class, 'updateStatus'])
            ->whereNumber('projectId')
            ->middleware('can:projects.manage')
            ->name('status.update');
        Route::post('/{projectId}/requirements', [ProjectController::class, 'storeRequirement'])
            ->whereNumber('projectId')
            ->name('requirements.store');
        Route::patch('/{projectId}/requirements/{requirementId}/status', [ProjectController::class, 'updateRequirementStatus'])
            ->whereNumber(['projectId', 'requirementId'])
            ->middleware('can:projects.manage')
            ->name('requirements.status.update');
        Route::post('/{projectId}/comments', [ProjectController::class, 'storeComment'])
            ->whereNumber('projectId')
            ->name('comments.store');
        Route::post('/{projectId}/attachments', [ProjectAttachmentController::class, 'store'])
            ->whereNumber('projectId')
            ->name('attachments.store');
        Route::get('/{projectId}/attachments/{attachmentId}', [ProjectAttachmentController::class, 'download'])
            ->whereNumber(['projectId', 'attachmentId'])
            ->name('attachments.download');
    });

    Route::prefix('project-configurations')->name('project-configurations.')
        ->middleware('can:projects.manage')
        ->group(function (): void {
            Route::get('/', [ProjectConfigurationController::class, 'index'])->name('index');
            Route::put('/{company}', [ProjectConfigurationController::class, 'update'])
                ->whereNumber('company')
                ->name('update');
        });

    Route::prefix('project-reports')->name('project-reports.')
        ->middleware('can:project_reports.view')
        ->group(function (): void {
            Route::get('/', [ProjectReportController::class, 'index'])->name('index');
            Route::get('/export', [ProjectReportController::class, 'export'])->name('export');
        });

    Route::get('/perfil/telefono', [PhoneContactController::class, 'show'])->name('profile.phone');
    Route::post('/perfil/telefono', [PhoneContactController::class, 'store'])->name('profile.phone.store');
    Route::post('/perfil/telefono/verificar', [PhoneContactController::class, 'verify'])->name('profile.phone.verify');
    Route::post('/perfil/telefono/reenviar', [PhoneContactController::class, 'resend'])->name('profile.phone.resend');
    Route::patch('/perfil/telefono/consentimiento', [PhoneContactController::class, 'updateConsent'])
        ->name('profile.phone.consent');
    Route::post('/perfil/telefono/desactivar', [PhoneContactController::class, 'deactivate'])
        ->name('profile.phone.deactivate');

    Route::get('/', function (Request $request, UserAccessAssignmentService $assignmentService) {
        $requestedModule = $request->query('modulo');

        if ($requestedModule !== null) {
            abort_unless(is_string($requestedModule) && $requestedModule !== '', 404);

            if ($requestedModule !== 'dashboard') {
                return redirect()->route('modulo', ['name' => $requestedModule]);
            }
        }

        $user = $request->user();
        $hasGlobalModuleAccess = $user instanceof User
            && $user->can(SystemPermissionCode::PlatformConfigure->value);
        $availableModules = [];

        if ($user instanceof User && $user->identity_type === IdentityType::CompanyEmployee) {
            $company = $user->company;

            if ($company instanceof Company) {
                $availableModules = $assignmentService->effectiveAssignmentsFor($user, $company);
            }
        }

        $availableModuleIds = array_map(
            static fn (array $module): int => (int) $module['id'],
            $availableModules,
        );
        $moduleCatalog = Module::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'status'])
            ->map(static fn (Module $module): array => [
                'id' => (int) $module->getKey(),
                'name' => $module->name,
                'code' => $module->code,
                'isActive' => $module->status === RecordStatus::Active,
                'isAvailable' => $hasGlobalModuleAccess
                    ? $module->status === RecordStatus::Active
                    : in_array((int) $module->getKey(), $availableModuleIds, true),
            ])
            ->all();

        return Inertia::render('Inicio', [
            'activeModule' => 'dashboard',
            'availableModules' => $availableModules,
            'moduleCatalog' => $moduleCatalog,
        ]);
    })->name('home');

    Route::get('/modulo/{name}', function (string $name, UserAccessAssignmentService $assignmentService) {
        $legacyModuleNames = [
            'kanban' => 'Kanban Proyectos',
            'acciones' => 'Acciones',
            'categoria' => 'Categoría',
            'cliente' => 'Cliente',
            'catalogo' => 'Catálogo',
            'cliente-personalizado' => 'Cliente personalizado',
            'orden-de-compra' => 'Orden de compra',
            'presupuesto' => 'Presupuesto',
            'proyectos-dataella' => 'Proyectos Dataella',
            'reportes' => 'Reportes',
            'proyectos-configuracion' => 'Proyectos Configuración',
        ];
        $user = request()->user();
        $hasGlobalModuleAccess = $user instanceof User
            && $user->can(SystemPermissionCode::PlatformConfigure->value);
        if (in_array($name, ['kanban', 'proyectos-dataella'], true)) {
            return redirect()->route('projects.index');
        }

        if ($name === 'proyectos-configuracion'
            && $user instanceof User
            && $user->can(SystemPermissionCode::ProjectsManage->value)) {
            return redirect()->route('project-configurations.index');
        }

        if ($name === 'reportes'
            && $user instanceof User
            && $user->can(SystemPermissionCode::ProjectReportsView->value)) {
            return redirect()->route('project-reports.index');
        }

        if ($user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $name === 'cliente'
            && ($user->can(SystemPermissionCode::ClientsManage->value)
                || $user->can(SystemPermissionCode::CommercialPortfolioManage->value))) {
            return redirect()->route('admin.companies.index');
        }

        if ($user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $name === 'cliente-personalizado'
            && $user->can(SystemPermissionCode::ClientsManage->value)) {
            return redirect()->route('admin.custom_products.index');
        }

        if ($user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $name === 'presupuesto'
            && ($user->can(SystemPermissionCode::CommercialPortfolioManage->value)
                || $user->can(SystemPermissionCode::ClientsManage->value))) {
            return redirect()->route('presupuestos.index');
        }

        if ($user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $name === 'orden-de-compra'
            && $user->can(SystemPermissionCode::PurchaseOrdersManage->value)) {
            return redirect()->route('orden-de-compra.index');
        }

        if ($user instanceof User
            && $name === 'catalogo'
            && ($user->can(SystemPermissionCode::CatalogManage->value) || $hasGlobalModuleAccess)) {
            return redirect()->route('catalogo.index');
        }

        $catalogModuleRoutes = [
            'acciones' => 'admin.actions.index',
            'categoria' => 'admin.categories.index',
        ];

        if ($user instanceof User
            && isset($catalogModuleRoutes[$name])
            && $user->can(SystemPermissionCode::CatalogManage->value)) {
            return redirect()->route($catalogModuleRoutes[$name]);
        }

        abort_unless(
            $user instanceof User
                && ($hasGlobalModuleAccess || $user->identity_type === IdentityType::CompanyEmployee),
            403,
        );

        $module = Module::query()->where('code', $name)->first();

        $availableModules = [];
        if ($module instanceof Module) {
            abort_unless($module->status === RecordStatus::Active, 404);
            $moduleName = $module->name;
        } else {
            abort_unless($hasGlobalModuleAccess && isset($legacyModuleNames[$name]), 404);
            $moduleName = $legacyModuleNames[$name];
        }

        if (! $hasGlobalModuleAccess) {
            abort_unless($assignmentService->canUseModule($user, (int) $module->getKey()), 403);

            $company = $user->company;
            abort_unless($company instanceof Company, 403);

            $availableModules = $assignmentService->effectiveAssignmentsFor($user, $company);
        }

        return Inertia::render('Inicio', [
            'activeModule' => $name,
            'moduleName' => $moduleName,
            'availableModules' => $availableModules,
        ]);
    })->name('modulo');
});
