<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\ContractEventAction;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\CompanyGroup;
use App\Models\Contract;
use App\Models\ContractModuleItem;
use App\Models\ContractPeriod;
use App\Models\ContractPeriodEvent;
use App\Models\ContractPeriodSuspension;
use App\Models\ContractProductItem;
use App\Models\ContractProductItemEvent;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Contracts\ContractManagementService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ContractManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_creates_a_contract_period_and_audit_event(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();

        $response = $this->actingAs($root)->post(route('admin.companies.contracts.store', $company->getKey()), [
            'name' => 'Acuerdo anual',
            'reference' => 'OC-2026-001',
            'starts_at' => '2026-01-01T10:00:00',
            'ends_at' => '2027-01-01T10:00:00',
            'status' => 'active',
            'reason' => 'Contrato firmado',
        ]);
        $contract = Contract::query()->sole();
        $period = ContractPeriod::query()->sole();
        $event = ContractPeriodEvent::query()->sole();

        $response->assertRedirect(route('admin.contracts.show', $contract->getKey()));
        $this->assertSame((int) $company->getKey(), (int) $contract->company_id);
        $this->assertSame('OC-2026-001', $contract->reference);
        $this->assertSame($root->getKey(), $period->created_by_user_id);
        $this->assertSame('active', $period->status->value);
        $this->assertSame($root->getKey(), $event->actor_user_id);
        $this->assertSame(ContractEventAction::Created, $event->action);
        $this->assertSame('Contrato firmado', $event->reason);
    }

    public function test_period_rejects_non_increasing_dates_and_overlapping_renewals(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();

        $this->actingAs($root)->postJson(route('admin.companies.contracts.store', $company->getKey()), [
            'name' => 'Período inválido',
            'starts_at' => '2026-03-02 12:00:00',
            'ends_at' => '2026-03-02 12:00:00',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_at');

        $contract = $this->createContract(
            $root,
            $company,
            '2026-01-01T10:00:00',
            '2026-02-01T10:00:00',
        );
        $this->actingAs($root)->postJson(route('admin.contracts.renew', $contract->getKey()), [
            'starts_at' => '2026-01-31T10:00:00',
            'ends_at' => '2026-03-01T10:00:00',
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $this->assertDatabaseCount('contract_periods', 1);
    }

    public function test_coverage_respects_inclusive_starts_and_exclusive_ends(): void
    {
        $this->travelTo('2026-01-14 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $currentModule = Module::factory()->create();
        $futureModule = Module::factory()->create();
        $endedModule = Module::factory()->create();
        $ended = $this->createContract($root, $company, '2026-01-14T12:00:00', '2026-01-15T12:00:00');
        $this->addDirectModule($root, $ended, $endedModule);

        $this->travelTo('2026-01-15 12:00:00');
        $current = $this->createContract($root, $company, '2026-01-15T12:00:00', '2026-01-16T12:00:00');
        $future = $this->createContract($root, $company, '2026-01-15T12:00:01', '2026-01-17T12:00:00');
        $this->addDirectModule($root, $current, $currentModule);
        $this->addDirectModule($root, $future, $futureModule);

        $this->actingAs($root)->get(route('admin.contracts.show', $current->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('contract.periods.0.status', 'active')
            ->where('coverage.0.code', $currentModule->code)
            ->has('coverage', 1));
        $this->actingAs($root)->get(route('admin.contracts.show', $future->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('contract.periods.0.status', 'scheduled')
            ->has('coverage', 1));
        $this->actingAs($root)->get(route('admin.contracts.show', $ended->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('contract.periods.0.status', 'expired')
            ->has('coverage', 1));
    }

    public function test_renewal_preserves_old_period_and_creates_a_new_one(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-01T10:00:00', '2026-02-01T10:00:00');
        $original = $contract->periods()->sole();

        $this->actingAs($root)->post(route('admin.contracts.renew', $contract->getKey()), [
            'starts_at' => '2026-02-01T10:00:00',
            'ends_at' => '2026-03-01T10:00:00',
            'reason' => 'Renovación acordada',
        ])->assertRedirect();

        $this->assertDatabaseCount('contract_periods', 2);
        $this->assertDatabaseHas('contract_periods', [
            'id' => $original->getKey(),
            'starts_at' => '2026-01-01 10:00:00',
            'ends_at' => '2026-02-01 10:00:00',
        ]);
        $this->assertDatabaseHas('contract_period_events', [
            'contract_id' => $contract->getKey(),
            'action' => ContractEventAction::Renewed->value,
            'reason' => 'Renovación acordada',
        ]);
    }

    public function test_product_modules_are_snapshotted_when_a_line_is_added(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $product = Product::factory()->create();
        $purchased = Module::factory()->create(['code' => 'snapshot-original']);
        $addedLater = Module::factory()->create(['code' => 'snapshot-later']);
        $product->modules()->attach($purchased);
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $this->addProduct($root, $contract, $product);
        $product->modules()->detach($purchased);
        $product->modules()->attach($addedLater);

        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('coverage.0.code', 'snapshot-original')
            ->has('coverage', 1));
        $this->assertDatabaseHas('contract_product_module_snapshots', ['module_id' => $purchased->getKey()]);
        $this->assertDatabaseMissing('contract_product_module_snapshots', ['module_id' => $addedLater->getKey()]);
    }

    public function test_product_line_requires_a_supported_currency_and_persists_the_selected_currency(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $product = Product::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $period = $contract->periods()->firstOrFail();
        $url = route('admin.contracts.products.store', [
            'contractId' => $contract->getKey(),
            'periodId' => $period->getKey(),
        ]);

        $this->actingAs($root)->postJson($url, [
            'product_id' => $product->getKey(),
            'quantity' => 1,
            'unit_price' => '125.50',
            'currency' => 'ZZZ',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.currency.0', 'Selecciona una moneda válida de la lista.');

        $this->actingAs($root)->post($url, [
            'product_id' => $product->getKey(),
            'quantity' => 1,
            'unit_price' => '125.50',
            'currency' => 'COP',
        ])->assertRedirect();

        $this->assertDatabaseHas('contract_product_items', [
            'contract_period_id' => $period->getKey(),
            'product_id' => $product->getKey(),
            'unit_price' => '125.50',
            'currency' => 'COP',
        ]);

        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'currencies',
                fn ($currencies): bool => $currencies->contains('COP'),
            ));
    }

    public function test_product_and_direct_sources_are_deduplicated_with_all_sources_visible(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $productOne = Product::factory()->create();
        $productTwo = Product::factory()->create();
        $productOne->modules()->attach($module);
        $productTwo->modules()->attach($module);
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $this->addProduct($root, $contract, $productOne);
        $this->addProduct($root, $contract, $productTwo);
        $this->addDirectModule($root, $contract, $module);

        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('coverage.0.code', $module->code)
            ->has('coverage', 1)
            ->has('coverage.0.sources', 3));
    }

    public function test_cancelling_a_product_keeps_direct_coverage_and_records_reason(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $product = Product::factory()->create();
        $product->modules()->attach($module);
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $productItem = $this->addProduct($root, $contract, $product);
        $directItem = $this->addDirectModule($root, $contract, $module);

        $this->actingAs($root)->patch(route('admin.contracts.products.cancel', [
            'contractId' => $contract->getKey(),
            'periodId' => $productItem->contract_period_id,
            'itemId' => $productItem->getKey(),
        ]), ['reason' => 'Producto cancelado'])->assertRedirect();

        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertInertia(fn ($page) => $page
                ->where('coverage.0.sources.0.type', 'direct')
                ->has('coverage.0.sources', 1));
        $this->assertModelExists($directItem);
        $this->assertDatabaseHas('contract_product_item_events', [
            'contract_product_item_id' => $productItem->getKey(),
            'actor_user_id' => $root->getKey(),
            'action' => ContractEventAction::Cancelled->value,
            'reason' => 'Producto cancelado',
        ]);
        $this->assertDatabaseHas('contract_periods', [
            'id' => $productItem->contract_period_id,
            'status' => 'active',
        ]);
    }

    public function test_cancelling_the_last_direct_module_source_removes_coverage_and_keeps_history(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $item = $this->addDirectModule($root, $contract, $module);

        $this->actingAs($root)->patch(route('admin.contracts.modules.cancel', [
            'contractId' => $contract->getKey(),
            'periodId' => $item->contract_period_id,
            'itemId' => $item->getKey(),
        ]), ['reason' => 'Fin de contratación directa'])->assertRedirect();

        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertInertia(fn ($page) => $page->missing('coverage.0'));
        $this->assertModelExists($item);
        $this->assertDatabaseHas('contract_module_item_events', [
            'contract_module_item_id' => $item->getKey(),
            'action' => ContractEventAction::Cancelled->value,
            'reason' => 'Fin de contratación directa',
        ]);
    }

    public function test_suspending_and_resuming_a_period_changes_coverage_and_preserves_history(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $item = $this->addDirectModule($root, $contract, $module);
        $periodId = $item->contract_period_id;

        $this->actingAs($root)->patch(route('admin.contracts.periods.suspend', [$contract->getKey(), $periodId]), [
            'reason' => 'Pausa temporal',
        ])->assertRedirect();
        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertInertia(fn ($page) => $page->missing('coverage.0'));

        $this->actingAs($root)->patch(route('admin.contracts.periods.resume', [$contract->getKey(), $periodId]), [
            'reason' => 'Servicio restablecido',
        ])->assertRedirect();
        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertInertia(fn ($page) => $page->where('coverage.0.code', $module->code)->has('coverage', 1));

        $this->assertNotNull(ContractPeriodSuspension::query()->sole()->resumed_at);
        $this->assertDatabaseHas('contract_period_events', [
            'contract_period_id' => $periodId,
            'actor_user_id' => $root->getKey(),
            'action' => ContractEventAction::Suspended->value,
            'reason' => 'Pausa temporal',
        ]);
        $this->assertDatabaseHas('contract_period_events', [
            'contract_period_id' => $periodId,
            'action' => ContractEventAction::Resumed->value,
            'reason' => 'Servicio restablecido',
        ]);
    }

    public function test_root_and_scoped_administrator_can_manage_but_commercial_is_read_only_and_limited(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create();
        $outsideCompany = Company::factory()->create();
        $this->grant($administrator, $assignedCompany, CompanyAccessScope::ClientAdministration, $root);
        $this->grant($commercial, $assignedCompany, CompanyAccessScope::Commercial, $root);
        $contract = $this->createContract(
            $administrator,
            $assignedCompany,
            now()->toIso8601String(),
            now()->addYear()->toIso8601String(),
        );

        $this->actingAs($commercial)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertOk()->assertInertia(fn ($page) => $page->where('canManage', false));
        $this->actingAs($commercial)->postJson(route('admin.companies.contracts.store', $assignedCompany->getKey()), [
            'name' => 'No autorizado',
            'starts_at' => now()->toIso8601String(),
            'ends_at' => now()->addYear()->toIso8601String(),
            'status' => 'active',
        ])->assertForbidden();
        $this->actingAs($administrator)->getJson(route('admin.companies.contracts.index', $outsideCompany->getKey()))
            ->assertNotFound();
        $this->actingAs($commercial)->getJson(route('admin.companies.contracts.index', $outsideCompany->getKey()))
            ->assertNotFound();
        $this->actingAs($commercial)->postJson(route('admin.companies.access-grants.store', $assignedCompany->getKey()), [
            'user_id' => $commercial->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->toIso8601String(),
            'reason' => 'Autoconcesión',
        ])->assertForbidden();
    }

    public function test_company_group_membership_does_not_grant_contract_visibility(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $scopedCompany = Company::factory()->create();
        $groupOnlyCompany = Company::factory()->create();
        $group = CompanyGroup::factory()->create();
        $group->companies()->attach([$scopedCompany->getKey(), $groupOnlyCompany->getKey()]);
        $this->grant($administrator, $scopedCompany, CompanyAccessScope::ClientAdministration, $root);

        $this->actingAs($administrator)->getJson(
            route('admin.companies.contracts.index', $groupOnlyCompany->getKey()),
        )->assertNotFound();
    }

    #[DataProvider('rolesWithoutContractReadAccess')]
    public function test_company_and_operational_roles_cannot_access_contract_routes(RoleCode $roleCode): void
    {
        $this->seed(RbacSeeder::class);
        $actor = $this->userWithRole($roleCode);
        $company = Company::factory()->create();

        $this->actingAs($actor)->getJson(route('admin.companies.contracts.index', $company->getKey()))
            ->assertForbidden();
    }

    public static function rolesWithoutContractReadAccess(): array
    {
        return [
            'company administrator' => [RoleCode::CompanyAdministrator],
            'operational user' => [RoleCode::OperationalUser],
        ];
    }

    public function test_inactive_accounts_and_roles_cannot_access_contract_routes(): void
    {
        $this->seed(RbacSeeder::class);
        $company = Company::factory()->create();
        $inactiveUser = $this->userWithRole(RoleCode::Root, active: false);
        $inactiveRoleUser = $this->userWithRole(RoleCode::Root);
        $inactiveRoleUser->role->update(['status' => 'inactive']);

        $this->actingAs($inactiveUser)->getJson(route('admin.companies.contracts.index', $company->getKey()))
            ->assertRedirectToRoute('login');
        $this->actingAs($inactiveRoleUser)->getJson(route('admin.companies.contracts.index', $company->getKey()))
            ->assertForbidden();
    }

    public function test_duplicate_reference_and_inactive_company_are_rejected(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $this->createContract(
            $root,
            $company,
            now()->toIso8601String(),
            now()->addYear()->toIso8601String(),
            'active',
            'REF-001',
        );

        $this->actingAs($root)->postJson(route('admin.companies.contracts.store', $company->getKey()), [
            'name' => 'Duplicado',
            'reference' => 'REF-001',
            'starts_at' => now()->toIso8601String(),
            'ends_at' => now()->addYear()->toIso8601String(),
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('reference');

        $inactiveCompany = Company::factory()->create(['status' => 'inactive']);
        $this->actingAs($root)->postJson(route('admin.companies.contracts.store', $inactiveCompany->getKey()), [
            'name' => 'Empresa inactiva',
            'starts_at' => now()->toIso8601String(),
            'ends_at' => now()->addYear()->toIso8601String(),
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('company');

        $this->assertDatabaseCount('contracts', 1);
    }

    public function test_contracting_a_module_does_not_create_individual_assignments(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $user = $this->userWithRole(RoleCode::OperationalUser);
        $roleId = $user->role_id;
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');

        $this->addDirectModule($root, $contract, $module);

        $this->assertSame($roleId, $user->refresh()->role_id);
        $this->assertDatabaseCount('user_module_assignments', 0);
        $this->assertDatabaseCount('contract_module_items', 1);
    }

    public function test_renewal_does_not_copy_cancelled_sources_or_create_user_assignments(): void
    {
        $this->travelTo('2026-01-01 10:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-01T10:00:00', '2026-02-01T10:00:00');
        $item = $this->addDirectModule($root, $contract, $module);
        $this->actingAs($root)->patch(route('admin.contracts.modules.cancel', [
            'contractId' => $contract->getKey(),
            'periodId' => $item->contract_period_id,
            'itemId' => $item->getKey(),
        ]), ['reason' => 'No renovar este módulo'])->assertRedirect();

        $this->actingAs($root)->post(route('admin.contracts.renew', $contract->getKey()), [
            'starts_at' => '2026-02-01T10:00:00',
            'ends_at' => '2026-03-01T10:00:00',
        ])->assertRedirect();

        $this->assertDatabaseCount('contract_module_items', 1);
        $this->assertDatabaseCount('contract_periods', 2);
        $this->assertDatabaseCount('user_module_assignments', 0);
    }

    public function test_audit_failure_rolls_back_contract_period_and_product_line_writes(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        ContractPeriodEvent::creating(static function (ContractPeriodEvent $event): never {
            throw new RuntimeException('Simulated contract audit failure.');
        });

        try {
            app(ContractManagementService::class)->createContract($root, (int) $company->getKey(), [
                'name' => 'Audit failure',
                'starts_at' => now()->toIso8601String(),
                'ends_at' => now()->addYear()->toIso8601String(),
                'status' => 'active',
            ]);
            $this->fail('The audit exception should escape the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated contract audit failure.', $exception->getMessage());
        } finally {
            ContractPeriodEvent::flushEventListeners();
        }

        $this->assertDatabaseCount('contracts', 0);
        $this->assertDatabaseCount('contract_periods', 0);
        $this->assertDatabaseCount('contract_period_events', 0);

        $contract = $this->createContract(
            $root,
            $company,
            now()->toIso8601String(),
            now()->addYear()->toIso8601String(),
        );
        $product = Product::factory()->create();
        $product->modules()->attach(Module::factory()->create());
        ContractProductItemEvent::creating(static function (ContractProductItemEvent $event): never {
            throw new RuntimeException('Simulated product audit failure.');
        });

        try {
            app(ContractManagementService::class)->addProduct(
                $root,
                (int) $contract->getKey(),
                (int) $contract->periods()->sole()->getKey(),
                ['product_id' => (int) $product->getKey(), 'quantity' => 1],
            );
            $this->fail('The product audit exception should escape the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated product audit failure.', $exception->getMessage());
        } finally {
            ContractProductItemEvent::flushEventListeners();
        }

        $this->assertDatabaseCount('contract_product_items', 0);
        $this->assertDatabaseCount('contract_product_module_snapshots', 0);
        $this->assertDatabaseCount('contract_product_item_events', 0);
    }

    public function test_contract_audit_events_cannot_be_updated_or_deleted_through_eloquent(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $this->createContract(
            $root,
            $company,
            now()->toIso8601String(),
            now()->addYear()->toIso8601String(),
            'active',
            null,
            'Original reason',
        );
        $event = ContractPeriodEvent::query()->sole();

        try {
            $event->update(['reason' => 'Tampered']);
            $this->fail('An individual update to an audit event must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        try {
            ContractPeriodEvent::query()->whereKey($event->getKey())->delete();
            $this->fail('A mass delete of audit events must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Audit records are immutable.', $exception->getMessage());
        }

        $this->assertModelExists($event);
        $this->assertSame('Original reason', $event->refresh()->reason);
    }

    public function test_cancellation_requires_a_reason_and_does_not_change_coverage_when_rejected(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $module = Module::factory()->create();
        $contract = $this->createContract($root, $company, '2026-01-15T12:00:00', '2027-01-15T12:00:00');
        $item = $this->addDirectModule($root, $contract, $module);

        $this->actingAs($root)->patchJson(route('admin.contracts.modules.cancel', [
            'contractId' => $contract->getKey(),
            'periodId' => $item->contract_period_id,
            'itemId' => $item->getKey(),
        ]), [])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertDatabaseCount('contract_module_item_events', 1);
        $this->actingAs($root)->get(route('admin.contracts.show', $contract->getKey()))
            ->assertInertia(fn ($page) => $page->where('coverage.0.code', $module->code));
    }

    private function createContract(
        User $actor,
        Company $company,
        string $startsAt,
        string $endsAt,
        string $status = 'active',
        ?string $reference = null,
        ?string $reason = null,
    ): Contract {
        $payload = [
            'name' => 'Contrato de prueba',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $status,
        ];

        if ($reference !== null) {
            $payload['reference'] = $reference;
        }

        if ($reason !== null) {
            $payload['reason'] = $reason;
        }

        $this->actingAs($actor)
            ->post(route('admin.companies.contracts.store', $company->getKey()), $payload)
            ->assertRedirect();

        return Contract::query()->where('company_id', $company->getKey())->latest('id')->firstOrFail();
    }

    private function addProduct(User $actor, Contract $contract, Product $product): ContractProductItem
    {
        $period = $contract->periods()->orderByDesc('id')->firstOrFail();
        $this->actingAs($actor)->post(route('admin.contracts.products.store', [
            'contractId' => $contract->getKey(),
            'periodId' => $period->getKey(),
        ]), ['product_id' => $product->getKey(), 'quantity' => 1])->assertRedirect();

        return ContractProductItem::query()->where('contract_period_id', $period->getKey())->latest('id')->firstOrFail();
    }

    private function addDirectModule(User $actor, Contract $contract, Module $module): ContractModuleItem
    {
        $period = $contract->periods()->orderByDesc('id')->firstOrFail();
        $this->actingAs($actor)->post(route('admin.contracts.modules.store', [
            'contractId' => $contract->getKey(),
            'periodId' => $period->getKey(),
        ]), ['module_id' => $module->getKey()])->assertRedirect();

        return ContractModuleItem::query()->where('contract_period_id', $period->getKey())->latest('id')->firstOrFail();
    }

    private function userWithRole(
        RoleCode $roleCode,
        IdentityType $identityType = IdentityType::DataellaEmployee,
        bool $active = true,
    ): User {
        $user = User::factory()->active()->create(['identity_type' => $identityType->value]);

        if (! $active) {
            $user->idEstado = User::INACTIVE_STATE_ID;
        }

        $user->role()->associate(Role::query()->where('code', $roleCode->value)->firstOrFail());
        $user->save();

        return $user;
    }

    private function grant(
        User $target,
        Company $company,
        CompanyAccessScope $scope,
        User $assigner,
    ): DataellaCompanyAccessGrant {
        return DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => $scope->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $assigner->getKey(),
            'revoked_at' => null,
        ]);
    }
}
