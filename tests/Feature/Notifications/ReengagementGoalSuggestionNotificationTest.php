<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\ReengagementGoalSuggestionNotification;
use Tests\TestCase;

class ReengagementGoalSuggestionNotificationTest extends TestCase
{
    public function test_lithuanian_parent_email_uses_natural_copy_without_inflecting_the_child_name(): void
    {
        $parent = User::factory()->make([
            'id' => 2,
            'name' => 'Vakaris',
            'role' => 'parent',
            'last_locale' => 'lt',
        ]);

        $mail = (new ReengagementGoalSuggestionNotification(
            inactiveDays: 3,
            goalTitle: '15 minučių skaitymo',
            lemo: 2,
            path: '/web-goals?create=1',
            childName: 'Afigenijus',
        ))->toMail($parent);

        $this->assertSame('Mažas tikslas sugrįžti į ritmą', $mail->subject);
        $this->assertSame('Labas, Vakaris!', $mail->greeting);
        $this->assertContains(
            'Po kelių ramesnių dienų pradėkime nuo mažo žingsnio. Afigenijus gali išbandyti šį tikslą:',
            $mail->introLines,
        );
        $this->assertContains('„15 minučių skaitymo“ · +2 🍋', $mail->introLines);
        $this->assertSame('Pridėti šį tikslą', $mail->actionText);
    }
}
