<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Emails and flash messages come from resources/lang. Dashes are not used as
 * punctuation on the site, so none may appear there either.
 */
class LangFilesHaveNoDashesTest extends TestCase
{
    public function test_translation_strings_have_no_dashes(): void
    {
        $files = glob(dirname(__DIR__, 2).'/resources/lang/*/*.php');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $strings = require $file;
            array_walk_recursive($strings, function ($value, $key) use ($file) {
                if (is_string($value)) {
                    $this->assertDoesNotMatchRegularExpression(
                        '/(?<=\S) [-\x{2013}\x{2014}] (?=\S)|[\x{2013}\x{2014}]/u',
                        $value,
                        basename(dirname($file)).'/'.basename($file)." {$key}: {$value}"
                    );
                }
            });
        }
    }
}
