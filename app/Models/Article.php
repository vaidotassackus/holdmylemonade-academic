<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Article extends Model
{
    protected $fillable = [
        'featured_image',
        'is_published',
        'published_at',
        'sort_order',
        'category',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Relations */
    /* ------------------------------------------------------------------ */

    public function translations(): HasMany
    {
        return $this->hasMany(ArticleTranslation::class);
    }

    public function translation(string $locale): HasOne
    {
        return $this->hasOne(ArticleTranslation::class)->where('locale', $locale);
    }

    /* ------------------------------------------------------------------ */
    /*  Scopes */
    /* ------------------------------------------------------------------ */

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope to only articles that have a translation for a given locale.
     */
    public function scopeForLocale(Builder $query, string $locale): Builder
    {
        return $query->whereHas('translations', fn (Builder $q) => $q->where('locale', $locale));
    }

    /* ------------------------------------------------------------------ */
    /*  Locale-aware accessors */
    /* ------------------------------------------------------------------ */

    /**
     * Get the translation for a locale, falling back to 'en'.
     * Assumes translations are eager-loaded.
     */
    public function t(string $locale): ?ArticleTranslation
    {
        $translations = $this->relationLoaded('translations')
            ? $this->translations
            : $this->translations()->get();

        return $translations->firstWhere('locale', $locale)
            ?? $translations->firstWhere('locale', 'en');
    }

    public function title(string $locale = 'en'): string
    {
        return $this->t($locale)?->title ?? '';
    }

    public function slug(string $locale = 'en'): ?string
    {
        return $this->t($locale)?->slug;
    }

    public function excerpt(string $locale = 'en'): ?string
    {
        return $this->t($locale)?->excerpt;
    }

    public function body(string $locale = 'en'): string
    {
        return $this->t($locale)?->body ?? '';
    }

    public function metaTitle(string $locale = 'en'): ?string
    {
        return $this->t($locale)?->meta_title;
    }

    public function metaDescription(string $locale = 'en'): ?string
    {
        return $this->t($locale)?->meta_description;
    }

    public function faqs(string $locale = 'en'): ?array
    {
        return $this->t($locale)?->faqs;
    }

    /* ------------------------------------------------------------------ */
    /*  URL helpers */
    /* ------------------------------------------------------------------ */

    public function getUrl(string $locale = 'en'): ?string
    {
        $slug = $this->slug($locale);
        if (! $slug) {
            return null;
        }

        $baseUrl = rtrim(config('app.url'), '/');

        return match ($locale) {
            'lt' => "{$baseUrl}/lt/straipsniai/{$slug}",
            'de' => "{$baseUrl}/de/artikel/{$slug}",
            default => "{$baseUrl}/learn/{$slug}",
        };
    }

    public static function indexUrl(string $locale = 'en'): string
    {
        $baseUrl = rtrim(config('app.url'), '/');

        return match ($locale) {
            'lt' => "{$baseUrl}/lt/straipsniai",
            'de' => "{$baseUrl}/de/artikel",
            default => "{$baseUrl}/learn",
        };
    }

    /**
     * Get all locales this article has translations for.
     */
    public function availableLocales(): array
    {
        $translations = $this->relationLoaded('translations')
            ? $this->translations
            : $this->translations()->get();

        return $translations->pluck('locale')->all();
    }
}
