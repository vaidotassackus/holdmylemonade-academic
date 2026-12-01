<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductMomentImpression extends Model
{
    protected $fillable = [
        'family_id',
        'audience_key',
        'moment_type',
        'subject_key',
        'fingerprint',
        'shown_at',
    ];

    protected function casts(): array
    {
        return [
            'shown_at' => 'datetime',
        ];
    }

    public static function audienceKey(User $user): string
    {
        return $user->role === 'parent' ? 'parents' : "kid:{$user->id}";
    }

    public static function fingerprint(
        int $familyId,
        string $audienceKey,
        string $momentType,
        string $subjectKey,
    ): string {
        return hash('sha256', implode('|', [
            $familyId,
            $audienceKey,
            $momentType,
            $subjectKey,
        ]));
    }
}
