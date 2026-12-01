<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;
use App\Notifications\ProfileDeletedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

/**
 * Deletes a user account the same way from the web settings page and from the
 * native app. A parent's family stays when another adult can take it over;
 * otherwise the family goes with them.
 */
class AccountDeletionService
{
    public function delete(User $user, ?string $ip = null, ?string $userAgent = null): void
    {
        $userDataForNotification = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'role' => $user->role,
            'family_id' => $user->family_id,
            'timezone' => $user->timezone,
            'last_locale' => $user->last_locale,
        ];
        $deletedAt = now()->toDateTimeString();

        // Clear the remember token first so a logout cannot touch a deleted row.
        $user->forceFill(['remember_token' => null])->save();

        DB::transaction(function () use ($user) {
            $familyId = $user->family_id;
            $isParent = $user->role === 'parent';

            if ($isParent && $familyId) {
                $replacementAdultId = $this->findReplacementAdultId((int) $familyId, (int) $user->id);

                if ($replacementAdultId) {
                    $this->reassignAdultReferences((int) $user->id, $replacementAdultId);
                } else {
                    Family::find($familyId)?->delete();
                }
            }

            // Sanctum tokens are polymorphic and have no foreign key to cascade.
            $user->tokens()->delete();
            $user->delete();
        });

        $adminEmail = config('services.admin_notifications.email');
        if ($adminEmail) {
            try {
                Notification::route('mail', $adminEmail)->notify(
                    new ProfileDeletedNotification(null, [
                        'user_data' => $userDataForNotification,
                        'ip' => $ip,
                        'user_agent' => $userAgent,
                        'deleted_at' => $deletedAt,
                    ])
                );
            } catch (\Throwable $e) {
                Log::warning('Profile deletion notification failed', ['error' => $e->getMessage()]);
            }
        }
    }

    protected function findReplacementAdultId(int $familyId, int $excludeUserId): ?int
    {
        $query = User::query()
            ->from('users')
            ->where('users.family_id', $familyId)
            ->where('users.role', 'parent')
            ->where('users.id', '!=', $excludeUserId);

        if (Schema::hasTable('family_members')) {
            $query->leftJoin('family_members as fm', function ($join) use ($familyId) {
                $join->on('fm.user_id', '=', 'users.id')
                    ->where('fm.family_id', '=', $familyId);
            })
                ->orderByDesc('fm.is_primary');
        }

        return $query
            ->orderBy('users.id')
            ->value('users.id');
    }

    protected function reassignAdultReferences(int $fromUserId, int $toUserId): void
    {
        $updates = [
            ['table' => 'goals', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'goals', 'column' => 'approved_by', 'value' => null],
            ['table' => 'goal_templates', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'goal_grants', 'column' => 'granted_by', 'value' => $toUserId],
            ['table' => 'awards', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'infinity_awards', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'scheduled_goals', 'column' => 'user_id', 'value' => $toUserId],
            ['table' => 'award_redemptions', 'column' => 'approved_by', 'value' => null],
            ['table' => 'submissions', 'column' => 'approved_by', 'value' => null],
            ['table' => 'wallet_transactions', 'column' => 'created_by', 'value' => null],
        ];

        foreach ($updates as $update) {
            $table = $update['table'];
            $column = $update['column'];
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->where($column, $fromUserId)
                ->update([$column => $update['value']]);
        }
    }
}
