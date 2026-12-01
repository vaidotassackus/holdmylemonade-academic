<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * SyncArticles and ArticleSeeder hold the article texts that end up on the
 * site, so dashes used as punctuation must not come back there. Every line is
 * checked, Markdown headings and bold labels included; only the few code lines
 * that mention a dash on purpose are skipped.
 */
class ArticleSourcesHaveNoDashesTest extends TestCase
{
    private const CODE_LINES = [
        'count($articles) - $index',
        'str_contains($t->$field,',
        "preg_replace('/\\s*",
    ];

    public function test_article_sources_have_no_dashes(): void
    {
        foreach (['app/Console/Commands/SyncArticles.php', 'database/seeders/ArticleSeeder.php'] as $file) {
            $lines = file(dirname(__DIR__, 2).'/'.$file);

            foreach ($lines as $number => $line) {
                if ($this->isCode($line)) {
                    continue;
                }

                $this->assertDoesNotMatchRegularExpression(
                    '/(?<=\S) [-\x{2013}\x{2014}] (?=\S)|[\x{2013}\x{2014}]/u',
                    $line,
                    $file.':'.($number + 1).': '.trim($line)
                );
            }
        }
    }

    private function isCode(string $line): bool
    {
        foreach (self::CODE_LINES as $code) {
            if (str_contains($line, $code)) {
                return true;
            }
        }

        return false;
    }
}
