<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Support\DemoFamily;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class DemoLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_lithuanian_visitor_lands_in_the_lithuanian_demo_family(): void
    {
        $this->seedDemoFamilies();

        $this->get('/lt')->assertOk();
        $this->get('/demo/start/kid')->assertRedirect('/app');

        $this->assertSame('Lukas', Auth::user()->name);
    }

    public function test_german_visitor_lands_in_the_german_demo_family(): void
    {
        $this->seedDemoFamilies();

        $this->get('/de')->assertOk();
        $this->get('/demo/start/parent')->assertRedirect('/app');

        $this->assertSame('Stefan', Auth::user()->name);
    }

    public function test_english_visitor_still_lands_in_the_original_family(): void
    {
        $this->seedDemoFamilies();

        $this->get('/demo/start/kid')->assertRedirect('/app');

        $this->assertSame('Mike', Auth::user()->name);
    }

    public function test_language_without_a_seeded_demo_falls_back_to_english(): void
    {
        // Only the English family exists, as it would right after a deploy but
        // before the seeder has run.
        $this->seedDemoFamilies(only: ['en']);

        $this->get('/lt')->assertOk();
        $this->get('/demo/start/kid')->assertRedirect('/app');

        $this->assertSame('Mike', Auth::user()->name, 'a public page must not 404 because a demo family is missing');
    }

    public function test_every_locale_has_its_own_addresses(): void
    {
        $all = DemoFamily::allEmails();

        $this->assertSame($all, array_unique($all), 'two locales sharing an address would collide in the seeder');
        $this->assertContains('demo@holdmylemonade.com', $all, 'the original address has to stay for existing rows');
    }

    private function seedDemoFamilies(array $only = DemoFamily::LOCALES): void
    {
        $names = ['en' => ['Jason', 'Mike'], 'lt' => ['Tomas', 'Lukas'], 'de' => ['Stefan', 'Jonas']];

        foreach ($only as $locale) {
            $family = Family::create([
                'name' => DemoFamily::familyName($locale),
                'default_locale' => $locale,
            ]);
            $emails = DemoFamily::emails($locale);

            User::factory()->create([
                'email' => $emails['parent'],
                'name' => $names[$locale][0],
                'role' => 'parent',
                'family_id' => $family->id,
            ]);

            User::factory()->create([
                'email' => $emails['kid'],
                'name' => $names[$locale][1],
                'role' => 'kid',
                'family_id' => $family->id,
            ]);
        }
    }
}
