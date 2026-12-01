<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MagicLoginLinkCopyTest extends TestCase
{
    #[DataProvider('locales')]
    public function test_magic_link_email_uses_runtime_translations(string $locale, string $subject, string $greeting, string $action): void
    {
        app()->setLocale($locale);
        $user = User::factory()->make(['name' => 'QA Testas']);
        $link = 'https://example.test/magic-link/consume';

        $mail = (new MagicLoginLinkNotification($link))->toMail($user);

        $this->assertSame($subject, $mail->subject);
        $this->assertSame($greeting, $mail->greeting);
        $this->assertSame($action, $mail->actionText);
        $this->assertSame($link, $mail->actionUrl);
        foreach (['defaultParentName', 'magicLinkSent', 'magicLinkFailed', 'magicLinkInvalid', 'magicLinkLine', 'magicLinkIgnore'] as $key) {
            $this->assertTrue(app('translator')->hasForLocale('auth.'.$key, $locale), "{$locale}: {$key}");
        }
    }

    public static function locales(): array
    {
        return [
            'lt' => ['lt', 'Jūsų prisijungimo nuoroda į Hold My Lemonade', 'Sveiki, QA Testas,', 'Prisijungti saugiai'],
            'en' => ['en', 'Your sign-in link for Hold My Lemonade', 'Hi QA Testas,', 'Sign in securely'],
            'de' => ['de', 'Dein Anmelde-Link für Hold My Lemonade', 'Hallo QA Testas,', 'Sicher anmelden'],
        ];
    }
}
