<?php

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Http\Controllers\Admin\CompanyAdministrationController;
use App\Http\Controllers\Admin\ContractAdministrationController;
use App\Http\Controllers\Admin\RbacCatalogController;
use App\Http\Controllers\Admin\SupportAccessSessionController;
use App\Http\Controllers\Admin\UserAdministrationController;
use App\Http\Controllers\Admin\UserCompanyAccessController;
use App\Http\Controllers\Admin\UserModuleAssignmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PhoneContactController;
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

    Route::prefix('admin/companies')->name('admin.companies.')->group(function (): void {
        Route::get('/', [CompanyAdministrationController::class, 'index'])->name('index');
        Route::get('/create', [CompanyAdministrationController::class, 'create'])->name('create');
        Route::post('/', [CompanyAdministrationController::class, 'store'])->name('store');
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
            ->name('user-access.users.associate');
        Route::post('/{companyId}/users/{userId}/modules/{moduleId}', [UserModuleAssignmentController::class, 'assignModule'])
            ->whereNumber(['companyId', 'userId', 'moduleId'])
            ->name('user-access.modules.assign');
        Route::patch('/{companyId}/users/{userId}/modules/{moduleId}/revoke', [UserModuleAssignmentController::class, 'revokeModule'])
            ->whereNumber(['companyId', 'userId', 'moduleId'])
            ->name('user-access.modules.revoke');
        Route::post('/{companyId}/users/{userId}/modules/{moduleId}/actions/{actionId}', [UserModuleAssignmentController::class, 'assignAction'])
            ->whereNumber(['companyId', 'userId', 'moduleId', 'actionId'])
            ->name('user-access.actions.assign');
        Route::patch('/{companyId}/users/{userId}/modules/{moduleId}/actions/{actionId}/revoke', [UserModuleAssignmentController::class, 'revokeAction'])
            ->whereNumber(['companyId', 'userId', 'moduleId', 'actionId'])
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
