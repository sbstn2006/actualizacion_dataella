<?php

namespace Tests\Feature\Http\Middleware;

use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    public function test_unauthenticated_portal_request_resolves_user_active_middleware_and_redirects_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirectToRoute('login');
    }
}
