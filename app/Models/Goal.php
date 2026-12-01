<?php

namespace App\Models;

use App\Models\Concerns\ExcludesDemoFamilies;
use App\Support\PrivateMedia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    use ExcludesDemoFamilies, HasFactory;

    protected $table = 'goals';

    /**
     * Status konstantos: naudok vietoj „magic string“
     */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const ORIGIN_MANUAL = 'manual';

    public const ORIGIN_SCHEDULED = 'scheduled';

    /**
     * Masinis pildymas
     */
    protected $fillable = [
        'family_id',
        'child_id',
        'origin',
        'scheduled_goal_id',

        'title',
        'description',

        'target_lemo',
        'progress_lemo',

        'status',        // 'pending' | 'active' | 'completed'
        'created_by',
        'approved_by',

        'approved_at',
        'completed_at',
        'deadline_at',
        'deadline_reminder_sent_at',
    ];

    /**
     * The proof photo is private media: its path stays on the server and
     * the JSON carries the guarded URL.
     */
    protected $hidden = ['proof_path'];

    protected $appends = ['proof_url'];

    public function getProofUrlAttribute(): ?string
    {
        return PrivateMedia::url($this->attributes['proof_path'] ?? null);
    }

    protected static function booted(): void
    {
        // A deleted goal takes its proof photo with it.
        static::deleted(fn (Goal $goal) => PrivateMedia::delete($goal->attributes['proof_path'] ?? null));
    }

    /**
     * Cast’ai
     */
    protected $casts = [
        'target_lemo' => 'integer',
        'progress_lemo' => 'integer',

        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
        'deadline_at' => 'date',      // patogu lyginant dienos tikslumu
        'deadline_reminder_sent_at' => 'datetime',
        'praised_by_viewer' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Numatytos reikšmės (apsauga nuo null)
     */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'origin' => self::ORIGIN_MANUAL,
        'target_lemo' => 0,
        'progress_lemo' => 0,
    ];

    /**
     * Ryšys su vaiku
     */
    public function child()
    {
        // Include 'role' for streak tracking observer
        return $this->belongsTo(User::class, 'child_id')->select(['id', 'name', 'role']);
    }

    public function praises(): HasMany
    {
        return $this->hasMany(GoalPraise::class);
    }

    /**
     * SCOPES
     */
    public function scopeForFamily($q, int $familyId)
    {
        return $q->where('family_id', $familyId);
    }

    public function scopeForChild($q, int $childId)
    {
        return $q->where('child_id', $childId);
    }

    public function scopeStatus($q, ?string $status)
    {
        if (! $status) {
            return $q;
        }

        return $q->where('status', $status);
    }

    public function scopeSearch($q, ?string $phrase)
    {
        $phrase = trim((string) $phrase);
        if ($phrase === '') {
            return $q;
        }

        return $q->where(function ($qq) use ($phrase) {
            $qq->where('title', 'like', "%{$phrase}%")
                ->orWhere('description', 'like', "%{$phrase}%");
        });
    }

    /**
     * Verslas: progresas + automatinis statuso atnaujinimas
     */
    public function addProgress(int $amount, int $grantedByUserId): self
    {
        $amount = max(1, $amount);

        $this->progress_lemo = ($this->progress_lemo ?? 0) + $amount;

        if ($this->target_lemo > 0 && $this->progress_lemo >= $this->target_lemo) {
            $this->status = self::STATUS_COMPLETED;
            $this->completed_at = now();
        }

        $this->save();

        // Čia, jei turi WalletService -> credit/debit logiką už užbaigtą tikslą,
        // ją kviesk iš kontrolerio (kad modelis neliptų ant servisų tiesiogiai),
        // arba leisk modelyje, jei sąmoningai nori "rich domain model".
        return $this;
    }

    /**
     * Helperiai UI (naudinga, jei norėsi tiesiogiai iš modelio)
     */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * Reflection relationship: a goal can have one reflection per user
     */
    public function reflection()
    {
        return $this->hasOne(GoalReflection::class);
    }

    public function scheduledGoal()
    {
        return $this->belongsTo(ScheduledGoal::class);
    }

    /**
     * Get reflection for a specific user
     */
    public function reflectionForUser(int $userId)
    {
        return $this->hasOne(GoalReflection::class)->where('user_id', $userId);
    }
}
