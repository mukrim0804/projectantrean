<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthAndDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_200_with_database_and_redis_checks(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.redis.ok', true)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'checks' => [
                    'database' => ['ok', 'driver', 'latency_ms'],
                    'redis' => ['ok', 'status', 'latency_ms'],
                ],
            ]);
    }

    public function test_health_endpoint_skips_redis_when_neither_cache_nor_queue_uses_redis(): void
    {
        config([
            'cache.default' => 'file',
            'queue.default' => 'sync',
        ]);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.redis.ok', true)
            ->assertJsonPath('checks.redis.status', 'skipped');
    }

    public function test_health_endpoint_returns_503_when_database_check_fails(): void
    {
        config([
            'cache.default' => 'file',
            'queue.default' => 'sync',
        ]);

        DB::partialMock()
            ->shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new RuntimeException('Simulated DB outage'));

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('checks.database.ok', false)
            ->assertJsonPath('checks.redis.status', 'skipped');
    }

    public function test_openapi_json_returns_valid_openapi_3_1_specification(): void
    {
        $response = $this->getJson('/docs/openapi.json');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonStructure([
                'openapi',
                'info' => ['title', 'version', 'description'],
                'servers',
                'paths' => [
                    '/api/health' => ['get'],
                    '/api/booking/state' => ['get'],
                    '/api/booking/store' => ['post'],
                    '/api/booking/{booking}' => ['delete'],
                    '/api/booking/reset' => ['post'],
                ],
                'components' => ['schemas'],
            ]);

        $storeResponses = $response->json('paths./api/booking/store.post.responses');
        $this->assertArrayHasKey('201', $storeResponses);
        $this->assertArrayHasKey('409', $storeResponses);
        $this->assertArrayHasKey('422', $storeResponses);
        $this->assertArrayHasKey('429', $storeResponses);
    }

    public function test_docs_api_ui_returns_200_with_scalar_reference(): void
    {
        $response = $this->get('/docs/api');

        $response->assertOk();
        $response->assertSee('@scalar/api-reference', false);
        $response->assertSee('/docs/openapi.json', false);
    }
}
