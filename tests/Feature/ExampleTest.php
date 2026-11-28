<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Verify the root web route redirects to the static frontend entry path (/app/).
     */
    public function test_the_root_route_redirects_to_static_frontend(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/app/');
    }

    /**
     * Verify the /api/v1/ route prefix is registered and returns JSON.
     */
    public function test_the_api_v1_health_route_is_registered(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
                'version' => 'v1',
            ]);
    }
}
