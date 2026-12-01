<?php

namespace App\Console\Commands;

use App\Models\Family;
use Illuminate\Console\Command;

class SyncPremiumStatus extends Command
{
    protected $signature = 'premium:sync-status';

    protected $description = 'Sync family and user premium status based on active subscriptions';

    public function handle(): int
    {
        $this->info('Syncing premium status...');

        $updated = 0;
        Family::with('premiumSubscriptions')->chunkById(200, function ($families) use (&$updated) {
            foreach ($families as $family) {
                $isPremium = $family->hasActivePremium();
                if ((bool) $family->is_premium === $isPremium) {
                    continue;
                }

                $family->update(['is_premium' => $isPremium]);
                $family->users()->update(['is_premium' => $isPremium]);
                $updated++;
            }
        });

        $this->info("Synced {$updated} families.");

        return Command::SUCCESS;
    }
}
