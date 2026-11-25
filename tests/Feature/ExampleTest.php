<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Verifica que la aplicación responde correctamente.
     * Con autenticación real, el portal redirige a /login para invitados.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $user = User::factory()->active()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertStatus(200);
    }
}
