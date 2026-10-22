<?php

namespace Tests\Feature;

use Tests\TestCase;

class PortalViewTest extends TestCase
{
    /**
     * Test that the portal home route responds successfully with Inertia.
     */
    public function test_portal_home_screen_can_be_rendered(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Dataella');
    }

    /**
     * Test that the portal login route responds successfully with Inertia.
     */
    public function test_portal_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Dataella');
    }

    /**
     * Test that specific module routes can be accessed.
     */
    public function test_specific_module_routes_can_be_rendered(): void
    {
        $response = $this->get('/modulo/proyectos-dataella');

        $response->assertStatus(200);

        $queryResponse = $this->get('/?modulo=kanban');
        $queryResponse->assertStatus(200);
    }
}
