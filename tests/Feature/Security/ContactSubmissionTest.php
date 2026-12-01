<?php

namespace Tests\Feature\Security;

use App\Mail\ContactSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private array $message = ['name' => 'Test Parent', 'email' => 'parent@example.test', 'message' => 'Please help with a goal.'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_valid_contact_is_queued_and_can_render_as_plain_text(): void
    {
        $this->from('/contact')->post('/contact', $this->message)->assertRedirect('/contact');
        Mail::assertNothingSent();
        Mail::assertQueued(ContactSubmission::class, function (ContactSubmission $mail) {
            return $mail->hasTo('support@example.test')
                && $mail->senderEmail === 'parent@example.test'
                && str_contains($mail->render(), 'Please help with a goal.')
                && $mail->envelope()->replyTo[0]->address === 'parent@example.test';
        });
    }

    public function test_locale_switch_does_not_reset_the_ip_limit(): void
    {
        foreach (['/contact', '/lt/kontaktai', '/de/kontakt', '/contact', '/lt/kontaktai'] as $path) {
            $this->postJson($path, $this->message)->assertRedirect();
        }
        $this->postJson('/de/kontakt', $this->message)->assertStatus(429)->assertHeader('Retry-After');
        Mail::assertQueuedCount(5);
        $this->travel(61)->minutes();
        $this->postJson('/contact', $this->message)->assertRedirect();
        Mail::assertQueuedCount(6);
    }

    public function test_browser_limit_returns_a_form_error_instead_of_success(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact', $this->message)->assertRedirect();
        }
        $this->from('/contact')->post('/contact', $this->message)
            ->assertRedirect('/contact')->assertSessionHasErrors('message');
        Mail::assertQueuedCount(5);
    }

    public function test_invalid_and_honeypot_submissions_do_not_queue_mail(): void
    {
        $this->postJson('/contact', ['email' => 'invalid'])->assertUnprocessable();
        $this->post('/contact', $this->message + ['website' => 'https://spam.example'])->assertRedirect();
        Mail::assertNothingOutgoing();
    }

    public function test_cloudflare_clients_have_separate_limits_and_direct_clients_cannot_spoof_their_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.5'])
                ->withHeader('X-Forwarded-For', '192.0.2.10')->postJson('/contact', $this->message)->assertRedirect();
        }
        $this->withHeader('X-Forwarded-For', '192.0.2.10')->postJson('/contact', $this->message)->assertStatus(429);
        $this->withHeader('X-Forwarded-For', '192.0.2.11')->postJson('/contact', $this->message)->assertRedirect();

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
                ->withHeader('X-Forwarded-For', '198.51.100.'.($i + 1))->postJson('/contact', $this->message)->assertRedirect();
        }
        $this->withHeader('X-Forwarded-For', '198.51.100.99')->postJson('/contact', $this->message)->assertStatus(429);
        Mail::assertQueuedCount(11);
    }

    public function test_global_limit_caps_distributed_submissions(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])->postJson('/contact', $this->message)->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])->postJson('/contact', $this->message)->assertStatus(429);
        Mail::assertQueuedCount(60);
    }
}
