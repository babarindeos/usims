<?php

namespace Tests\Feature\Core;

use Tests\TestCase;

class OperationsTest extends TestCase
{
    public function test_health_endpoints_and_security_headers(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok'])
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $this->getJson('/api/v1/system/health')->assertUnauthorized();
        $this->actingAs($this->userWith(['users.view']))->getJson('/api/v1/system/health')->assertForbidden();
        $checks = collect($this->actingAs($this->userWith(['settings.manage']))->getJson('/api/v1/system/health')->assertOk()->json('data.checks'))->keyBy('name');
        $this->assertSame('ok', $checks['Database']['status']);
        $this->assertSame('warn', $checks['Integrations']['status'], 'Moodle and SSO are not configured in tests');
    }
}
