<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Presupuesto;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrdenCompraControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_administrator_cannot_access_purchase_orders(): void
    {
        $this->seed(RbacSeeder::class);
        $actor = $this->userWithRole(RoleCode::CompanyAdministrator, IdentityType::CompanyEmployee);

        $this->actingAs($actor)->get(route('orden-de-compra.index'))->assertForbidden();
        $this->actingAs($actor)->post(route('orden-de-compra.store'), [])->assertForbidden();
    }

    public function test_commercial_user_sees_only_orders_and_budgets_for_assigned_companies(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $unassignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);

        $assignedOrder = PurchaseOrder::factory()->create([
            'company_id' => $assignedCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
            'reference' => 'OC-visible',
        ]);
        PurchaseOrderItem::factory()->for($assignedOrder)->create([
            'product' => 'Detalle visible',
        ]);
        PurchaseOrder::factory()->create([
            'company_id' => $unassignedCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
            'reference' => 'OC-hidden',
        ]);

        $this->actingAs($commercial)->get(route('orden-de-compra.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('ordenes.data', 1)
                ->where('ordenes.data.0.id', (int) $assignedOrder->getKey())
                ->where('ordenes.data.0.items.0.product', 'Detalle visible')
                ->where('presupuestos', []));
    }

    public function test_commercial_user_cannot_create_order_for_unassigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $unassignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);

        $this->actingAs($commercial)->post(route('orden-de-compra.store'), [
            'idCliente' => $unassignedCompany->getKey(),
            'referencia' => 'OC-no-autorizada',
            'rows' => [
                [
                    'producto' => 'Servicio',
                    'valor' => 100,
                    'estado' => 'Activo',
                ],
            ],
        ])->assertNotFound();
    }

    public function test_commercial_user_cannot_change_status_of_order_for_unassigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $unassignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);
        $order = PurchaseOrder::factory()->create([
            'company_id' => $unassignedCompany->getKey(),
            'status_id' => 1,
            'created_by_user_id' => $root->getKey(),
        ]);

        $this->actingAs($commercial)->patch(route('orden-de-compra.status.update', $order), [
            'idEstado' => 2,
        ])->assertNotFound();

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->getKey(),
            'status_id' => 1,
        ]);
    }

    public function test_root_can_create_order_for_visible_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($root)->post(route('orden-de-compra.store'), [
            'idCliente' => $company->getKey(),
            'referencia' => 'OC-2026-001',
            'observacion' => 'Orden de prueba',
            'rows' => [
                [
                    'producto' => 'Asesoría',
                    'valor' => 1250.5,
                    'fecha_inicio' => '2026-12-01',
                    'fecha_fin' => '2026-12-31',
                    'estado' => 'Activo',
                    'observacion' => 'Primer periodo',
                ],
                [
                    'producto' => 'Soporte',
                    'valor' => 500,
                    'estado' => 'Pendiente',
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', [
            'company_id' => $company->getKey(),
            'reference' => 'OC-2026-001',
            'observation' => 'Orden de prueba',
            'status_id' => 1,
            'created_by_user_id' => $root->getKey(),
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'product' => 'Asesoría',
            'amount' => 1250.5,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'status' => 'Activo',
            'observation' => 'Primer periodo',
            'sort_order' => 0,
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'product' => 'Soporte',
            'amount' => 500,
            'status' => 'Pendiente',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseCount('purchase_order_items', 2);
    }

    public function test_order_requires_at_least_one_named_line_item(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($root)->postJson(route('orden-de-compra.store'), [
            'idCliente' => $company->getKey(),
            'rows' => [
                [
                    'valor' => 100,
                    'estado' => 'Activo',
                ],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('rows.0.producto');

        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('purchase_order_items', 0);
    }

    public function test_visible_legacy_budget_can_be_associated_with_an_order(): void
    {
        $this->seed(RbacSeeder::class);
        $this->createLegacyBudgetTables();
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);
        $budget = Presupuesto::create([
            'idEmpresa' => $company->getKey(),
            'nombre' => 'Presupuesto existente',
            'total' => 100,
        ]);

        $this->actingAs($root)->post(route('orden-de-compra.store'), [
            'idCliente' => $company->getKey(),
            'idPresupuesto' => $budget->getKey(),
            'rows' => [
                [
                    'producto' => 'Servicio asociado',
                    'valor' => 100,
                    'estado' => 'Activo',
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', [
            'company_id' => $company->getKey(),
            'legacy_budget_id' => $budget->getKey(),
        ]);
    }

    public function test_legacy_budget_from_another_company_is_rejected(): void
    {
        $this->seed(RbacSeeder::class);
        $this->createLegacyBudgetTables();
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);
        $otherCompany = Company::factory()->create(['commercial_status' => 'client']);
        $otherCompanyBudget = Presupuesto::create([
            'idEmpresa' => $otherCompany->getKey(),
            'nombre' => 'Presupuesto de otra empresa',
        ]);

        $this->actingAs($root)->postJson(route('orden-de-compra.store'), [
            'idCliente' => $company->getKey(),
            'idPresupuesto' => $otherCompanyBudget->getKey(),
            'rows' => [
                [
                    'producto' => 'Servicio',
                    'estado' => 'Activo',
                ],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('idPresupuesto');

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    private function userWithRole(
        RoleCode $roleCode,
        IdentityType $identityType = IdentityType::DataellaEmployee,
    ): User {
        $user = User::factory()->active()->create([
            'identity_type' => $identityType->value,
        ]);
        $user->role()->associate(Role::query()->where('code', $roleCode->value)->firstOrFail());
        $user->save();

        return $user;
    }

    private function grantCommercialScope(User $commercial, Company $company, User $assigner): void
    {
        DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $commercial->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $assigner->getKey(),
            'revoked_at' => null,
        ]);
    }

    private function createLegacyBudgetTables(): void
    {
        Schema::create('presupuestos', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre')->nullable();
            $table->unsignedBigInteger('idEmpresa')->nullable();
            $table->decimal('total', 15, 2)->nullable();
            $table->dateTime('vigencia')->nullable();
            $table->dateTime('fechaRegistro')->nullable();
            $table->dateTime('fechaActualizacion')->nullable();
        });

        Schema::create('presupuestosgrupos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('idPresupuesto');
            $table->unsignedBigInteger('idGrupo')->nullable();
            $table->string('observacion_edit', 250)->nullable();
            $table->decimal('valor_total', 15, 2)->nullable();
            $table->decimal('valor_unitario', 15, 2)->nullable();
        });
    }
}
