<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoalReflection extends Model
{
    use HasFactory;

    protected $table = 'goal_reflections';

    /**
     * Available feeling options
     */
    public const FEELING_PROUD = 'proud';

    public const FEELING_HAPPY = 'happy';

    public const FEELING_ACCOMPLISHED = 'accomplished';

    public const FEELING_CHALLENGING = 'challenging';

    public const FEELING_RELIEVED = 'relieved';

    public const FEELINGS = [
        self::FEELING_PROUD,
        self::FEELING_HAPPY,
        self::FEELING_ACCOMPLISHED,
        self::FEELING_CHALLENGING,
        self::FEELING_RELIEVED,
    ];

    protected $fillable = [
        'goal_id',
        'user_id',
        'content',
        'feeling',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relationship to the goal
     */
    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    /**
     * Relationship to the user who wrote the reflection
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get reflections for a specific user
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
