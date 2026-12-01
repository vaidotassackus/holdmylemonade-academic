<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\WeeklySummaryNotification;
use App\Services\FirebasePushService;
use Tests\TestCase;

class WeeklySummaryCopyTest extends TestCase
{
    public function test_each_locale_has_at_least_five_weekly_email_and_push_variants(): void
    {
        $emailKeys = [
            'subject_parent_active_variants',
            'subject_parent_inactive_variants',
            'subject_kid_active_variants',
            'subject_kid_inactive_variants',
            'intro_parent_variants',
            'intro_kid_variants',
            'no_activity_parent_variants',
            'no_activity_kid_variants',
            'no_activity_cta_variants',
            'action_parent_variants',
            'action_kid_variants',
        ];
        $pushBuckets = [
            'active',
            'inactive',
            'pending_redemption',
            'pending_suggestion',
            'pending_goal',
            'create_easy_goal',
            'create_small_reward',
            'redeem_first_reward',
        ];

        foreach (['lt', 'en', 'de'] as $locale) {
            foreach ($emailKeys as $key) {
                $variants = __("mail.weekly_summary.{$key}", [], $locale);

                $this->assertIsArray($variants, "{$locale}.{$key} must be an array.");
                $this->assertGreaterThanOrEqual(5, count($variants), "{$locale}.{$key} needs at least five variants.");
            }

            foreach ($pushBuckets as $bucket) {
                $variants = __("mail.weekly_summary_push.{$bucket}_variants", [], $locale);

                $this->assertIsArray($variants, "{$locale}.{$bucket} push variants must be an array.");
                $this->assertGreaterThanOrEqual(5, count($variants), "{$locale}.{$bucket} needs at least five push variants.");

                foreach ($variants as $variant) {
                    $this->assertIsArray($variant);
                    $this->assertArrayHasKey('title', $variant);
                    $this->assertArrayHasKey('body', $variant);
                }
            }
        }
    }

    public function test_inactive_lithuanian_parent_email_uses_configured_variants(): void
    {
        app()->setLocale('lt');

        $parent = User::factory()->make([
            'id' => 10,
            'name' => 'Vakaris',
            'role' => 'parent',
            'last_locale' => 'lt',
        ]);
        $stats = [
            'goals_completed' => 0,
            'rewards_redeemed' => 0,
            'week_start' => '2026-07-20',
            'week_end' => '2026-07-26',
        ];

        $mail = (new WeeklySummaryNotification($parent, $stats))->toMail($parent);
        $range = '2026-07-20 - 2026-07-26';
        $subjects = array_map(
            static fn (string $subject): string => str_replace(':range', $range, $subject),
            __('mail.weekly_summary.subject_parent_inactive_variants'),
        );

        $this->assertContains($mail->subject, $subjects);
        $this->assertContains(
            $mail->introLines[0],
            __('mail.weekly_summary.no_activity_parent_variants'),
        );
        $this->assertContains(
            $mail->actionText,
            __('mail.weekly_summary.action_parent_variants'),
        );
    }

    public function test_weekly_push_uses_complete_configured_copy_pairs_for_every_context(): void
    {
        $user = User::factory()->make([
            'id' => 11,
            'role' => 'parent',
            'last_locale' => 'lt',
        ]);
        $service = new class extends FirebasePushService
        {
            public array $messages = [];

            public function sendToUser(User $user, string $title, string $body, array $data = []): void
            {
                $this->messages[] = compact('title', 'body', 'data');
            }
        };
        $contexts = [
            ['bucket' => 'active', 'has_activity' => true, 'action' => null],
            ['bucket' => 'inactive', 'has_activity' => false, 'action' => null],
            ['bucket' => 'pending_redemption', 'has_activity' => true, 'action' => ['type' => 'review_pending_redemption']],
            ['bucket' => 'pending_suggestion', 'has_activity' => true, 'action' => ['type' => 'review_pending_suggestion']],
            ['bucket' => 'pending_goal', 'has_activity' => true, 'action' => ['type' => 'review_pending_goal']],
            ['bucket' => 'create_easy_goal', 'has_activity' => false, 'action' => ['type' => 'create_easy_goal']],
            ['bucket' => 'create_small_reward', 'has_activity' => true, 'action' => ['type' => 'create_small_reward']],
            ['bucket' => 'redeem_first_reward', 'has_activity' => true, 'action' => ['type' => 'redeem_first_reward']],
        ];

        foreach ($contexts as $context) {
            $service->sendWeeklySummary($user, $context['has_activity'], $context['action']);
            $message = $service->messages[array_key_last($service->messages)];
            $pair = ['title' => $message['title'], 'body' => $message['body']];

            $this->assertContains(
                $pair,
                __("mail.weekly_summary_push.{$context['bucket']}_variants", [], 'lt'),
            );
            $this->assertSame('weekly_summary', $message['data']['type']);
        }
    }
}
