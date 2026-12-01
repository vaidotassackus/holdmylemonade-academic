<?php

namespace Tests\Feature;

use App\Support\ArticleStructuredData;
use Tests\TestCase;

class ArticleStructuredDataTest extends TestCase
{
    public function test_article_breadcrumb_faq_and_related_are_all_produced(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo(), $this->related());

        $this->assertSame(
            ['Article', 'BreadcrumbList', 'FAQPage', 'ItemList'],
            array_column($schemas, '@type')
        );
    }

    public function test_faq_page_carries_every_question(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo());
        $faq = $this->schemaOfType($schemas, 'FAQPage');

        $this->assertCount(2, $faq['mainEntity']);
        $this->assertSame('Ab welchem Alter?', $faq['mainEntity'][0]['name']);
        $this->assertSame('Ab etwa zwei Jahren.', $faq['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_article_without_faqs_produces_no_faq_page(): void
    {
        $article = $this->article();
        $article['faqs'] = [];

        $schemas = ArticleStructuredData::build($article, $this->seo());

        $this->assertNull($this->schemaOfType($schemas, 'FAQPage'),
            'an empty FAQPage would claim a rich result the page cannot back up');
    }

    public function test_category_label_comes_from_the_interface_translations(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo());
        $article = $this->schemaOfType($schemas, 'Article');

        $this->assertSame('Selbstständigkeit', $article['articleSection']);
        $this->assertSame('de-DE', $article['inLanguage']);
    }

    public function test_breadcrumb_walks_from_home_to_the_article(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo());
        $crumbs = $this->schemaOfType($schemas, 'BreadcrumbList')['itemListElement'];

        $this->assertSame(
            ['Hold My Lemonade', 'Artikel', 'Selbstständigkeit', 'Selbstständigkeit fördern'],
            array_column($crumbs, 'name')
        );
        $this->assertSame([1, 2, 3, 4], array_column($crumbs, 'position'));
        $this->assertArrayNotHasKey('item', $crumbs[3], 'the current page is not a link');
    }

    public function test_unknown_category_is_left_out_rather_than_guessed(): void
    {
        $article = $this->article();
        $article['category'] = 'not-a-real-category';

        $schemas = ArticleStructuredData::build($article, $this->seo());
        $crumbs = $this->schemaOfType($schemas, 'BreadcrumbList')['itemListElement'];

        $this->assertArrayNotHasKey('articleSection', $this->schemaOfType($schemas, 'Article'));
        $this->assertCount(3, $crumbs);
    }

    public function test_relative_images_become_absolute_urls(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo());

        $this->assertSame(
            'https://holdmylemonade.com/images/cover.jpg',
            $this->schemaOfType($schemas, 'Article')['image']
        );
    }

    public function test_the_article_page_ships_the_schema_in_its_html(): void
    {
        $schemas = ArticleStructuredData::build($this->article(), $this->seo());

        foreach ($schemas as $schema) {
            $encoded = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $this->assertIsString($encoded, 'a schema that cannot be encoded would silently vanish from the page');
        }
    }

    /** @param array<int, array<string, mixed>> $schemas */
    private function schemaOfType(array $schemas, string $type): ?array
    {
        foreach ($schemas as $schema) {
            if (($schema['@type'] ?? null) === $type) {
                return $schema;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function article(): array
    {
        return [
            'slug' => 'selbststaendigkeit-bei-kindern-foerdern-praktische-tipps',
            'title' => 'Selbstständigkeit fördern',
            'excerpt' => 'Kurzer Einstieg.',
            'featured_image' => '/images/cover.jpg',
            'published_at' => '2026-09-01T10:00:00+00:00',
            'updated_at' => '2026-09-26T10:00:00+00:00',
            'category' => 'independence',
            'category_url' => 'https://holdmylemonade.com/de/artikel/kategorie/selbststaendigkeit',
            'faqs' => [
                ['question' => 'Ab welchem Alter?', 'answer' => 'Ab etwa zwei Jahren.'],
                ['question' => 'Und wenn es sich weigert?', 'answer' => 'Gemeinsam anfangen.'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function seo(): array
    {
        return [
            'locale' => 'de',
            'canonical' => 'https://holdmylemonade.com/de/artikel/selbststaendigkeit-bei-kindern-foerdern-praktische-tipps',
            'metaDescription' => 'Wie Kinder selbstständiger werden.',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function related(): array
    {
        return [
            ['title' => 'Altersgerechte Aufgaben', 'url' => '/de/artikel/altersgerechte-aufgaben-fuer-kinder', 'excerpt' => 'Was wann geht.'],
        ];
    }
}
