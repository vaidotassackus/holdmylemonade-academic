<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\User;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebasePushService
{
    /** Push types the native iOS app can answer from the notification itself. */
    public const IOS_ACTION_CATEGORIES = [
        'goal_proposed' => 'GOAL_PROPOSED',
        'reward_redeemed' => 'REWARD_REDEEMED',
    ];

    /** From this version on the Android app is native and draws its own notifications. */
    public const NATIVE_ANDROID_VERSION = '2.0.0';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * Translate a key using the user's preferred locale.
     */
    protected function transForUser(User $user, string $key, array $replace = []): string
    {
        $locale = $user->last_locale ?? app()->getLocale();

        return __($key, $replace, $locale);
    }

    /**
     * Pick the plural form for a count in the user's locale.
     *
     * Lithuanian needs three forms (1 dalykas, 2 dalykai, 10 dalykų), so a plain
     * replace would produce wrong grammar for anything over nine.
     */
    protected function choiceForUser(User $user, string $key, int $count, array $replace = []): string
    {
        $locale = $user->last_locale ?? app()->getLocale();

        return trans_choice($key, $count, $replace + ['count' => $count], $locale);
    }

    public function sendWeeklySummary(User $user, bool $hasActivity, ?array $nextBestAction = null): void
    {
        [$title, $body, $url] = $this->resolveWeeklySummaryPush($user, $hasActivity, $nextBestAction);

        $this->sendToUser($user, $title, $body, [
            'type' => 'weekly_summary',
            'url' => $url,
        ]);
    }

    private function resolveWeeklySummaryPush(User $user, bool $hasActivity, ?array $nextBestAction): array
    {
        if ($nextBestAction && ! empty($nextBestAction['type'])) {
            $type = (string) $nextBestAction['type'];

            $bucket = match ($type) {
                'review_pending_redemption' => 'pending_redemption',
                'review_pending_suggestion' => 'pending_suggestion',
                'review_pending_goal' => 'pending_goal',
                'create_easy_goal' => 'create_easy_goal',
                'create_small_reward' => 'create_small_reward',
                'redeem_first_reward' => 'redeem_first_reward',
                default => null,
            };

            if ($bucket) {
                [$title, $body] = $this->pickWeeklySummaryPushVariant($user, $bucket);

                return [
                    $title,
                    $body,
                    (string) ($nextBestAction['href'] ?? '/app'),
                ];
            }
        }

        $bucket = $hasActivity ? 'active' : 'inactive';
        [$title, $body] = $this->pickWeeklySummaryPushVariant($user, $bucket);

        return [
            $title,
            $body,
            '/app',
        ];
    }

    private function pickWeeklySummaryPushVariant(User $user, string $bucket): array
    {
        $locale = $user->last_locale ?? app()->getLocale();
        $variants = __('mail.weekly_summary_push.'.$bucket.'_variants', [], $locale);

        if (is_array($variants) && ! empty($variants)) {
            $variant = Arr::random($variants);

            if (is_array($variant) && isset($variant['title'], $variant['body'])) {
                return [(string) $variant['title'], (string) $variant['body']];
            }
        }

        return [
            $this->transForUser($user, 'mail.weekly_summary_push.'.$bucket.'_title'),
            $this->transForUser($user, 'mail.weekly_summary_push.'.$bucket.'_body'),
        ];
    }

    public function sendWeeklyChallengeRewarded(User $user, string $range, int $rewardPerKid): void
    {
        $title = $this->transForUser($user, 'mail.weekly_challenge_rewarded_push.title');
        $body = $this->transForUser($user, 'mail.weekly_challenge_rewarded_push.body', [
            'range' => $range,
            'lemo' => $rewardPerKid,
        ]);

        $this->sendToUser($user, $title, $body, [
            'type' => 'weekly_challenge_rewarded',
            'url' => '/challenges',
        ]);
    }

    public function sendGoalProposed(User $parent, \App\Models\Goal $goal, User $child): void
    {
        $title = $this->transForUser($parent, 'mail.goal_proposed_push.title');
        $body = $this->transForUser($parent, 'mail.goal_proposed_push.body', [
            'child' => $child->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'goal_proposed',
            'screen' => 'family_goals',
            'tab' => 'pending',
            'goal_id' => (string) $goal->id,
            'child_id' => (string) $child->id,
            'url' => '/family-goals?tab=pending&goal='.$goal->id,
        ]);
    }

    public function sendGoalCompleted(User $parent, \App\Models\Goal $goal, User $child): void
    {
        $title = $this->transForUser($parent, 'mail.goal_completed_push.title');
        $body = $this->transForUser($parent, 'mail.goal_completed_push.body', [
            'child' => $child->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'goal_completed',
            'screen' => 'family_goals',
            'tab' => 'completed',
            'goal_id' => (string) $goal->id,
            'child_id' => (string) $child->id,
            'url' => '/family-goals?tab=completed&goal='.$goal->id,
        ]);
    }

    public function sendGoalApproved(User $child, \App\Models\Goal $goal, User $parent): void
    {
        $title = $this->transForUser($child, 'mail.goal_approved_push.title');
        $body = $this->transForUser($child, 'mail.goal_approved_push.body', [
            'parent' => $parent->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($child, $title, $body, [
            'type' => 'goal_approved',
            'screen' => 'goals',
            'tab' => 'active',
            'goal_id' => (string) $goal->id,
            'parent_id' => (string) $parent->id,
            'url' => '/goals?tab=active&goal='.$goal->id,
        ]);
    }

    public function sendGoalPraise(User $child, User $parent, \App\Models\Goal $goal): void
    {
        $title = $this->transForUser($child, 'mail.goal_praised_push.title');
        $body = $this->transForUser($child, 'mail.goal_praised_push.body', [
            'parent' => $parent->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($child, $title, $body, [
            'type' => 'goal_praised',
            'screen' => 'dashboard',
            'goal_id' => (string) $goal->id,
            'parent_id' => (string) $parent->id,
            'url' => '/app',
        ]);
    }

    public function sendGoalCreatedForKid(User $child, \App\Models\Goal $goal, User $parent): void
    {
        $title = $this->transForUser($child, 'mail.goal_created_push.title');
        $body = $this->transForUser($child, 'mail.goal_created_push.body', [
            'parent' => $parent->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($child, $title, $body, [
            'type' => 'goal_created',
            'screen' => 'goals',
            'tab' => 'active',
            'goal_id' => (string) $goal->id,
            'parent_id' => (string) $parent->id,
            'url' => '/goals?tab=active&goal='.$goal->id,
        ]);
    }

    public function sendGoalDeadlineReminderToKid(User $kid, \App\Models\Goal $goal): void
    {
        $title = $this->transForUser($kid, 'mail.goal_deadline_reminder_kid_push.title');
        $body = $this->transForUser($kid, 'mail.goal_deadline_reminder_kid_push.body', [
            'title' => $goal->title,
        ]);

        $this->sendToUser($kid, $title, $body, [
            'type' => 'goal_deadline_reminder',
            'screen' => 'goals',
            'tab' => 'active',
            'goal_id' => (string) $goal->id,
            'url' => '/goals?tab=active&goal='.$goal->id,
        ]);
    }

    public function sendGoalDeadlineReminderToParent(User $parent, \App\Models\Goal $goal, User $child): void
    {
        $title = $this->transForUser($parent, 'mail.goal_deadline_reminder_parent_push.title');
        $body = $this->transForUser($parent, 'mail.goal_deadline_reminder_parent_push.body', [
            'child' => $child->name,
            'title' => $goal->title,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'goal_deadline_reminder',
            'screen' => 'family_goals',
            'tab' => 'active',
            'goal_id' => (string) $goal->id,
            'child_id' => (string) $child->id,
            'url' => '/family-goals?tab=active&goal='.$goal->id,
        ]);
    }

    public function sendRewardRedeemedToParent(User $parent, \App\Models\AwardRedemption $redemption, User $child): void
    {
        $title = $this->transForUser($parent, 'mail.reward_redeemed_push.title');
        $body = $this->transForUser($parent, 'mail.reward_redeemed_push.body', [
            'child' => $child->name,
            'title' => $redemption->award_title ?? $redemption->award?->title ?? '',
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'reward_redeemed',
            'screen' => 'awards',
            'tab' => 'pending',
            'redemption_id' => (string) $redemption->id,
            'child_id' => (string) $child->id,
            'url' => '/awards-manage?tab=pending',
        ]);
    }

    public function sendAwardSuggestedToParent(User $parent, \App\Models\AwardSuggestion $suggestion, User $child): void
    {
        $title = $this->transForUser($parent, 'mail.award_suggested_push.title');
        $body = $this->transForUser($parent, 'mail.award_suggested_push.body', [
            'child' => $child->name,
            'title' => $suggestion->title,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'award_suggested',
            'screen' => 'awards',
            'tab' => 'suggestions',
            'suggestion_id' => (string) $suggestion->id,
            'child_id' => (string) $child->id,
            'url' => '/awards-manage?tab=suggestions',
        ]);
    }

    public function sendStreakReminder(User $kid, int $currentStreak): void
    {
        $title = $this->transForUser($kid, 'mail.streak_reminder_push.title');
        $body = $this->transForUser($kid, 'mail.streak_reminder_push.body', [
            'streak' => $currentStreak,
        ]);

        $this->sendToUser($kid, $title, $body, [
            'type' => 'streak_reminder',
            'screen' => 'goals',
            'tab' => 'active',
            'url' => '/goals',
        ]);
    }

    /**
     * Seconds between 1970 and 2001. ActivityKit reads the dates inside a
     * Live Activity's attributes with JSONDecoder's default strategy, which
     * counts from 2001; APNs' own fields (timestamp, stale-date,
     * dismissal-date) count from 1970.
     */
    private const APPLE_REFERENCE_DATE = 978307200;

    /**
     * Puts the streak countdown on the kid's lock screen (the native iOS
     * app's Live Activity), on every phone that gave us a start token.
     * Returns how many phones were asked.
     */
    public function startStreakActivity(User $kid, int $currentStreak, \Carbon\CarbonInterface $endsAt): int
    {
        // A phone where the app already put the countdown up itself has
        // reported that activity: a second one would only double it.
        $onAndroid = $this->startStreakCountdownOnAndroid($kid, $currentStreak, $endsAt);

        $devices = $kid->deviceTokens()
            ->whereNotNull('streak_activity_start_token')
            ->whereDoesntHave('liveActivityTokens', fn ($query) => $query
                ->where('activity', \App\Models\LiveActivityToken::ACTIVITY_STREAK)
                ->whereNull('subject_user_id'))
            ->get(['token', 'streak_activity_start_token']);

        if ($devices->isEmpty()) {
            return $onAndroid;
        }

        $aps = $this->streakActivityStart($currentStreak, $endsAt, [], [
            'title' => $this->withLemon($this->transForUser($kid, 'mail.streak_activity_push.title', [
                'streak' => $currentStreak,
            ])),
            'body' => $this->transForUser($kid, 'mail.streak_activity_push.body'),
        ]);

        $sent = $onAndroid;
        foreach ($devices as $device) {
            if ($this->sendLiveActivity($device->token, $device->streak_activity_start_token, $aps)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The kid's countdown on a parent's lock screen too: most kids have no
     * phone of their own, and it is the parent who can still say "one goal
     * before bed". It names the kid, and a parent of two gets one each.
     * Returns how many of the parent's phones were asked.
     */
    public function startStreakActivityForParent(User $parent, User $kid, int $currentStreak, \Carbon\CarbonInterface $endsAt): int
    {
        $kidName = $this->firstName($kid);

        $onAndroid = $this->sendDataToNativeAndroid($parent, [
            'type' => 'streak_countdown',
            'event' => 'start',
            'streak' => $currentStreak,
            'ends_at' => $endsAt->timestamp,
            'kid_id' => $kid->id,
            'kid_name' => $kidName,
            'url' => '/family-goals?tab=active',
        ]);

        if ($onAndroid > 0) {
            Cache::put($this->androidCountdownKey($kid, $parent), true, $endsAt);
        }

        // A phone that already shows this kid's countdown (the app put it
        // up itself) is not asked for a second one.
        $devices = $parent->deviceTokens()
            ->whereNotNull('streak_activity_start_token')
            ->whereDoesntHave('liveActivityTokens', fn ($query) => $query
                ->where('activity', \App\Models\LiveActivityToken::ACTIVITY_STREAK)
                ->where('subject_user_id', $kid->id))
            ->get(['token', 'streak_activity_start_token']);

        if ($devices->isEmpty()) {
            return $onAndroid;
        }

        $aps = $this->streakActivityStart($currentStreak, $endsAt, ['kidId' => $kid->id, 'kidName' => $kidName], [
            'title' => $this->withLemon($this->transForUser($parent, 'mail.streak_risk_parent_push.title')),
            'body' => $this->transForUser($parent, 'mail.streak_risk_parent_push.body', [
                'child' => $kid->name,
                'streak' => $currentStreak,
            ]),
        ]);

        $sent = $onAndroid;
        foreach ($devices as $device) {
            if ($this->sendLiveActivity($device->token, $device->streak_activity_start_token, $aps)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The push that puts a streak countdown on a lock screen.
     *
     * @param  array<string, mixed>  $whose  nothing on the kid's own phone, the kid's id and name on a parent's
     * @param  array{title: string, body: string}  $alert
     * @return array<string, mixed>
     */
    private function streakActivityStart(int $currentStreak, \Carbon\CarbonInterface $endsAt, array $whose, array $alert): array
    {
        return [
            'timestamp' => now()->timestamp,
            'event' => 'start',
            'content-state' => ['streak' => $currentStreak, 'isSaved' => false],
            'attributes-type' => 'StreakActivityAttributes',
            'attributes' => ['endsAt' => $endsAt->timestamp - self::APPLE_REFERENCE_DATE] + $whose,
            'stale-date' => $endsAt->timestamp,
            // iOS 18 and later: hand out a token for this activity, so the
            // server can also end it.
            'input-push-token' => 1,
            'alert' => $alert,
        ];
    }

    private function firstName(User $user): string
    {
        $name = trim((string) $user->name);

        return \Illuminate\Support\Str::before($name, ' ') ?: $name;
    }

    /**
     * The same countdown on the kid's Android phones (the native app, v2):
     * an ongoing notification the app puts up when this message arrives,
     * and takes down when the end message does. The app has the words.
     */
    private function startStreakCountdownOnAndroid(User $kid, int $currentStreak, \Carbon\CarbonInterface $endsAt): int
    {
        $sent = $this->sendDataToNativeAndroid($kid, [
            'type' => 'streak_countdown',
            'event' => 'start',
            'streak' => $currentStreak,
            'ends_at' => $endsAt->timestamp,
            'url' => '/goals',
        ]);

        if ($sent > 0) {
            Cache::put($this->androidCountdownKey($kid), true, $endsAt);
        }

        return $sent;
    }

    /**
     * Ends the countdown on Android when the server started one today, or
     * when the app may have put one up itself (it does in the last four
     * hours of the kid's day). After midnight nothing is needed: the
     * notification takes itself down.
     */
    private function endStreakCountdownOnAndroid(User $kid, int $currentStreak, bool $saved): int
    {
        $startedHere = (bool) Cache::pull($this->androidCountdownKey($kid));
        $mayBeUp = now($kid->preferredTimezone())->hour >= 20;
        if (! $saved || (! $startedHere && ! $mayBeUp)) {
            return 0;
        }

        return $this->sendDataToNativeAndroid($kid, [
            'type' => 'streak_countdown',
            'event' => 'end',
            'streak' => $currentStreak,
            'saved' => 1,
        ]);
    }

    /**
     * The same end on the parents' Android phones that show this kid's
     * countdown.
     */
    private function endStreakCountdownOnParentsAndroid(User $kid, int $currentStreak, bool $saved): int
    {
        $mayBeUp = now($kid->preferredTimezone())->hour >= 20;
        $sent = 0;

        $parents = User::query()
            ->where('family_id', $kid->family_id)
            ->where('role', 'parent')
            ->whereHas('deviceTokens', fn ($query) => $query->where('platform', 'android'))
            ->get();

        foreach ($parents as $parent) {
            $startedHere = (bool) Cache::pull($this->androidCountdownKey($kid, $parent));
            if (! $saved || (! $startedHere && ! $mayBeUp)) {
                continue;
            }

            $sent += $this->sendDataToNativeAndroid($parent, [
                'type' => 'streak_countdown',
                'event' => 'end',
                'streak' => $currentStreak,
                'saved' => 1,
                'kid_id' => $kid->id,
                'kid_name' => $this->firstName($kid),
            ]);
        }

        return $sent;
    }

    private function androidCountdownKey(User $kid, ?User $onPhoneOf = null): string
    {
        return $onPhoneOf
            ? "streak-countdown-android:{$kid->id}:{$onPhoneOf->id}"
            : "streak-countdown-android:{$kid->id}";
    }

    /** One data message to each of the user's phones with the native Android app. */
    private function sendDataToNativeAndroid(User $user, array $data): int
    {
        $tokens = $user->deviceTokens()
            ->where('platform', 'android')
            ->get(['token', 'platform', 'app_version'])
            ->filter(fn ($device) => $this->isNativeAndroid($device))
            ->pluck('token');

        if ($tokens->isEmpty()) {
            return 0;
        }

        $accessToken = $this->getAccessToken();
        $projectId = $this->getProjectId();
        if (! $accessToken || ! $projectId) {
            Log::warning('FCM data message skipped: missing credentials');

            return 0;
        }

        $sent = 0;
        foreach ($tokens as $token) {
            $response = Http::withToken($accessToken)
                ->timeout(8)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'android' => ['priority' => 'high'],
                        'data' => array_map(static fn ($value) => (string) $value, $data),
                    ],
                ]);

            if (! $response->failed()) {
                $sent++;
            } elseif ($response->json('error.details.0.errorCode') === 'UNREGISTERED') {
                $this->forgetToken($token);
            } else {
                Log::warning('FCM data message failed.', [
                    'type' => $data['type'] ?? null,
                    'status' => $response->status(),
                ]);
            }
        }

        return $sent;
    }

    /**
     * Takes the streak Live Activity off the lock screens, the kid's own
     * and the parents' that count this kid's streak: with the good news
     * when the streak is safe, at once when the day is over.
     */
    public function endStreakActivity(User $kid, int $currentStreak, bool $saved, ?\Carbon\CarbonInterface $dismissAt = null): int
    {
        $tokens = \App\Models\LiveActivityToken::query()
            ->where('activity', \App\Models\LiveActivityToken::ACTIVITY_STREAK)
            ->where(fn ($query) => $query
                ->where('subject_user_id', $kid->id)
                ->orWhere(fn ($own) => $own
                    ->whereNull('subject_user_id')
                    ->whereHas('deviceToken', fn ($device) => $device->where('user_id', $kid->id))))
            ->with('deviceToken:id,token')
            ->get();

        $onAndroid = $this->endStreakCountdownOnAndroid($kid, $currentStreak, $saved)
            + $this->endStreakCountdownOnParentsAndroid($kid, $currentStreak, $saved);

        if ($tokens->isEmpty()) {
            return $onAndroid;
        }

        $aps = [
            'timestamp' => now()->timestamp,
            'event' => 'end',
            'content-state' => ['streak' => $currentStreak, 'isSaved' => $saved],
            'dismissal-date' => ($dismissAt ?? now())->timestamp,
        ];

        $sent = $onAndroid;
        foreach ($tokens as $token) {
            if ($token->deviceToken && $this->sendLiveActivity($token->deviceToken->token, $token->token, $aps)) {
                $sent++;
            }
            // Ended or not, this activity gets no second message.
            $token->delete();
        }

        return $sent;
    }

    /**
     * One Live Activity message through FCM: the registration token says
     * which app, the Live Activity token which activity (or, for a start,
     * which phone may show a new one).
     */
    private function sendLiveActivity(string $deviceToken, string $activityToken, array $aps): bool
    {
        $accessToken = $this->getAccessToken();
        $projectId = $this->getProjectId();

        if (! $accessToken || ! $projectId) {
            Log::warning('FCM Live Activity skipped: missing credentials');

            return false;
        }

        $send = fn (string $bearer) => Http::withToken($bearer)
            ->timeout(8)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $deviceToken,
                    'apns' => [
                        'live_activity_token' => $activityToken,
                        'headers' => ['apns-priority' => '10'],
                        'payload' => ['aps' => $aps],
                    ],
                ],
            ]);

        $response = $send($accessToken);

        if ($response->status() === 401) {
            Cache::forget('firebase_access_token');
            $freshToken = $this->getAccessToken(true);
            if ($freshToken) {
                $response = $send($freshToken);
            }
        }

        if (! $response->failed()) {
            return true;
        }

        if ($response->json('error.details.0.errorCode') === 'UNREGISTERED') {
            $this->forgetToken($deviceToken);

            return false;
        }

        Log::warning('FCM Live Activity send failed.', [
            'event' => $aps['event'] ?? null,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return false;
    }

    public function sendStreakRiskToParent(User $parent, User $child, int $currentStreak): void
    {
        $title = $this->transForUser($parent, 'mail.streak_risk_parent_push.title');
        $body = $this->transForUser($parent, 'mail.streak_risk_parent_push.body', [
            'child' => $child->name,
            'streak' => $currentStreak,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'streak_risk_parent',
            'screen' => 'family_goals',
            'tab' => 'active',
            'child_id' => (string) $child->id,
            'url' => '/family-goals?tab=active',
        ]);
    }

    public function sendBadgeEarnedToKid(User $kid, int $streakDays): void
    {
        $title = $this->transForUser($kid, 'mail.badge_earned_kid_push.title');
        $body = $this->transForUser($kid, 'mail.badge_earned_kid_push.body', [
            'days' => $streakDays,
        ]);

        $this->sendToUser($kid, $title, $body, [
            'type' => 'badge_earned',
            'screen' => 'dashboard',
            'badge_days' => (string) $streakDays,
            'url' => '/app',
        ]);
    }

    public function sendBadgeEarnedToParent(User $parent, User $child, int $streakDays): void
    {
        $title = $this->transForUser($parent, 'mail.badge_earned_parent_push.title');
        $body = $this->transForUser($parent, 'mail.badge_earned_parent_push.body', [
            'child' => $child->name,
            'days' => $streakDays,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'badge_earned',
            'screen' => 'dashboard',
            'child_id' => (string) $child->id,
            'badge_days' => (string) $streakDays,
            'url' => '/app',
        ]);
    }

    public function sendAchievementBadgeToKid(User $kid, string $badgeType, int $threshold): void
    {
        $title = $this->transForUser($kid, 'mail.achievement_badge_kid_push.title');
        $body = $this->transForUser($kid, "mail.achievement_badge_kid_push.{$badgeType}", [
            'threshold' => $threshold,
        ]);

        $this->sendToUser($kid, $title, $body, [
            'type' => 'achievement_badge',
            'screen' => 'dashboard',
            'badge_type' => $badgeType,
            'threshold' => (string) $threshold,
            'url' => '/app',
        ]);
    }

    public function sendAchievementBadgeToParent(User $parent, User $child, string $badgeType, int $threshold): void
    {
        $title = $this->transForUser($parent, 'mail.achievement_badge_parent_push.title');
        $body = $this->transForUser($parent, "mail.achievement_badge_parent_push.{$badgeType}", [
            'child' => $child->name,
            'threshold' => $threshold,
        ]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'achievement_badge',
            'screen' => 'dashboard',
            'child_id' => (string) $child->id,
            'badge_type' => $badgeType,
            'threshold' => (string) $threshold,
            'url' => '/app',
        ]);
    }

    public function sendDailyGoalMomentumToKid(User $kid, bool $badgeEarned): void
    {
        $title = $this->transForUser($kid, 'mail.daily_goal_momentum_kid_push.title');
        $bodyKey = $badgeEarned
            ? 'mail.daily_goal_momentum_kid_push.badge_body'
            : 'mail.daily_goal_momentum_kid_push.body';

        $this->sendToUser($kid, $title, $this->transForUser($kid, $bodyKey), [
            'type' => 'daily_goal_momentum',
            'screen' => 'dashboard',
            'goals_completed' => (string) DailyGoalMomentumService::GOALS_REQUIRED,
            'url' => '/app',
        ]);
    }

    public function sendDailyGoalMomentumToParent(User $parent, User $child, Goal $goal, bool $badgeEarned): void
    {
        $title = $this->transForUser($parent, 'mail.daily_goal_momentum_parent_push.title');
        $bodyKey = $badgeEarned
            ? 'mail.daily_goal_momentum_parent_push.badge_body'
            : 'mail.daily_goal_momentum_parent_push.body';
        $body = $this->transForUser($parent, $bodyKey, ['child' => $child->name]);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'daily_goal_momentum',
            'screen' => 'family_goals',
            'tab' => 'completed',
            'goal_id' => (string) $goal->id,
            'child_id' => (string) $child->id,
            'goals_completed' => (string) DailyGoalMomentumService::GOALS_REQUIRED,
            'url' => '/family-goals?tab=completed&goal='.$goal->id,
        ]);
    }

    public function sendLemoGiftToKid(User $kid, User $parent, int $amount, ?string $reason = null): void
    {
        $title = $this->transForUser($kid, 'mail.lemo_gift_push.title');
        $body = $reason
            ? $this->transForUser($kid, 'mail.lemo_gift_push.body_with_reason', [
                'parent' => $parent->name,
                'amount' => $amount,
                'reason' => $reason,
            ])
            : $this->transForUser($kid, 'mail.lemo_gift_push.body', [
                'parent' => $parent->name,
                'amount' => $amount,
            ]);

        $this->sendToUser($kid, $title, $body, [
            'type' => 'lemo_gift',
            'screen' => 'dashboard',
            'amount' => (string) $amount,
            'parent_id' => (string) $parent->id,
            'url' => '/app',
        ]);
    }

    public function sendWeekendGoalSuggestion(User $user, string $title, string $body, array $data = []): void
    {
        $defaults = [
            'type' => 'weekend_goal_suggestion',
            'screen' => $user->role === 'parent' ? 'family_goals' : 'goals',
            'tab' => 'active',
            'url' => '/web-goals?tab=active',
        ];

        $this->sendToUser($user, $title, $body, array_merge($defaults, $data));
    }

    public function sendMidweekGoalSuggestion(User $user, string $title, string $body, array $data = []): void
    {
        $defaults = [
            'type' => 'midweek_goal_suggestion',
            'screen' => $user->role === 'parent' ? 'family_goals' : 'goals',
            'tab' => 'active',
            'url' => '/web-goals?tab=active',
        ];

        $this->sendToUser($user, $title, $body, array_merge($defaults, $data));
    }

    public function sendReengagementGoalSuggestion(User $user, string $title, string $body, array $data = []): void
    {
        $defaults = [
            'type' => 'reengagement_goal_suggestion',
            'screen' => $user->role === 'parent' ? 'family_goals' : 'goals',
            'tab' => 'active',
            'url' => '/web-goals?tab=active',
        ];

        $this->sendToUser($user, $title, $body, array_merge($defaults, $data));
    }

    /**
     * One consolidated nudge for everything waiting on this parent's decision.
     *
     * Kept as a single push because a parent can have goals, submissions and
     * reward redemptions stalled at once, and three separate notifications for
     * the same trip to the approvals screen would just train people to mute us.
     */
    public function sendPendingApprovalsReminder(User $parent, int $pendingCount, ?string $sampleTitle = null): void
    {
        $title = $this->transForUser($parent, 'mail.pending_approvals_push.title');

        $body = $pendingCount === 1 && $sampleTitle !== null
            ? $this->transForUser($parent, 'mail.pending_approvals_push.body_one', ['title' => $sampleTitle])
            : $this->choiceForUser($parent, 'mail.pending_approvals_push.body_many', $pendingCount);

        $this->sendToUser($parent, $title, $body, [
            'type' => 'pending_approvals',
            'screen' => 'family_goals',
            'tab' => 'pending',
            'pending_count' => (string) $pendingCount,
            'url' => '/family-goals?tab=pending',
        ]);
    }

    /**
     * First-72-hours nudge, aimed at the step the family actually stopped on.
     *
     * @param  string  $state  one of no_child, no_goal, no_completion
     */
    public function sendOnboardingNudge(User $parent, string $state, string $path): void
    {
        $key = 'mail.onboarding_nudge.'.$state;

        $this->sendToUser(
            $parent,
            $this->transForUser($parent, $key.'.push_title'),
            $this->transForUser($parent, $key.'.push_body'),
            [
                'type' => 'onboarding_nudge',
                'state' => $state,
                'screen' => $state === 'no_child' ? 'family' : 'family_goals',
                'url' => $path,
            ]
        );
    }

    /**
     * The child is within reach of the reward they are saving for.
     *
     * @param  array<string, mixed>  $candidate  a row from RewardProgressService
     */
    public function sendNearReward(User $user, array $candidate): void
    {
        $isParent = $user->role === 'parent';
        $block = ! empty($candidate['can_redeem']) ? 'reward_ready_push' : 'near_reward_push';
        $key = 'mail.'.$block.'.'.($isParent ? 'parent' : 'kid');

        $this->sendToUser(
            $user,
            $this->transForUser($user, $key.'_title'),
            $this->transForUser($user, $key.'_body', [
                'child' => $candidate['child_name'],
                'award' => $candidate['award_title'],
                'remaining' => $candidate['remaining_lemo'],
            ]),
            [
                'type' => ! empty($candidate['can_redeem']) ? 'reward_ready' : 'near_reward',
                'screen' => ! empty($candidate['can_redeem']) || ! $isParent ? 'awards' : 'family_goals',
                'child_id' => (string) $candidate['child_id'],
                'award_id' => (string) $candidate['award_id'],
                'url' => match (true) {
                    ! empty($candidate['can_redeem']) && $isParent => '/awards-manage?source=reward_ready_push',
                    ! empty($candidate['can_redeem']) => '/awards?source=reward_ready_push',
                    $isParent => '/family-goals?create=1&child_id='.$candidate['child_id'].'&target_lemo='.$candidate['remaining_lemo'].'&source=near_reward_push',
                    default => '/awards?source=near_reward_push',
                },
            ]
        );
    }

    public function sendToUser(User $user, string $title, string $body, array $data = []): void
    {
        $title = $this->withLemon($title);

        $devices = $user->deviceTokens()->get(['token', 'platform', 'app_version']);
        if ($devices->isEmpty()) {
            $this->debugLog('FCM skipped: no device tokens', [
                'user_id' => $user->id,
                'user_role' => $user->role,
                'title' => $title,
            ]);

            return;
        }

        $accessToken = $this->getAccessToken();
        $projectId = $this->getProjectId();

        if (! $accessToken || ! $projectId) {
            Log::warning('FCM skipped: missing credentials', [
                'user_id' => $user->id,
                'has_access_token' => (bool) $accessToken,
                'has_project_id' => (bool) $projectId,
            ]);

            return;
        }

        foreach ($devices as $device) {
            $this->sendToToken(
                $projectId,
                $accessToken,
                $device->token,
                $title,
                $body,
                $data,
                $this->isNativeAndroid($device)
            );
        }
    }

    /**
     * The native Android app (v2) draws its notifications itself, so they
     * can carry buttons ("Approve", "Hand over") and open the right screen.
     * The old Android app is a WebView and needs the system to show them.
     */
    private function isNativeAndroid(\App\Models\UserDeviceToken $device): bool
    {
        return $device->platform === 'android'
            && is_string($device->app_version)
            && version_compare($device->app_version, self::NATIVE_ANDROID_VERSION, '>=');
    }

    private function withLemon(string $title): string
    {
        return str_contains($title, '🍋')
            ? $title
            : '🍋 '.$title;
    }

    private function sendToToken(
        string $projectId,
        string $accessToken,
        string $token,
        string $title,
        string $body,
        array $data,
        bool $dataOnly = false
    ): void {
        $response = $this->sendPayload($projectId, $accessToken, $token, $title, $body, $data, $dataOnly);

        if ($response->status() === 401) {
            Cache::forget('firebase_access_token');
            $freshToken = $this->getAccessToken(true);
            if ($freshToken) {
                $response = $this->sendPayload($projectId, $freshToken, $token, $title, $body, $data, $dataOnly);
            }
        }

        if (! $response->failed()) {
            $this->debugLog('FCM send ok.', [
                'name' => $response->json('name'),
                'token_prefix' => substr($token, 0, 12),
            ]);

            return;
        }

        $errorCode = $response->json('error.details.0.errorCode');
        if ($errorCode === 'UNREGISTERED') {
            $this->forgetToken($token);

            return;
        }

        Log::warning('FCM send failed.', [
            'status' => $response->status(),
            'body' => $response->body(),
        ]);
    }

    private function sendPayload(
        string $projectId,
        string $accessToken,
        string $token,
        string $title,
        string $body,
        array $data,
        bool $dataOnly = false
    ): \Illuminate\Http\Client\Response {
        if (array_is_list($data)) {
            if (! empty($data)) {
                Log::warning('FCM data payload must be a map, skipping list.', [
                    'token_prefix' => substr($token, 0, 12),
                ]);
            }
            $data = [];
        }

        if ($dataOnly) {
            // Data alone: the app is woken up and shows the notification
            // itself, with the title and the text from here.
            return Http::withToken($accessToken)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $token,
                        'android' => ['priority' => 'high'],
                        'data' => array_map(
                            static fn ($value) => (string) $value,
                            $data + ['title' => $title, 'body' => $body]
                        ),
                    ],
                ]);
        }

        $message = [
            'token' => $token,
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
            'android' => [
                'priority' => 'high',
                'notification' => [
                    'sound' => 'default',
                    'channel_id' => 'hml_notifications',
                ],
            ],
            'apns' => [
                'headers' => [
                    'apns-priority' => '10',
                    'apns-push-type' => 'alert',
                ],
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                    ],
                ],
            ],
        ];

        if (! empty($data)) {
            $message['data'] = array_map(static fn ($value) => (string) $value, $data);
        }

        // The native iOS app shows buttons on these two (approve the goal,
        // hand over the purchase). Other clients ignore the category.
        $category = self::IOS_ACTION_CATEGORIES[$data['type'] ?? ''] ?? null;
        if ($category) {
            $message['apns']['payload']['aps']['category'] = $category;
        }

        return Http::withToken($accessToken)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => $message,
            ]);
    }

    private function getAccessToken(bool $forceRefresh = false): ?string
    {
        if (! $forceRefresh) {
            $cached = Cache::get('firebase_access_token');
            if ($cached) {
                return $cached;
            }
        }

        $serviceAccountPath = config('services.firebase.service_account') ?: env('FIREBASE_SERVICE_ACCOUNT');
        if (! $serviceAccountPath || ! is_readable($serviceAccountPath)) {
            Log::warning('Firebase service account JSON not readable.', [
                'path' => $serviceAccountPath,
            ]);

            return null;
        }

        try {
            $creds = new ServiceAccountCredentials(
                [self::SCOPE],
                $serviceAccountPath
            );

            $tokenArr = $creds->fetchAuthToken();
            $token = $tokenArr['access_token'] ?? null;

            if ($token) {
                Cache::put('firebase_access_token', $token, 3300);
            } else {
                Log::warning('FCM access token missing in response.', [
                    'response_keys' => is_array($tokenArr) ? array_keys($tokenArr) : gettype($tokenArr),
                ]);
            }

            return $token;
        } catch (\Throwable $e) {
            Log::warning('FCM access token exception.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function createJwt(?string $clientEmail, string $tokenUri, ?string $privateKey): ?string
    {
        if (! $clientEmail || ! $privateKey) {
            Log::warning('Missing Firebase service account credentials.');

            return null;
        }

        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));

        $now = time();
        $payload = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $unsigned = "{$header}.{$payload}";

        $key = openssl_pkey_get_private($privateKey);
        if (! $key) {
            Log::warning('Unable to read Firebase private key.');

            return null;
        }

        $signature = '';
        openssl_sign($unsigned, $signature, $key, 'sha256WithRSAEncryption');

        return "{$unsigned}.{$this->base64UrlEncode($signature)}";
    }

    private function getServiceAccount(): ?array
    {
        $path = config('services.firebase.service_account');
        if (! $path || ! is_file($path)) {
            Log::warning('Firebase service account file missing.', ['path' => $path]);

            return null;
        }

        $contents = file_get_contents($path);
        if (! $contents) {
            Log::warning('Firebase service account file unreadable.', ['path' => $path]);

            return null;
        }

        $decoded = json_decode($contents, true);
        if (! is_array($decoded)) {
            Log::warning('Firebase service account file is invalid JSON.', ['path' => $path]);

            return null;
        }

        return $decoded;
    }

    private function getProjectId(): ?string
    {
        $serviceAccount = $this->getServiceAccount();
        $projectId = config('services.firebase.project_id') ?: ($serviceAccount['project_id'] ?? null);

        if (! $projectId) {
            Log::warning('Firebase project ID missing.');
        }

        return $projectId;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function forgetToken(string $token): void
    {
        \App\Models\UserDeviceToken::where('token', $token)->delete();
    }

    private function debugLog(string $message, array $context = []): void
    {
        if (app()->environment(['local', 'testing'])) {
            Log::info($message, $context);
        }
    }
}
