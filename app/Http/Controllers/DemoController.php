<?php

namespace App\Http\Controllers;

use App\Models\DailyCompletion;
use App\Models\Streak;
use App\Models\User;
use App\Support\DemoFamily;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class DemoController extends Controller
{
    /**
     * Start demo mode by logging in as demo user.
     *
     * @param  string  $role  'kid' or 'parent'
     */
    public function start(string $role = 'kid'): RedirectResponse
    {
        $locale = DemoFamily::resolveLocale(app()->getLocale());
        $emails = DemoFamily::emails($locale);
        $email = $role === 'parent' ? $emails['parent'] : $emails['kid'];

        // A language whose demo family has not been seeded yet would otherwise 404
        // on a public page, so fall back to the English family.
        $demoUser = User::where('email', $email)->first();

        if (! $demoUser) {
            $fallback = DemoFamily::emails(DemoFamily::FALLBACK_LOCALE);
            $demoUser = User::where('email', $role === 'parent' ? $fallback['parent'] : $fallback['kid'])
                ->firstOrFail();
        }

        // Refresh demo kid's streak data to keep it active
        if ($demoUser->role === 'kid') {
            $this->refreshDemoStreak($demoUser);
        }

        session(['demo_mode' => true]);
        Auth::login($demoUser);

        return redirect('/app');
    }

    /**
     * Refresh demo user's streak to keep it active.
     * Creates a DailyCompletion for today if not exists.
     */
    private function refreshDemoStreak(User $demoUser): void
    {
        $today = now()->toDateString();

        $completion = DailyCompletion::where('user_id', $demoUser->id)
            ->whereDate('completion_date', $today)
            ->first();

        if (! $completion) {
            DailyCompletion::create([
                'user_id' => $demoUser->id,
                'completion_date' => $today,
                'goals_completed' => 1,
            ]);
        }

        // Update streak's last_completion_date to today
        Streak::where('user_id', $demoUser->id)
            ->update(['last_completion_date' => $today]);
    }

    /**
     * Exit demo mode by logging out and clearing the session.
     */
    public function exit(): RedirectResponse
    {
        Auth::logout();
        session()->forget('demo_mode');
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/');
    }
}
