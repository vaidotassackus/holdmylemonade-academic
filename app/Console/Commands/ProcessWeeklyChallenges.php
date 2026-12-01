<?php

namespace App\Console\Commands;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WeeklyChallenge;
use App\Notifications\WeeklyChallengeRewardedNotification;
use App\Services\WalletService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ProcessWeeklyChallenges extends Command
{
    protected $signature = 'weekly-challenges:process {family_id?}';

    protected $description = 'Reward weekly challenges automatically when all are completed';

    private const TEMPLATES = [
        'team_sprint' => [
            'title' => 'Team Sprint',
            'target' => 12,
        ],
        'weekly_streak' => [
            'title' => 'Weekly streak',
            'target' => 7,
        ],
        'weekend_boost' => [
            'title' => 'Weekend Boost',
            'target' => 8,
        ],
    ];

    public function handle(WalletService $wallets): int
    {
        $familyId = $this->argument('family_id');
        $weekStart = Carbon::now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SUNDAY)->endOfDay();

        $families = Family::query()
            ->when($familyId, fn ($q) => $q->where('id', (int) $familyId))
            ->whereHas('premiumSubscriptions', fn ($q) => $q->active())
            ->get();

        $rewarded = 0;

        foreach ($families as $family) {
            $kids = User::where('family_id', $family->id)
                ->where('role', 'kid')
                ->get(['id']);
            if ($kids->isEmpty()) {
                continue;
            }

            $primaryId = $family->primaryMember?->user_id;
            $challenges = $this->ensureWeekChallenges($family->id, $primaryId, $weekStart, $weekEnd);

            if ($challenges->every(fn (WeeklyChallenge $challenge) => ! empty($challenge->rewarded_at))) {
                continue;
            }

            $allComplete = $challenges->every(function (WeeklyChallenge $challenge) {
                $type = $challenge->type === 'early_bird' ? 'weekly_streak' : $challenge->type;
                $progress = $this->countProgress($challenge->family_id, $type, $challenge->start_date, $challenge->end_date);
                $target = $type === 'weekly_streak' ? 7 : $challenge->target_count;

                return $progress >= $target;
            });

            if (! $allComplete) {
                continue;
            }

            $rewardPerKid = (int) ($challenges->first()?->reward_per_kid ?? 10);

            DB::transaction(function () use ($kids, $challenges, $wallets, $rewardPerKid) {
                foreach ($kids as $kid) {
                    $wallets->credit(
                        $kid->id,
                        $rewardPerKid,
                        'weekly_challenge',
                        null
                    );
                }

                foreach ($challenges as $challenge) {
                    $challenge->status = 'completed';
                    $challenge->completed_at = $challenge->completed_at ?? now();
                    $challenge->reward_per_kid = $rewardPerKid;
                    $challenge->rewarded_at = now();
                    $challenge->save();
                }
            });

            $recipients = User::where('family_id', $family->id)->get();

            $emailRecipients = $recipients
                ->whereNotNull('email')
                ->filter(fn (User $user) => $user->notificationEnabled('weekly_challenge_rewarded'));

            Notification::send($emailRecipients, new WeeklyChallengeRewardedNotification(
                $weekStart->toDateString(),
                $weekEnd->toDateString(),
                $rewardPerKid
            ));

            $pushRecipients = $recipients->filter(function (User $user) {
                return $user->notificationEnabled('push_enabled');
            });

            foreach ($pushRecipients as $user) {
                app(\App\Services\FirebasePushService::class)
                    ->sendWeeklyChallengeRewarded(
                        $user,
                        $weekStart->toDateString().' - '.$weekEnd->toDateString(),
                        $rewardPerKid
                    );
            }

            $rewarded++;
        }

        $this->info("✅ Weekly challenges rewarded: {$rewarded}");

        return self::SUCCESS;
    }

    private function countProgress(int $familyId, string $type, $startDate, $endDate): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($type === 'weekly_streak') {
            $kids = User::where('family_id', $familyId)
                ->where('role', 'kid')
                ->get(['id']);
            if ($kids->isEmpty()) {
                return 0;
            }
            $progressEnd = Carbon::today()->min($end);
            $completions = DailyCompletion::whereIn('user_id', $kids->pluck('id'))
                ->whereBetween('completion_date', [$start->toDateString(), $progressEnd->toDateString()])
                ->get(['user_id', 'completion_date']);

            $dayMap = [];
            foreach ($completions as $row) {
                $dayKey = Carbon::parse($row->completion_date)->toDateString();
                $dayMap[$dayKey] ??= [];
                $dayMap[$dayKey][$row->user_id] = true;
            }

            $qualifiedDays = 0;
            $cursor = $start->copy();
            while ($cursor->lte($progressEnd)) {
                $dayKey = $cursor->toDateString();
                $completed = $dayMap[$dayKey] ?? [];
                if (count($completed) === $kids->count()) {
                    $qualifiedDays++;
                }
                $cursor->addDay();
            }

            return $qualifiedDays;
        }

        $goals = Goal::forFamily($familyId)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$start, $end])
            ->get(['completed_at']);

        if ($type === 'weekend_boost') {
            $goals = $goals->filter(fn ($goal) => $goal->completed_at
                && in_array($goal->completed_at->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true)
            );
        }

        return $goals->count();
    }

    private function ensureWeekChallenges(int $familyId, ?int $userId, Carbon $weekStart, Carbon $weekEnd)
    {
        $existing = WeeklyChallenge::where('family_id', $familyId)
            ->whereDate('start_date', $weekStart->toDateString())
            ->get()
            ->keyBy('type');

        if ($existing->has('early_bird') && ! $existing->has('weekly_streak')) {
            $legacy = $existing->get('early_bird');
            $legacy->type = 'weekly_streak';
            $legacy->title = self::TEMPLATES['weekly_streak']['title'];
            $legacy->target_count = 7;
            $legacy->save();
            $existing->forget('early_bird');
            $existing->put('weekly_streak', $legacy);
        }

        foreach (self::TEMPLATES as $type => $template) {
            if ($existing->has($type)) {
                continue;
            }
            $existing->put($type, WeeklyChallenge::create([
                'family_id' => $familyId,
                'created_by' => $userId,
                'type' => $type,
                'title' => $template['title'],
                'target_count' => $template['target'],
                'reward_per_kid' => 10,
                'start_date' => $weekStart->toDateString(),
                'end_date' => $weekEnd->toDateString(),
                'status' => 'active',
            ]));
        }

        $order = collect(array_keys(self::TEMPLATES));

        return $order->map(fn ($type) => $existing->get($type))->filter()->values();
    }
}
