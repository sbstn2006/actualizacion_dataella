<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_without_catalog_permission_cannot_access_catalog_endpoints(): void
    {
        $this->seed(RbacSeeder::class);
        $role = Role::query()->where('code', RoleCode::OperationalUser->value)->firstOrFail();
        $user = User::factory()->active()->create();
        $user->role()->associate($role);
        $user->save();

        $this->actingAs($user)
            ->getJson(route('catalogo.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->postJson(route('catalogo.store'), ['grupoES' => 'No autorizado'])
            ->assertForbidden();

        $this->actingAs($user)
            ->putJson(route('catalogo.update', 1), ['grupoES' => 'No autorizado'])
            ->assertForbidden();
    }

    public function test_catalog_creation_requires_a_spanish_name(): void
    {
        $this->seed(RbacSeeder::class);
        $role = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $user = User::factory()->active()->create();
        $user->role()->associate($role);
        $user->save();

        $this->actingAs($user)
            ->postJson(route('catalogo.store'), ['grupoEN' => 'Product'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('grupoES');
    }
}
