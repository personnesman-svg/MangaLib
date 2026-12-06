<?php
/**
 * Назначение: минимальный интеграционный тест Laravel и API health endpoints.
 * Проверяет, что HTTP entry point, bootstrap и файл routes/api.php подключены.
 */

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_laravel_health_endpoint_returns_success(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_api_health_endpoint_returns_json_status(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }
}
