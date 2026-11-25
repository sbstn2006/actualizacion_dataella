<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\CompanyGroup;
use App\Models\Module;
use App\Models\Product;
use App\Models\Role;
use App\Models\SystemPermission;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthorizationFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_product_instances_remain_company_scoped_inside_a_group(): void
    {
        $companyGroup = CompanyGroup::factory()->create();
        $firstCompany = Company::factory()->create();
        $secondCompany = Company::factory()->create();
        $companyGroup->companies()->attach([$firstCompany->id, $secondCompany->id]);
        $product = Product::factory()->create();
        $firstCompany->companyProducts()->create([
            'product_id' => $product->id,
            'custom_name' => 'First company instance',
        ]);

        $this->assertModelExists($firstCompany);
        $this->assertModelExists($secondCompany);
        $this->assertSame(2, $companyGroup->companies()->count());
        $this->assertSame(1, $firstCompany->companyProducts()->count());
        $this->assertSame(0, $secondCompany->companyProducts()->count());
        $this->assertFalse($secondCompany->products()->whereKey($product->id)->exists());
    }

    public function test_role_and_system_permission_have_a_many_to_many_relationship(): void
    {
        $role = Role::factory()->create();
        $permission = SystemPermission::factory()->create();
        $role->systemPermissions()->attach($permission);

        $this->assertTrue($role->systemPermissions()->whereKey($permission->id)->exists());
        $this->assertTrue($permission->roles()->whereKey($role->id)->exists());
    }

    public function test_catalog_item_and_product_have_a_many_to_many_relationship(): void
    {
        $catalogItem = CatalogItem::factory()->create();
        $product = Product::factory()->create();
        $catalogItem->products()->attach($product);

        $this->assertTrue($catalogItem->products()->whereKey($product->id)->exists());
        $this->assertTrue($product->catalogItems()->whereKey($catalogItem->id)->exists());
    }

    public function test_product_and_module_have_a_many_to_many_relationship(): void
    {
        $product = Product::factory()->create();
        $module = Module::factory()->create();
        $product->modules()->attach($module);

        $this->assertTrue($product->modules()->whereKey($module->id)->exists());
        $this->assertTrue($module->products()->whereKey($product->id)->exists());
    }

    public function test_module_actions_belong_to_their_module(): void
    {
        $module = Module::factory()->create();
        $action = $module->actions()->create([
            'name' => 'View',
            'code' => 'view',
        ]);

        $this->assertModelExists($action);
        $this->assertTrue($module->actions()->whereKey($action->id)->exists());
        $this->assertTrue($action->module()->whereKey($module->id)->exists());
    }

    public function test_company_group_membership_cannot_be_duplicated(): void
    {
        $company = Company::factory()->create();
        $companyGroup = CompanyGroup::factory()->create();
        $companyGroup->companies()->attach($company);

        $this->expectException(QueryException::class);

        $companyGroup->companies()->attach($company);
    }

    public function test_role_permission_assignment_cannot_be_duplicated(): void
    {
        $role = Role::factory()->create();
        $permission = SystemPermission::factory()->create();
        $role->systemPermissions()->attach($permission);

        $this->expectException(QueryException::class);

        $role->systemPermissions()->attach($permission);
    }

    public function test_catalog_item_product_relationship_cannot_be_duplicated(): void
    {
        $catalogItem = CatalogItem::factory()->create();
        $product = Product::factory()->create();
        $catalogItem->products()->attach($product);

        $this->expectException(QueryException::class);

        $catalogItem->products()->attach($product);
    }

    public function test_product_module_relationship_cannot_be_duplicated(): void
    {
        $product = Product::factory()->create();
        $module = Module::factory()->create();
        $product->modules()->attach($module);

        $this->expectException(QueryException::class);

        $product->modules()->attach($module);
    }

    public function test_new_relationships_reject_missing_foreign_records(): void
    {
        $company = Company::factory()->create();
        $companyGroup = CompanyGroup::factory()->create();
        $role = Role::factory()->create();
        $permission = SystemPermission::factory()->create();
        $catalogItem = CatalogItem::factory()->create();
        $product = Product::factory()->create();
        $module = Module::factory()->create();

        $invalidRelations = [
            ['company_group_members', ['company_id' => PHP_INT_MAX, 'company_group_id' => $companyGroup->id]],
            ['company_group_members', ['company_id' => $company->id, 'company_group_id' => PHP_INT_MAX]],
            ['role_system_permissions', ['role_id' => PHP_INT_MAX, 'system_permission_id' => $permission->id]],
            ['role_system_permissions', ['role_id' => $role->id, 'system_permission_id' => PHP_INT_MAX]],
            ['catalog_item_products', ['catalog_item_id' => PHP_INT_MAX, 'product_id' => $product->id]],
            ['catalog_item_products', ['catalog_item_id' => $catalogItem->id, 'product_id' => PHP_INT_MAX]],
            ['company_products', ['company_id' => PHP_INT_MAX, 'product_id' => $product->id]],
            ['company_products', ['company_id' => $company->id, 'product_id' => PHP_INT_MAX]],
            ['product_modules', ['product_id' => PHP_INT_MAX, 'module_id' => $module->id]],
            ['product_modules', ['product_id' => $product->id, 'module_id' => PHP_INT_MAX]],
            ['module_actions', [
                'module_id' => PHP_INT_MAX,
                'name' => 'Invalid action',
                'code' => 'invalid-action',
            ]],
        ];

        foreach ($invalidRelations as [$table, $attributes]) {
            try {
                DB::table($table)->insert($attributes);
            } catch (QueryException) {
                $this->assertDatabaseMissing($table, $attributes);

                continue;
            }

            $this->fail("The [{$table}] table accepted a missing foreign record.");
        }
    }

    public function test_company_product_instances_prevent_company_deletion(): void
    {
        $company = Company::factory()->create();
        $product = Product::factory()->create();
        $company->companyProducts()->create([
            'product_id' => $product->id,
            'custom_name' => 'Configured product',
        ]);

        $this->expectException(QueryException::class);

        $company->delete();
    }

    public function test_status_cast_rejects_unsupported_values(): void
    {
        $company = Company::factory()->make();

        $this->expectException(\ValueError::class);

        $company->status = 'suspended';
    }
}
