<?php

namespace Database\Seeders;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\StreakBadge;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * A writable family for developing the native iOS app (holdmylemonade-ios)
 * against a local server. Demo families are read-only and have random
 * passwords, so they cannot exercise the app's write paths.
 *
 *   php artisan db:seed --class=NativeAppDevSeeder
 *
 * Accounts (all share NATIVE_DEV_PASSWORD below):
 *   parent  parent@native.test
 *   kid     ema   (username)
 *   kid     jonas (username)
 *
 * Running it again resets the family to the same starting point.
 */
class NativeAppDevSeeder extends Seeder
{
    /** Local test password for the accounts above. Never used outside a local database. */
    public const NATIVE_DEV_PASSWORD = 'lemonade-native-dev';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('NativeAppDevSeeder is for local development only.');
        }

        $family = Family::updateOrCreate(
            ['name' => 'Native Dev Family'],
            ['default_locale' => 'lt', 'requires_approval' => true],
        );
        $family->forceFill(['is_demo' => false])->save();

        $parent = $this->user('parent@native.test', null, 'Rasa', 'parent', $family->id);
        FamilyMember::updateOrCreate(
            ['user_id' => $parent->id, 'family_id' => $family->id],
            ['role_in_family' => 'mother', 'is_primary' => true],
        );

        $ema = $this->user(null, 'ema', 'Ema', 'kid', $family->id);
        $jonas = $this->user(null, 'jonas', 'Jonas', 'kid', $family->id);

        $this->resetFamilyData($family->id, [$ema->id, $jonas->id]);

        // Ema: 5-day streak that ends yesterday, so finishing a goal today grows it.
        $this->streak($ema->id, 5);
        $this->wallet($ema->id, $parent->id, [[20, 'Welcome bonus', 12], [10, 'Made the bed', 3], [12, 'Read 20 pages', 1]]);
        $this->goals($family->id, $ema->id, $parent->id, [
            ['Make the bed', 5, Goal::STATUS_ACTIVE, 0],
            ['Read 20 pages', 8, Goal::STATUS_ACTIVE, 2],
            ['Pack the school bag', 4, Goal::STATUS_ACTIVE, 1],
            ['Help set the table', 6, Goal::STATUS_ACTIVE, null],
            ['Learn a new song on the piano', 15, Goal::STATUS_PENDING, 7],
            ['Water the plants', 5, Goal::STATUS_COMPLETED, null],
            ['Tidy the desk', 7, Goal::STATUS_COMPLETED, null],
        ]);

        // Jonas: just started.
        $this->wallet($jonas->id, $parent->id, [[18, 'Welcome bonus', 2]]);
        $this->goals($family->id, $jonas->id, $parent->id, [
            ['Brush teeth without reminders', 3, Goal::STATUS_ACTIVE, 0],
            ['Feed the cat', 4, Goal::STATUS_ACTIVE, null],
        ]);

        $awards = collect([
            ['Ice cream trip', '🍦', 30],
            ['Movie night pick', '🎬', 25],
            ['30 min extra screen time', '🎮', 15],
            ['Baking together', '🧁', 40],
            ['New book', '📚', 60],
        ])->map(fn (array $award) => Award::create([
            'family_id' => $family->id,
            'title' => $award[0],
            'image' => $award[1],
            'price_lemo' => $award[2],
            'created_by' => $parent->id,
        ]));

        // Jonas already bought screen time and waits for a parent.
        $bought = $awards[2];
        $bought->forceFill(['consumed_at' => now()])->save();
        WalletTransaction::create([
            'user_id' => $jonas->id,
            'amount' => -$bought->price_lemo,
            'reason' => 'award_redeem',
            'created_by' => $jonas->id,
            'meta' => ['type' => 'award_redeem', 'award_id' => $bought->id],
        ]);
        AwardRedemption::create([
            'award_id' => $bought->id,
            'child_id' => $jonas->id,
            'family_id' => $family->id,
            'status' => 'pending',
            'award_title' => $bought->title,
            'award_price_lemo' => $bought->price_lemo,
            'award_image' => $bought->image,
            'award_created_by' => $parent->id,
        ]);
    }

    private function user(?string $email, ?string $username, string $name, string $role, int $familyId): User
    {
        $user = User::updateOrCreate(
            $email ? ['email' => $email] : ['username' => $username],
            [
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => Hash::make(self::NATIVE_DEV_PASSWORD),
                'role' => $role,
                'family_id' => $familyId,
                'timezone' => 'Europe/Vilnius',
                'last_locale' => 'lt',
                'onboarding_completed_at' => now(),
            ],
        );
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /**
     * @param  list<int>  $kidIds
     */
    private function resetFamilyData(int $familyId, array $kidIds): void
    {
        AwardRedemption::where('family_id', $familyId)->delete();
        Award::where('family_id', $familyId)->delete();
        Goal::where('family_id', $familyId)->delete();
        WalletTransaction::whereIn('user_id', $kidIds)->delete();
        DailyCompletion::whereIn('user_id', $kidIds)->delete();
        Streak::whereIn('user_id', $kidIds)->delete();
        StreakBadge::whereIn('user_id', $kidIds)->delete();
    }

    private function streak(int $kidId, int $days): void
    {
        for ($i = 1; $i <= $days; $i++) {
            DailyCompletion::create([
                'user_id' => $kidId,
                'completion_date' => now('Europe/Vilnius')->subDays($i)->toDateString(),
                'goals_completed' => 1,
            ]);
        }
        Streak::create([
            'user_id' => $kidId,
            'current_streak' => $days,
            'longest_streak' => $days,
            'last_completion_date' => now('Europe/Vilnius')->subDay()->toDateString(),
        ]);
    }

    /**
     * @param  list<array{0:int,1:string,2:int}>  $rows  amount, reason, days ago
     */
    private function wallet(int $kidId, int $parentId, array $rows): void
    {
        foreach ($rows as [$amount, $reason, $daysAgo]) {
            WalletTransaction::create([
                'user_id' => $kidId,
                'amount' => $amount,
                'reason' => $reason,
                'created_by' => $parentId,
                'meta' => ['type' => 'lemo_gift'],
                'created_at' => now()->subDays($daysAgo),
                'updated_at' => now()->subDays($daysAgo),
            ]);
        }
    }

    /**
     * @param  list<array{0:string,1:int,2:string,3:?int}>  $rows  title, lemo, status, deadline in days
     */
    private function goals(int $familyId, int $kidId, int $parentId, array $rows): void
    {
        foreach ($rows as $index => [$title, $lemo, $status, $deadlineDays]) {
            $completed = $status === Goal::STATUS_COMPLETED;
            Goal::create([
                'family_id' => $familyId,
                'child_id' => $kidId,
                'title' => $title,
                'target_lemo' => $lemo,
                'progress_lemo' => $completed ? $lemo : 0,
                'status' => $status,
                'created_by' => $status === Goal::STATUS_PENDING ? $kidId : $parentId,
                'approved_by' => $status === Goal::STATUS_PENDING ? null : $parentId,
                'approved_at' => $status === Goal::STATUS_PENDING ? null : now()->subDays(3),
                'deadline_at' => $deadlineDays === null ? null : now()->addDays($deadlineDays)->toDateString(),
                'completed_at' => $completed ? now()->subDays($index) : null,
                'created_at' => now()->subDays(4)->addMinutes($index),
                'updated_at' => now()->subDays(1),
            ]);
        }
    }
}
