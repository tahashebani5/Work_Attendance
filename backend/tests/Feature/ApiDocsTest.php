<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_docs_are_for_admins_only(): void
    {
        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/swagger')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/docs/api.json')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/docs/api')->assertOk();
        $this->actingAs($admin)->get('/docs/swagger')->assertOk()->assertSee('swagger-ui', false);

        $doc = $this->actingAs($admin)->get('/docs/api.json')->assertOk()->json();
        $this->assertArrayHasKey('/requests', $doc['paths']);
        $this->assertArrayHasKey('/attendance/check-in', $doc['paths']);
        $this->assertSame([['token' => [], 'device' => []]], $doc['security']);
        $this->assertSame([], $doc['paths']['/auth/login']['post']['security']);
    }
}
