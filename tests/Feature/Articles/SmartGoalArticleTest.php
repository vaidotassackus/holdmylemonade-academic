<?php

namespace Tests\Feature\Articles;

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SmartGoalArticleTest extends TestCase
{
    use RefreshDatabase;

    public function test_smart_goal_article_exposes_its_slug_to_the_public_page(): void
    {
        $article = Article::create([
            'is_published' => true,
            'published_at' => now()->subDay(),
            'category' => 'motivation',
        ]);

        $article->translations()->create([
            'locale' => 'en',
            'slug' => 'how-to-set-goals-for-kids-smart-method',
            'title' => 'How to Set Goals for Kids',
            'excerpt' => 'A practical SMART goal guide.',
            'body' => 'Turn a vague wish into a clear goal.',
            'meta_title' => 'SMART goals for kids',
            'meta_description' => 'A practical SMART goal guide for families.',
        ]);

        $this->get('/learn/how-to-set-goals-for-kids-smart-method')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Articles/Show')
                ->where('article.slug', 'how-to-set-goals-for-kids-smart-method')
                ->where('article.category', 'motivation')
                ->where('seo.locale', 'en'));
    }
}
