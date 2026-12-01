<?php

namespace Tests\Feature\Activity;

use App\Models\Family;
use App\Models\FamilyActivityEvent;
use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FamilySettingsActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_changes_are_grouped_by_email_and_push_channel(): void
    {
        [$parent] = $this->createFamily();
        $preferences = User::NOTIFICATION_DEFAULTS;
        $preferences['weekly_summary'] = false;
        $preferences['push_enabled'] = false;

        $this->actingAs($parent)
            ->post('/settings/notifications', ['notifications' => $preferences])
            ->assertRedirect('/settings');

        $events = FamilyActivityEvent::query()
            ->where('family_id', $parent->family_id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame('notifications.email', $events[0]->data['setting']);
        $this->assertSame('updated', $events[0]->data['action']);
        $this->assertSame(1, $events[0]->data['changed_count']);
        $this->assertSame('notifications.push', $events[1]->data['setting']);
        $this->assertSame('disabled', $events[1]->data['action']);

        $this->actingAs($parent)
            ->post('/settings/notifications', ['notifications' => $preferences])
            ->assertRedirect('/settings');

        $this->assertSame(2, FamilyActivityEvent::query()->count());
    }

    public function test_email_unsubscribe_records_both_disabled_channels_without_sensitive_values(): void
    {
        [$parent] = $this->createFamily();
        $url = URL::signedRoute('unsubscribe', ['user' => $parent->id]);

        $this->actingAs($parent)->get($url)->assertRedirect('/');

        $events = FamilyActivityEvent::query()
            ->where('family_id', $parent->family_id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame(
            ['notifications.email', 'notifications.push'],
            $events->pluck('data.setting')->all(),
        );
        $this->assertSame(['disabled', 'disabled'], $events->pluck('data.action')->all());

        foreach ($events as $event) {
            $payload = json_encode($event->data);
            $this->assertStringNotContainsString($parent->email, $payload);
        }
    }

    public function test_family_wide_setting_changes_are_recorded_only_when_values_change(): void
    {
        [$parent, $family] = $this->createFamily(primary: true);

        $this->actingAs($parent)
            ->patchJson('/settings/native-analytics', ['enabled' => false])
            ->assertOk();

        $this->actingAs($parent)
            ->patchJson('/settings/native-analytics', ['enabled' => false])
            ->assertOk();

        $this->actingAs($parent)
            ->post('/settings/streak-bonus', [
                'enabled' => true,
                'type' => 'percent',
                'value' => 15,
            ])
            ->assertRedirect('/premium');

        $events = FamilyActivityEvent::query()
            ->where('family_id', $family->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame('native_analytics', $events[0]->data['setting']);
        $this->assertSame('disabled', $events[0]->data['action']);
        $this->assertSame('streak_bonus', $events[1]->data['setting']);
        $this->assertSame('enabled', $events[1]->data['action']);
        $this->assertSame('percent', $events[1]->data['bonus_type']);
        $this->assertSame(15, $events[1]->data['bonus_value']);
    }

    private function createFamily(bool $primary = false): array
    {
        $family = Family::query()->create(['name' => 'Settings activity family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        if ($primary) {
            FamilyMember::query()->create([
                'family_id' => $family->id,
                'user_id' => $parent->id,
                'role_in_family' => 'guardian',
                'is_primary' => true,
            ]);
        }

        return [$parent, $family];
    }
}
