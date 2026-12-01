<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FirebasePushServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_push_titles_receive_a_lemon_prefix(): void
    {
        $user = User::factory()->create(['role' => 'parent']);

        Log::spy();

        app(FirebasePushService::class)->sendToUser(
            $user,
            'Goal completed',
            'A goal was completed.',
        );

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'FCM skipped: no device tokens'
                && $context['title'] === '🍋 Goal completed');
    }

    public function test_existing_lemon_is_not_duplicated(): void
    {
        $user = User::factory()->create(['role' => 'parent']);

        Log::spy();

        app(FirebasePushService::class)->sendToUser(
            $user,
            '🍋 Weekly family update',
            'Your weekly update is ready.',
        );

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'FCM skipped: no device tokens'
                && $context['title'] === '🍋 Weekly family update');
    }
}
