<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Family extends Model
{
    use HasFactory;

    protected $attributes = [
        'native_analytics_enabled' => true,
    ];

    protected $fillable = [
        'name',
        'default_locale',
        'country_code',
        'country_source',
        'country_inferred_at',
        'native_analytics_enabled',
        'native_analytics_preference_updated_at',
        'dashboard_premium_offer_shown_at',
        'requires_approval',
        'is_premium',
        'referral_code',
        'last_referral_rewarded_at',
        'streak_bonus_enabled',
        'streak_bonus_type',
        'streak_bonus_value',
        'streak_bonus_milestone',
    ];

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
            'requires_approval' => 'boolean',
            'is_premium' => 'boolean',
            'country_inferred_at' => 'datetime',
            'native_analytics_enabled' => 'boolean',
            'native_analytics_preference_updated_at' => 'datetime',
            'dashboard_premium_offer_shown_at' => 'datetime',
            'last_referral_rewarded_at' => 'datetime',
            'streak_bonus_enabled' => 'boolean',
            'streak_bonus_value' => 'integer',
            'streak_bonus_milestone' => 'integer',
        ];
    }

    /**
     * The demo families (one per site language). Reports leave them out; see
     * DemoFamily::excludeFrom for tables that only carry a family_id.
     */
    public function scopeDemo(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_demo'), true);
    }

    public function scopeNotDemo(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_demo'), false);
    }

    public function premiumSubscriptions()
    {
        return $this->hasMany(PremiumSubscription::class);
    }

    public function hasActivePremium(): bool
    {
        return $this->premiumSubscriptions()->active()->exists();
    }

    /**
     * Visi šeimos vartotojai (User turi foreign key `family_id`).
     */
    public function users()
    {
        return $this->hasMany(User::class, 'family_id');
    }

    /**
     * Šeimos nariai (suaugusiųjų narystės įrašai su role_in_family/is_primary).
     */
    public function members()
    {
        return $this->hasMany(FamilyMember::class);
    }

    /**
     * Suaugę šeimos nariai per FamilyMember, su Role filtru.
     * (Jei reikia, kaskart kviesk ->with('user') kad gautum User objektą.)
     */
    public function adults()
    {
        return $this->members()->whereIn('role_in_family', ['father', 'mother', 'guardian', 'other']);
    }

    /**
     * Vaikai: pagal User.role = 'kid' (paprastesnis kelias).
     */
    public function children()
    {
        return $this->users()->where('role', 'kid');
    }

    /**
     * Pagrindinis (administratorius) suaugęs šeimos narys (per FamilyMember).
     */
    public function primaryMember()
    {
        return $this->hasOne(FamilyMember::class)->where('is_primary', true);
    }

    /**
     * Šeimos apdovanojimai.
     */
    public function awards()
    {
        return $this->hasMany(Award::class);
    }

    public function ensureReferralCode(): string
    {
        if ($this->referral_code) {
            return $this->referral_code;
        }

        do {
            $code = strtoupper(\Illuminate\Support\Str::random(8));
        } while (self::where('referral_code', $code)->exists());

        $this->referral_code = $code;
        $this->save();

        return $code;
    }
}
