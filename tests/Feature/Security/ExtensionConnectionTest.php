<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExtensionConnectionTest extends TestCase
{
    use RefreshDatabase;

    public static function cacheStores(): array
    {
        return [['array'], ['database']];
    }

    private function start(): string
    {
        $response = $this->postJson('/api/v1/extension/connect/init')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        return $response->json('state');
    }

    #[DataProvider('cacheStores')]
    public function test_an_approved_connection_only_issues_one_token_and_cannot_be_reapproved(string $store): void
    {
        config(['cache.default' => $store]);
        $state = $this->start();
        $user = User::factory()->create(['role' => 'parent']);
        $this->actingAs($user)->post('/extension/connect/approve', ['state' => $state])->assertRedirect();
        $first = $this->getJson('/api/v1/extension/connect/poll?state='.$state)->assertOk()->assertJsonPath('status', 'approved');
        $this->assertNotEmpty($first->json('token'));
        $this->assertStringContainsString('no-store', $first->headers->get('Cache-Control'));
        $this->post('/extension/connect/approve', ['state' => $state])->assertRedirect();
        $this->getJson('/api/v1/extension/connect/poll?state='.$state)->assertStatus(409)->assertJsonPath('status', 'consumed');
        $this->assertSame(1, $user->tokens()->count());
    }

    #[DataProvider('cacheStores')]
    public function test_a_poll_cannot_issue_a_token_while_another_request_owns_the_lock(string $store): void
    {
        config(['cache.default' => $store]);
        $state = $this->start();
        $user = User::factory()->create(['role' => 'parent']);
        $this->actingAs($user)->post('/extension/connect/approve', ['state' => $state]);
        $lock = Cache::lock('extension_connect:'.$state.':lock', 30);
        $this->assertTrue($lock->get());
        try {
            $this->getJson('/api/v1/extension/connect/poll?state='.$state)->assertOk()->assertJsonPath('status', 'pending')->assertJsonMissingPath('token');
            $this->assertSame(0, $user->tokens()->count());
        } finally {
            $lock->release();
        }
        $this->getJson('/api/v1/extension/connect/poll?state='.$state)->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSame(1, $user->tokens()->count());
    }

    #[DataProvider('cacheStores')]
    public function test_approval_cannot_race_or_replace_an_already_approved_identity(string $store): void
    {
        config(['cache.default' => $store]);
        $state = $this->start();
        $user = User::factory()->create(['role' => 'parent']);
        $lock = Cache::lock('extension_connect:'.$state.':lock', 30);
        $this->assertTrue($lock->get());
        try {
            $this->actingAs($user)->post('/extension/connect/approve', ['state' => $state])->assertRedirect();
            $this->assertSame('pending', Cache::get('extension_connect:'.$state)['status']);
        } finally {
            $lock->release();
        }
        $this->post('/extension/connect/approve', ['state' => $state]);
        $this->post('/logout');
        $other = User::factory()->create(['role' => 'parent']);
        $this->actingAs($other)->post('/extension/connect/approve', ['state' => $state]);
        $this->assertSame($user->id, Cache::get('extension_connect:'.$state)['user_id']);
        $this->getJson('/api/v1/extension/connect/poll?state='.$state)->assertOk()->assertJsonPath('user.id', $user->id);
    }
}
