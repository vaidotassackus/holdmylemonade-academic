<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class EnableWeeklyChallengeNotifications extends Command
{
    protected $signature = 'notifications:enable-weekly-challenges';

    protected $description = 'Enable weekly challenge completion emails for all users';

    public function handle(): int
    {
        $users = User::all(['id', 'notification_prefs']);
        $updated = 0;

        foreach ($users as $user) {
            $prefs = $user->notification_prefs ?? [];
            if (($prefs['weekly_challenge_rewarded'] ?? null) !== true) {
                $prefs['weekly_challenge_rewarded'] = true;
                $user->update(['notification_prefs' => $prefs]);
                $updated++;
            }
        }

        $this->info("✅ Weekly challenge notifications enabled: {$updated}");

        return self::SUCCESS;
    }
}
