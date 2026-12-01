<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * database/migrations/2026_11_09_000001_replace_dashes_in_article_text.php
 * swaps dashes used as punctuation in production articles for commas, colons,
 * periods or parentheses, using database/data/article-dash-edits.json.
 */
class ArticleDashEditsTest extends TestCase
{
    use RefreshDatabase;

    private const DASH = '/(?<=\S) [-\x{2013}\x{2014}] (?=\S)|[\x{2013}\x{2014}]/u';

    public function test_every_edit_only_changes_punctuation(): void
    {
        $edits = $this->edits();
        $this->assertGreaterThan(1000, count($edits));
        $this->assertLessThanOrEqual(5, collect($edits)->where('reworded', true)->count(), 'rewording is the rare exception');

        foreach ($edits as $i => $edit) {
            $this->assertMatchesRegularExpression(self::DASH, $edit['before'], "edit {$i} has no dash to replace");
            $this->assertDoesNotMatchRegularExpression(self::DASH, $edit['after'], "edit {$i} still has a dash");

            if ($edit['reworded'] ?? false) {
                continue;
            }

            $this->assertSame(
                $this->letters($edit['before']),
                $this->letters($edit['after']),
                "edit {$i} changes more than punctuation: {$edit['before']} => {$edit['after']}"
            );
        }
    }

    public function test_migration_applies_edits_and_leaves_changed_texts_alone(): void
    {
        $edits = collect($this->edits());
        $body = $edits->firstWhere('field', 'body');
        $faq = $edits->first(fn (array $edit) => str_starts_with($edit['field'], 'faqs.')
            && ! ($edit['locale'] === $body['locale'] && $edit['slug'] === $body['slug']));
        $stale = $edits->first(fn (array $edit) => $edit['field'] === 'body'
            && ! in_array($edit['slug'], [$body['slug'], $faq['slug']], true));

        $bodyRow = $this->translation($body['locale'], $body['slug'], ['body' => "Intro.\n\n".$body['before']."\n\nEnd."]);
        $faqRow = $this->translation($faq['locale'], $faq['slug'], ['faqs' => $this->faqsWith($faq['field'], $faq['before'])]);
        $staleRow = $this->translation($stale['locale'], $stale['slug'], ['body' => 'Rewritten in admin since the export.']);
        $updatedAt = $bodyRow->fresh()->updated_at;

        $migration = require database_path('migrations/2026_11_09_000001_replace_dashes_in_article_text.php');
        $migration->up();

        $this->assertSame("Intro.\n\n".$body['after']."\n\nEnd.", $bodyRow->fresh()->body);
        $this->assertSame($faq['after'], data_get($faqRow->fresh()->faqs, substr($faq['field'], 5)));
        $this->assertSame('Rewritten in admin since the export.', $staleRow->fresh()->body);
        $this->assertEquals($updatedAt, $bodyRow->fresh()->updated_at, 'a punctuation fix must not look like new content');

        $migration->down();

        $this->assertSame("Intro.\n\n".$body['before']."\n\nEnd.", $bodyRow->fresh()->body);
        $this->assertSame($faq['before'], data_get($faqRow->fresh()->faqs, substr($faq['field'], 5)));
    }

    /**
     * @return list<array{locale: string, slug: string, field: string, before: string, after: string}>
     */
    private function edits(): array
    {
        return json_decode(file_get_contents(database_path('data/article-dash-edits.json')), true);
    }

    private function letters(string $text): string
    {
        return mb_strtolower(preg_replace('/[\s,;:.()!?"\'\x{201E}\x{201C}\x{201D}\x{201A}\x{2018}\x{2019}\x{00AB}\x{00BB}\-\x{2013}\x{2014}]/u', '', $text));
    }

    private function faqsWith(string $field, string $text): array
    {
        $faqs = [];
        data_set($faqs, substr($field, 5), $text);

        return array_replace(array_fill(0, count($faqs), ['question' => 'Q', 'answer' => 'A']), $faqs);
    }

    private function translation(string $locale, string $slug, array $attributes): ArticleTranslation
    {
        $article = Article::create(['is_published' => true, 'published_at' => now(), 'sort_order' => 0]);

        $translation = ArticleTranslation::create([
            'article_id' => $article->id,
            'locale' => $locale,
            'slug' => $slug,
            'title' => 'Title',
            'body' => 'Body',
            ...$attributes,
        ]);

        DB::table('article_translations')->where('id', $translation->id)->update(['updated_at' => now()->subYear()]);

        return $translation;
    }
}
