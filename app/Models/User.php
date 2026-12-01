<?php

namespace App\Models;

use App\Models\Concerns\ExcludesDemoFamilies;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements HasLocalePreference
{
    use ExcludesDemoFamilies, HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'google_id',
        'apple_id',
        'username',   // 👈 pridėta
        'avatar_path',
        'password',
        'role',
        'family_id',
        'is_premium',
        'notification_prefs',
        'last_locale',
        'timezone',
        'onboarding_completed_at',
        'onboarding_skipped_at',
        'onboarding_step',
        'last_seen_at',
        'mobile_app_promo_shown_at',
        'app_review_prompt_shown_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_premium' => 'boolean',
            'notification_prefs' => 'array',
            'last_locale' => 'string',
            'timezone' => 'string',
            'last_streak_reminder_at' => 'datetime',
            'last_reengagement_sent_at' => 'datetime',
            'last_approval_reminder_at' => 'datetime',
            'onboarding_nudge_step' => 'integer',
            'last_reengagement_activity_date' => 'date',
            'onboarding_completed_at' => 'datetime',
            'onboarding_skipped_at' => 'datetime',
            'onboarding_step' => 'integer',
            'last_seen_at' => 'datetime',
            'mobile_app_promo_shown_at' => 'datetime',
            'app_review_prompt_shown_at' => 'datetime',
        ];
    }

    public const NOTIFICATION_DEFAULTS = [
        // Email notifications
        'goal_created' => true,
        'goal_completed' => true,
        'goal_approved' => true,
        'goal_deadline_reminder' => true,
        'reward_redeemed' => true,
        'reward_suggested' => true,
        'reward_approved' => true,
        'family_member_added' => true,
        'weekly_summary' => true,
        'weekly_challenge_rewarded' => true,
        'general_news' => true,
        // Push notifications
        'push_enabled' => true,
        'push_goal_created' => true,
        'push_goal_completed' => true,
        'push_goal_approved' => true,
        'push_goal_deadline_reminder' => true,
        'push_reward_redeemed' => true,
        'push_reward_suggested' => true,
        'push_weekly_summary' => true,
        'push_streak_reminder' => true,
        'push_parent_streak_risk' => true,
        'push_reengagement_goal_suggestion' => true,
        'reengagement_goal_suggestion' => true,
        'push_pending_approvals' => true,
        'push_onboarding_nudge' => true,
        'onboarding_nudge' => true,
        'push_near_reward' => true,
        'pending_approvals' => true,
        'near_reward' => true,
    ];

    public function notificationEnabled(string $key): bool
    {
        $prefs = $this->notification_prefs ?? [];
        if (array_key_exists($key, $prefs)) {
            return (bool) $prefs[$key];
        }

        $legacyFallbacks = [
            'reward_suggested' => 'reward_redeemed',
            'push_reward_suggested' => 'push_reward_redeemed',
        ];

        $legacyKey = $legacyFallbacks[$key] ?? null;
        if ($legacyKey && array_key_exists($legacyKey, $prefs)) {
            return (bool) $prefs[$legacyKey];
        }

        return (bool) (self::NOTIFICATION_DEFAULTS[$key] ?? true);
    }

    // === Relations ===
    public function familyMembers()
    {
        return $this->hasMany(FamilyMember::class, 'user_id');
    }

    public function myFamilyMemberRow()
    {
        return $this
            ->hasOne(FamilyMember::class, 'user_id')
            ->where('family_id', $this->family_id);
    }

    public function family()
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    public function familyMember()
    {
        return $this->hasOne(FamilyMember::class, 'user_id');
    }

    public function deviceTokens()
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    public function awardSavingGoal()
    {
        return $this->hasOne(AwardSavingGoal::class, 'child_id');
    }

    public function passkeys()
    {
        return $this->hasMany(Passkey::class);
    }

    // === Helpers ===
    public function isParent(): bool
    {
        return $this->role === 'parent';
    }

    public function isKid(): bool
    {
        return $this->role === 'kid';
    }

    public function isDemo(): bool
    {
        if (in_array(strtolower((string) $this->email), \App\Support\DemoFamily::allEmails(), true)) {
            return true;
        }

        // Do not attach a family relation to API user responses as a side effect.
        $family = $this->relationLoaded('family') ? $this->getRelation('family') : $this->family()->first();

        return (bool) $family?->is_demo;
    }

    /**
     * The language notifications are rendered in, so the mail layout (greeting,
     * sign-off, button help, footer) matches the texts each notification picks.
     */
    public function preferredLocale(): ?string
    {
        foreach ([$this->last_locale, $this->family?->default_locale] as $candidate) {
            $locale = strtolower(substr((string) $candidate, 0, 2));
            if (in_array($locale, ['lt', 'en', 'de'], true)) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * Check if this user needs to complete onboarding.
     * Only parent users who haven't completed or skipped onboarding need it.
     */
    public function needsOnboarding(): bool
    {
        // Only parents need onboarding
        if ($this->role !== 'parent') {
            return false;
        }

        // Already completed or skipped
        if ($this->onboarding_completed_at || $this->onboarding_skipped_at) {
            return false;
        }

        return true;
    }

    /**
     * Ar šis vartotojas yra "primary" suaugęs savo šeimoje?
     * (gali valdyti kitus suaugusiuosius ir vaikus)
     */
    public function isPrimaryAdult(): bool
    {
        if ($this->role !== 'parent' || ! $this->family_id) {
            return false;
        }

        return (bool) optional(
            $this->familyMember()->where('family_id', $this->family_id)->first()
        )->is_primary;
    }

    // === Streak Relations ===
    public function streak()
    {
        return $this->hasOne(Streak::class);
    }

    public function streakBadges()
    {
        return $this->hasMany(StreakBadge::class);
    }

    public function dailyCompletions()
    {
        return $this->hasMany(DailyCompletion::class);
    }

    public function streakFreezes()
    {
        return $this->hasMany(StreakFreeze::class);
    }

    public function preferredTimezone(): string
    {
        return $this->timezone ?: config('app.timezone', 'UTC');
    }
}
