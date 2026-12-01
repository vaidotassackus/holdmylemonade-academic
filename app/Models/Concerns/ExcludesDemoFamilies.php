<?php

namespace App\Models\Concerns;

use App\Support\DemoFamily;
use Illuminate\Database\Eloquent\Builder;

/**
 * For models that carry a family_id. Reports and statistics use this scope so
 * the demo families stay out of the real numbers, with the rule kept in one
 * place (DemoFamily::excludeFrom).
 */
trait ExcludesDemoFamilies
{
    public function scopeWithoutDemoFamilies(Builder $query, string $column = 'family_id'): Builder
    {
        DemoFamily::excludeFrom($query, $query->qualifyColumn($column));

        return $query;
    }
}
