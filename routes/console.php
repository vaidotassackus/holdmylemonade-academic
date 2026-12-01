<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

$adminStatsTimezone = config('services.admin_notifications.timezone', config('app.timezone', 'UTC'));

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('scheduled-goals:process')->daily();
Schedule::command('admin-stats:send daily')
    ->dailyAt('00:00')
    ->timezone($adminStatsTimezone)
    ->withoutOverlapping(10)
    ->onOneServer();
Schedule::command('admin-stats:send weekly')
    ->mondays()
    ->at('00:00')
    ->timezone($adminStatsTimezone)
    ->withoutOverlapping(10)
    ->onOneServer();
Schedule::command('admin-stats:send monthly')
    ->dailyAt('00:00')
    ->timezone($adminStatsTimezone)
    ->when(fn () => now($adminStatsTimezone)->isLastOfMonth());
Schedule::command('weekly-summary:send')->mondays()->at('10:00');
Schedule::command('weekly-goal-rankings:refresh')
    ->dailyAt('02:20')
    ->timezone(config('services.weekly_goal_rankings.timezone', 'Europe/Vilnius'));
Schedule::command('weekend-goal-suggestions:send')->everyFifteenMinutes();
Schedule::command('midweek-goal-suggestions:send')->everyFifteenMinutes();
Schedule::command('weekly-challenges:process')->daily()->at('20:00');
Schedule::command('premium:sync-status')->dailyAt('03:00');
Schedule::command('deadline-reminders:send')->everyFifteenMinutes();
Schedule::command('app:send-streak-reminders')->everyFifteenMinutes();
Schedule::command('reengagement-goals:send')->everyFifteenMinutes();
Schedule::command('approval-reminders:send')->everyFifteenMinutes();
Schedule::command('onboarding-nudges:send')->everyFifteenMinutes();
Schedule::command('near-reward:send')->everyFifteenMinutes();

// Demo yra pagrindinis bandymo paviršius, o seederis terminus deda nuo now(),
// tad be atnaujinimo jis sensta ir lankytojui rodo vėluojančius tikslus bei 0%.
// Naktį, kad niekas nepataikytų į perkūrimo momentą.
Schedule::command('demo:refresh')->dailyAt('04:10');
