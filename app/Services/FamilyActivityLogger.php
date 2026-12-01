<?php

namespace App\Services;

use App\Models\FamilyActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class FamilyActivityLogger
{
    public function recordSettingChange(
        User $actor,
        string $setting,
        string $action,
        array $data = [],
    ): void {
        if (! $actor->family_id) {
            return;
        }

        try {
            FamilyActivityEvent::query()->create([
                'family_id' => $actor->family_id,
                'actor_id' => $actor->id,
                'type' => 'setting_changed',
                'data' => [
                    'setting' => $setting,
                    'action' => $action,
                    ...$data,
                ],
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('family_activity_event.failed', [
                'family_id' => $actor->family_id,
                'actor_id' => $actor->id,
                'type' => 'setting_changed',
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function recordNotificationChanges(User $actor, ?array $before, array $after): void
    {
        $before = $this->normalizeNotificationPreferences($before);
        $after = $this->normalizeNotificationPreferences($after);

        $channels = [
            'email' => array_values(array_filter(
                array_keys(User::NOTIFICATION_DEFAULTS),
                fn (string $key): bool => ! str_starts_with($key, 'push_'),
            )),
            'push' => array_values(array_filter(
                array_keys(User::NOTIFICATION_DEFAULTS),
                fn (string $key): bool => str_starts_with($key, 'push_'),
            )),
        ];

        foreach ($channels as $channel => $keys) {
            $changedKeys = array_values(array_filter(
                $keys,
                fn (string $key): bool => $before[$key] !== $after[$key],
            ));

            if ($changedKeys === []) {
                continue;
            }

            $beforeEnabled = $this->channelEnabled($channel, $keys, $before);
            $afterEnabled = $this->channelEnabled($channel, $keys, $after);
            $action = match (true) {
                $beforeEnabled && ! $afterEnabled => 'disabled',
                ! $beforeEnabled && $afterEnabled => 'enabled',
                default => 'updated',
            };

            $this->recordSettingChange($actor, "notifications.{$channel}", $action, [
                'changed_count' => count($changedKeys),
            ]);
        }
    }

    private function normalizeNotificationPreferences(?array $preferences): array
    {
        $preferences ??= [];
        $normalized = [];

        foreach (User::NOTIFICATION_DEFAULTS as $key => $default) {
            $normalized[$key] = array_key_exists($key, $preferences)
                ? (bool) $preferences[$key]
                : (bool) $default;
        }

        return $normalized;
    }

    private function channelEnabled(string $channel, array $keys, array $preferences): bool
    {
        if ($channel === 'push' && ! $preferences['push_enabled']) {
            return false;
        }

        $preferenceKeys = $channel === 'push'
            ? array_values(array_diff($keys, ['push_enabled']))
            : $keys;

        foreach ($preferenceKeys as $key) {
            if ($preferences[$key]) {
                return true;
            }
        }

        return false;
    }
}
