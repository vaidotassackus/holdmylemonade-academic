<?php

namespace Tests\Feature\Notifications;

use App\Models\Family;
use App\Models\User;
use App\Notifications\ReengagementGoalSuggestionNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MailLayoutLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_prefer_their_own_or_their_familys_language(): void
    {
        $family = Family::query()->create(['name' => 'Locale Family', 'default_locale' => 'de']);
        $this->assertSame('lt', User::factory()->make(['last_locale' => 'lt', 'family_id' => $family->id])->preferredLocale());
        $this->assertSame('de', User::factory()->make(['last_locale' => null, 'family_id' => $family->id])->preferredLocale());
        $this->assertNull(User::factory()->make(['last_locale' => 'fr', 'family_id' => null])->preferredLocale());
    }

    #[DataProvider('layouts')]
    public function test_sent_email_layout_and_unsubscribe_link_are_in_the_users_language(string $locale, string $signOff, string $help, string $footer, string $unsubscribe): void
    {
        $family = Family::query()->create(['name' => 'Locale Family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id, 'last_locale' => $locale]);
        $html = null;
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$html) {
            $html = $event->message->getHtmlBody();
        });

        // Sent from a command: the app language is the default English.
        app()->setLocale('en');
        $parent->notifyNow(new ReengagementGoalSuggestionNotification(4, 'Goal', 2, '/web-goals?create=1', 'Vilma'));

        $this->assertNotNull($html);
        $text = html_entity_decode(strip_tags($html));
        foreach ([$signOff, $help, $footer, $unsubscribe] as $expected) {
            $this->assertStringContainsString($expected, $text, $locale);
        }
        $this->assertStringNotContainsString('/unsubscribe/'.$parent->id.'?signature', $text);
        if ($locale !== 'en') {
            $this->assertStringNotContainsString('Regards,', $text);
        }
    }

    public static function layouts(): array
    {
        return [
            'lt' => ['lt', 'Linkėjimai,', 'nukopijuokite šį adresą į naršyklę', 'Visos teisės saugomos.', 'Atsisakyti visų laiškų'],
            'de' => ['de', 'Viele Grüße,', 'kopiere diese Adresse in deinen Browser', 'Alle Rechte vorbehalten.', 'Von allen E-Mails abmelden'],
            'en' => ['en', 'Regards,', 'copy and paste the URL below', 'All rights reserved.', 'Unsubscribe from all emails'],
        ];
    }
}
