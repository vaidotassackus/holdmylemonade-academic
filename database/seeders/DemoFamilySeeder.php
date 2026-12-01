<?php

namespace Database\Seeders;

use App\Models\AchievementBadge;
use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\PremiumSubscription;
use App\Models\Streak;
use App\Models\StreakBadge;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\DemoFamily;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoFamilySeeder extends Seeder
{
    /**
     * Demo copy for the locale being seeded. Set in run().
     *
     * @var array<string, mixed>
     */
    private array $copy;

    /**
     * Seed one demo family per interface language, so the public demo speaks the
     * same language as the page the visitor came from.
     */
    public function run(): void
    {
        foreach (DemoFamily::LOCALES as $locale) {
            $this->seedFamily($locale);
        }
    }

    private function seedFamily(string $locale): void
    {
        $this->copy = $this->demoCopy($locale);
        $emails = DemoFamily::emails($locale);

        // Create or update demo family
        $family = Family::updateOrCreate(
            ['name' => DemoFamily::familyName($locale)],
            [
                'default_locale' => $locale,
                'requires_approval' => true,
            ]
        );
        $family->forceFill(['is_demo' => true])->save();

        // Create demo father - primary parent, users can log in as this
        $jason = User::updateOrCreate(
            ['email' => $emails['parent']],
            [
                'name' => $this->copy['father'],
                'password' => Hash::make(\Illuminate\Support\Str::random(64)),
                'role' => 'parent',
                'family_id' => $family->id,
                'onboarding_completed_at' => now(),
            ]
        );

        // Link Jason to family as father (primary)
        FamilyMember::updateOrCreate(
            ['user_id' => $jason->id, 'family_id' => $family->id],
            [
                'role_in_family' => 'father',
                'is_primary' => true,
            ]
        );

        // Create demo mother
        $susan = User::updateOrCreate(
            ['email' => $emails['mother']],
            [
                'name' => $this->copy['mother'],
                'password' => Hash::make(\Illuminate\Support\Str::random(64)),
                'role' => 'parent',
                'family_id' => $family->id,
                'onboarding_completed_at' => now(),
            ]
        );

        // Link Susan to family as mother
        FamilyMember::updateOrCreate(
            ['user_id' => $susan->id, 'family_id' => $family->id],
            [
                'role_in_family' => 'mother',
                'is_primary' => false,
            ]
        );

        // Create demo kid - users can log in as this
        $mike = User::updateOrCreate(
            ['email' => $emails['kid']],
            [
                'name' => $this->copy['kid'],
                'password' => Hash::make(\Illuminate\Support\Str::random(64)),
                'role' => 'kid',
                'family_id' => $family->id,
            ]
        );

        // Link kid to family
        FamilyMember::updateOrCreate(
            ['user_id' => $mike->id, 'family_id' => $family->id],
            [
                'role_in_family' => 'other',
                'is_primary' => false,
            ]
        );

        // Create wallet transactions (history of lemo earned, current balance = 45)
        $this->createWalletTransactions($mike->id, $jason->id);

        // Create goals
        $this->createGoals($family->id, $mike->id, $jason->id);

        // Create awards
        $this->createAwards($family->id, $jason->id, $mike->id);

        // Create streak data (8 days with 7-day badge)
        $this->createStreak($mike->id);

        // Create premium subscription for demo family
        $this->createPremium($family->id);
    }

    /**
     * Demo names, goals and awards for the seeded locale.
     *
     *
     * @return array<string, mixed>
     */
    private function demoCopy(string $locale): array
    {
        $locales = [
            'en' => [
                'locale' => 'en',
                'father' => 'Jason',
                'mother' => 'Susan',
                'kid' => 'Mike',
                'goals' => [
                    'bed' => ['title' => 'Make bed every morning', 'description' => 'Make my bed neatly before breakfast'],
                    'read' => ['title' => 'Read 15 minutes before bed', 'description' => 'Read a book without screens'],
                    'teeth' => ['title' => 'Brush teeth morning and night', 'description' => 'Complete dental hygiene routine'],
                    'homework' => ['title' => 'Finish homework by 7pm', 'description' => 'Complete all homework independently'],
                    'room' => ['title' => 'Clean room this weekend', 'description' => 'Organize desk, make bed, put clothes away'],
                ],
                'awards' => [
                    'baking' => ['title' => 'Pancakes together', 'description' => 'A Saturday morning in the kitchen with mum or dad'],
                    'dinner' => ['title' => 'Choose dinner', 'description' => 'Pick what the family eats for dinner'],
                    'movie' => ['title' => 'Family movie night', 'description' => 'Choose the movie and snacks'],
                    'toy' => ['title' => 'New toy or game', 'description' => 'Pick a new toy up to $15'],
                ],
            ],
            'lt' => [
                'locale' => 'lt',
                'father' => 'Tomas',
                'mother' => 'Rūta',
                'kid' => 'Lukas',
                'goals' => [
                    'bed' => ['title' => 'Pasikloti lovą kiekvieną rytą', 'description' => 'Tvarkingai pasikloti lovą prieš pusryčius'],
                    'read' => ['title' => 'Paskaityti 15 minučių prieš miegą', 'description' => 'Skaityti knygą be ekranų'],
                    'teeth' => ['title' => 'Valytis dantis ryte ir vakare', 'description' => 'Atlikti visą dantų priežiūros rutiną'],
                    'homework' => ['title' => 'Padaryti namų darbus iki 19 val.', 'description' => 'Namų darbus atlikti savarankiškai'],
                    'room' => ['title' => 'Sutvarkyti kambarį savaitgalį', 'description' => 'Susitvarkyti stalą, lovą ir drabužius'],
                ],
                'awards' => [
                    'baking' => ['title' => 'Kepame blynus kartu', 'description' => 'Šeštadienio rytas virtuvėje su mama ar tėčiu'],
                    'dinner' => ['title' => 'Išsirinkti vakarienę', 'description' => 'Pasirinkti, ką šeima valgys vakarienei'],
                    'movie' => ['title' => 'Šeimos filmų vakaras', 'description' => 'Išsirinkti filmą ir užkandžius'],
                    'toy' => ['title' => 'Naujas žaislas ar žaidimas', 'description' => 'Išsirinkti žaislą iki 15 €'],
                ],
            ],
            'de' => [
                'locale' => 'de',
                'father' => 'Stefan',
                'mother' => 'Anja',
                'kid' => 'Jonas',
                'goals' => [
                    'bed' => ['title' => 'Jeden Morgen das Bett machen', 'description' => 'Vor dem Frühstück das Bett ordentlich machen'],
                    'read' => ['title' => '15 Minuten vor dem Schlafen lesen', 'description' => 'Ein Buch ohne Bildschirm lesen'],
                    'teeth' => ['title' => 'Morgens und abends Zähne putzen', 'description' => 'Die ganze Zahnpflege erledigen'],
                    'homework' => ['title' => 'Hausaufgaben bis 19 Uhr fertig', 'description' => 'Alle Hausaufgaben selbstständig machen'],
                    'room' => ['title' => 'Am Wochenende das Zimmer aufräumen', 'description' => 'Schreibtisch, Bett und Kleidung in Ordnung bringen'],
                ],
                'awards' => [
                    'baking' => ['title' => 'Zusammen Pfannkuchen backen', 'description' => 'Ein Samstagmorgen in der Küche mit Mama oder Papa'],
                    'dinner' => ['title' => 'Abendessen aussuchen', 'description' => 'Bestimmen, was die Familie abends isst'],
                    'movie' => ['title' => 'Familien-Filmabend', 'description' => 'Film und Snacks aussuchen'],
                    'toy' => ['title' => 'Neues Spielzeug oder Spiel', 'description' => 'Ein neues Spielzeug bis 15 € aussuchen'],
                ],
            ],
        ];

        return $locales[$locale] ?? $locales[DemoFamily::FALLBACK_LOCALE];
    }

    /**
     * Create demo goals: 2 active, 2 completed, 1 pending approval.
     * All dates are relative to now() so demo stays fresh.
     */
    private function createGoals(int $familyId, int $childId, int $parentId): void
    {
        // Delete existing demo goals
        Goal::where('family_id', $familyId)->delete();

        // Done earlier today. The dashboard counts progress as completed today
        // over (completed today + still open), so one of the two daily goals has
        // to be finished or a visitor always meets a family sitting at 0%.
        Goal::create([
            'family_id' => $familyId,
            'child_id' => $childId,
            'title' => $this->copy['goals']['bed']['title'],
            'description' => $this->copy['goals']['bed']['description'],
            'target_lemo' => 10,
            'progress_lemo' => 10,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $childId,
            'approved_by' => $parentId,
            'created_at' => now()->subDays(4),
            'updated_at' => now()->subHours(3),
            'approved_at' => now()->subDays(2),
            'deadline_at' => now()->addDays(5),
            // Three hours ago, but never before midnight: just after midnight
            // the win would land on yesterday and the demo would show 0%.
            'completed_at' => now()->subHours(3)->max(now()->startOfDay()),
        ]);

        // Still open, so the kid screen shows one win and one thing left to do.
        Goal::create([
            'family_id' => $familyId,
            'child_id' => $childId,
            'title' => $this->copy['goals']['read']['title'],
            'description' => $this->copy['goals']['read']['description'],
            'target_lemo' => 15,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $childId,
            'approved_by' => $parentId,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(1),
            'approved_at' => now()->subDays(1),
            'deadline_at' => now()->addDays(3),
        ]);

        // Completed goals (earned 10+15 = 25 lemos)
        // Brush teeth: created 7 days ago, completed 3 days ago = 4 days to complete
        Goal::create([
            'family_id' => $familyId,
            'child_id' => $childId,
            'title' => $this->copy['goals']['teeth']['title'],
            'description' => $this->copy['goals']['teeth']['description'],
            'target_lemo' => 10,
            'progress_lemo' => 10,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $childId,
            'approved_by' => $parentId,
            'created_at' => now()->subDays(7),
            'updated_at' => now()->subDays(3),
            'approved_at' => now()->subDays(5),
            'completed_at' => now()->subDays(3),
        ]);

        // Homework: created 6 days ago, completed 2 days ago = 4 days to complete
        Goal::create([
            'family_id' => $familyId,
            'child_id' => $childId,
            'title' => $this->copy['goals']['homework']['title'],
            'description' => $this->copy['goals']['homework']['description'],
            'target_lemo' => 15,
            'progress_lemo' => 15,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $childId,
            'approved_by' => $parentId,
            'created_at' => now()->subDays(6),
            'updated_at' => now()->subDays(2),
            'approved_at' => now()->subDays(4),
            'completed_at' => now()->subDays(2),
        ]);

        // Pending approval goal (created yesterday)
        Goal::create([
            'family_id' => $familyId,
            'child_id' => $childId,
            'title' => $this->copy['goals']['room']['title'],
            'description' => $this->copy['goals']['room']['description'],
            'target_lemo' => 20,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $childId,
            'created_at' => now()->subDays(1),
            'updated_at' => now()->subDays(1),
            'deadline_at' => now()->addDays(7),
        ]);
    }

    /**
     * Create demo awards and one pending redemption.
     */
    private function createAwards(int $familyId, int $parentId, int $childId): void
    {
        // Delete existing demo awards and redemptions
        AwardRedemption::where('family_id', $familyId)->delete();
        Award::where('family_id', $familyId)->delete();

        // Award 1: Baking together (15 lemos)
        $bakingTogether = Award::create([
            'family_id' => $familyId,
            'title' => $this->copy['awards']['baking']['title'],
            'description' => $this->copy['awards']['baking']['description'],
            'price_lemo' => 15,
            'created_by' => $parentId,
        ]);

        // Award 2: Choose dinner (25 lemos)
        Award::create([
            'family_id' => $familyId,
            'title' => $this->copy['awards']['dinner']['title'],
            'description' => $this->copy['awards']['dinner']['description'],
            'price_lemo' => 25,
            'created_by' => $parentId,
        ]);

        // Award 3: Movie night (40 lemos)
        Award::create([
            'family_id' => $familyId,
            'title' => $this->copy['awards']['movie']['title'],
            'description' => $this->copy['awards']['movie']['description'],
            'price_lemo' => 40,
            'created_by' => $parentId,
        ]);

        // Award 4: New toy (50 lemos)
        Award::create([
            'family_id' => $familyId,
            'title' => $this->copy['awards']['toy']['title'],
            'description' => $this->copy['awards']['toy']['description'],
            'price_lemo' => 50,
            'created_by' => $parentId,
        ]);

        // Create pending redemption for the cheapest award
        AwardRedemption::create([
            'award_id' => $bakingTogether->id,
            'child_id' => $childId,
            'family_id' => $familyId,
            'status' => 'pending',
        ]);
    }

    /**
     * Create wallet transactions to show lemo earning history.
     */
    private function createWalletTransactions(int $userId, int $parentId): void
    {
        // Delete existing transactions for demo user
        WalletTransaction::where('user_id', $userId)->delete();

        // Welcome bonus from parent (20 lemos, 2 weeks ago)
        WalletTransaction::create([
            'user_id' => $userId,
            'amount' => 20,
            'reason' => 'Welcome bonus',
            'created_by' => $parentId,
            'type' => 'gift',
            'created_at' => now()->subDays(14),
            'updated_at' => now()->subDays(14),
        ]);

        // Goal completed earlier today, so the balance matches the goal that the
        // dashboard now counts towards today's progress.
        WalletTransaction::create([
            'user_id' => $userId,
            'amount' => 10,
            'reason' => 'Goal completed: '.$this->copy['goals']['bed']['title'],
            'created_by' => $userId,
            'type' => 'goal',
            'created_at' => now()->subHours(3),
            'updated_at' => now()->subHours(3),
        ]);

        // Goal completed: Brush teeth (10 lemos, 3 days ago)
        WalletTransaction::create([
            'user_id' => $userId,
            'amount' => 10,
            'reason' => 'Goal completed: Brush teeth morning and night',
            'created_by' => $userId,
            'type' => 'goal',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        // Goal completed: Homework (15 lemos, 2 days ago)
        WalletTransaction::create([
            'user_id' => $userId,
            'amount' => 15,
            'reason' => 'Goal completed: Finish homework by 7pm',
            'created_by' => $userId,
            'type' => 'goal',
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        // Total earned: 20 + 10 + 15 = 45 lemos (matches wallet balance)
    }

    /**
     * Create 8-day streak with 7-day streak badge and achievement badges.
     */
    private function createStreak(int $userId): void
    {
        // Delete existing streak and achievement data
        StreakBadge::where('user_id', $userId)->delete();
        AchievementBadge::where('user_id', $userId)->delete();
        Streak::where('user_id', $userId)->delete();
        DailyCompletion::where('user_id', $userId)->delete();

        // Create current 8-day streak (completed today to keep it active)
        Streak::create([
            'user_id' => $userId,
            'current_streak' => 8,
            'longest_streak' => 8,
            'last_completion_date' => now()->toDateString(),
            'longest_streak_start_date' => now()->subDays(7)->toDateString(),
            'longest_streak_end_date' => now()->toDateString(),
        ]);

        // Create DailyCompletion records for the 8-day streak (today + past 7 days)
        for ($i = 0; $i < 8; $i++) {
            DailyCompletion::create([
                'user_id' => $userId,
                'completion_date' => now()->subDays($i)->toDateString(),
                'goals_completed' => 1,
            ]);
        }

        // Award 7-day streak badge
        StreakBadge::create([
            'user_id' => $userId,
            'badge_type' => 'streak_7',
            'badge_value' => 7,
            'earned_at' => now()->subDay(),
        ]);

        // Award 1-week perfect week achievement badge
        AchievementBadge::create([
            'user_id' => $userId,
            'badge_type' => AchievementBadge::TYPE_PERFECT_WEEK,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now()->subDay(),
        ]);

        // Award lemo earned badge (tier 1 = 100 lemo threshold, but we have 45)
        // Skip this since we haven't earned 100 yet - more realistic

        // Award goals completed badge (first goal)
        AchievementBadge::create([
            'user_id' => $userId,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now()->subDays(3),
        ]);
    }

    /**
     * Create premium subscription for demo family.
     */
    private function createPremium(int $familyId): void
    {
        // Delete existing demo premium subscriptions
        PremiumSubscription::where('family_id', $familyId)->delete();

        // Create active premium subscription
        PremiumSubscription::create([
            'family_id' => $familyId,
            'provider' => 'demo',
            'provider_subscription_id' => 'demo_subscription',
            'plan_name' => 'Demo Premium',
            'status' => 'active',
            'started_at' => now()->subMonth(),
            'ends_at' => now()->addYear(),
        ]);
    }
}
