<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageLocaleTest extends TestCase
{
    public function test_english_home_page_is_marked_english_for_a_lithuanian_session(): void
    {
        $response = $this->withSession(['locale' => 'lt'])->get('/');

        $response->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertInertia(fn (Assert $page) => $page->component('Welcome')->where('locale', 'en'));

        $this->assertSame('lt', session('locale'), 'visiting the English home page must not change the saved language');
    }

    public function test_english_home_page_is_marked_english_for_a_lithuanian_browser(): void
    {
        $this->withHeader('Accept-Language', 'lt-LT,lt;q=0.9')
            ->get('/')
            ->assertOk()
            ->assertSee('<html lang="en">', false);
    }

    public function test_localized_home_pages_keep_their_own_language(): void
    {
        $this->withSession(['locale' => 'en'])->get('/lt')->assertOk()->assertSee('<html lang="lt">', false);
        $this->withSession(['locale' => 'en'])->get('/de')->assertOk()->assertSee('<html lang="de">', false);
    }
}
