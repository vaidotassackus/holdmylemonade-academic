<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleTranslation extends Model
{
    protected $fillable = [
        'article_id',
        'locale',
        'slug',
        'title',
        'excerpt',
        'body',
        'meta_title',
        'meta_description',
        'faqs',
    ];

    protected function casts(): array
    {
        return [
            'faqs' => 'array',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
