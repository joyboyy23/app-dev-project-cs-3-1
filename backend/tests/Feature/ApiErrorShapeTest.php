<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiErrorShapeTest extends TestCase
{
    public function test_unknown_api_route_returns_standard_error_json(): void
    {
        $response = $this->getJson('/api/v1/this-route-does-not-exist');

        $response->assertNotFound()
            ->assertJsonStructure([
                'error' => ['code', 'message'],
            ])
            ->assertJsonPath('error.code', 'not_found');
    }
}
