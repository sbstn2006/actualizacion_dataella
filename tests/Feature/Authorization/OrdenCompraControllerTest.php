<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\OrdenCompra;
use App\Models\Presupuesto;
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
        $this->createLegacyOrderTables();
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $unassignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);

        $assignedOrder = OrdenCompra::create([
            'idCliente' => $assignedCompany->getKey(),
            'idEstado' => 1,
            'referencia' => 'OC-visible',
            'idUsuario' => $root->getKey(),
        ]);
        OrdenCompra::create([
            'idCliente' => $unassignedCompany->getKey(),
            'idEstado' => 1,
            'referencia' => 'OC-hidden',
            'idUsuario' => $root->getKey(),
        ]);
        $assignedBudget = Presupuesto::create([
            'idEmpresa' => $assignedCompany->getKey(),
            'nombre' => 'Presupuesto visible',
            'total' => 100,
        ]);
        Presupuesto::create([
            'idEmpresa' => $unassignedCompany->getKey(),
            'nombre' => 'Presupuesto oculto',
            'total' => 200,
        ]);

        $this->actingAs($commercial)->get(route('orden-de-compra.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('ordenes.data', 1)
                ->where('ordenes.data.0.id', (int) $assignedOrder->getKey())
                ->has('presupuestos', 1)
                ->where('presupuestos.0.id', (int) $assignedBudget->getKey()));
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
        ])->assertNotFound();
    }

    public function test_commercial_user_cannot_change_status_of_order_for_unassigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $this->createLegacyOrderTables();
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $unassignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);
        $order = OrdenCompra::create([
            'idCliente' => $unassignedCompany->getKey(),
            'idEstado' => 1,
            'idUsuario' => $root->getKey(),
        ]);

        $this->actingAs($commercial)->patch(route('orden-de-compra.status.update', $order), [
            'idEstado' => 2,
        ])->assertNotFound();

        $this->assertDatabaseHas('orden_de_compra', [
            'id' => $order->getKey(),
            'idEstado' => 1,
        ]);
    }

    public function test_root_can_create_order_for_visible_company(): void
    {
        $this->seed(RbacSeeder::class);
        $this->createLegacyOrderTables();
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($root)->post(route('orden-de-compra.store'), [
            'idCliente' => $company->getKey(),
            'referencia' => 'OC-2026-001',
            'observacion' => 'Orden de prueba',
        ])->assertRedirect();

        $this->assertDatabaseHas('orden_de_compra', [
            'idCliente' => $company->getKey(),
            'referencia' => 'OC-2026-001',
            'observacion' => 'Orden de prueba',
            'idEstado' => 1,
            'idUsuario' => $root->getKey(),
        ]);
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

    private function createLegacyOrderTables(): void
    {
        Schema::create('orden_de_compra', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('idCliente');
            $table->text('observacion')->nullable();
            $table->unsignedBigInteger('idEstado')->nullable();
            $table->unsignedBigInteger('idPresupuesto')->nullable();
            $table->string('referencia', 100)->nullable();
            $table->unsignedBigInteger('idUsuario')->nullable();
            $table->string('estadoFacturacion', 10)->nullable();
            $table->string('numeroFacturacion', 50)->nullable();
            $table->timestamp('fechaIns')->nullable();
            $table->timestamp('fechaUpd')->nullable();
        });

        Schema::create('presupuestos', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre')->nullable();
            $table->unsignedBigInteger('idEmpresa')->nullable();
            $table->decimal('total', 14, 2)->nullable();
            $table->dateTime('vigencia')->nullable();
            $table->dateTime('fechaRegistro')->nullable();
            $table->dateTime('fechaActualizacion')->nullable();
        });

        Schema::create('presupuestosgrupos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('idPresupuesto');
        });
    }
}
