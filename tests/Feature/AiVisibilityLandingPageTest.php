<?php

namespace Tests\Feature;

use Tests\TestCase;

class AiVisibilityLandingPageTest extends TestCase
{
    public function test_ai_visibility_landing_pages_are_public(): void
    {
        foreach ([
            '/best-chore-apps-for-kids',
            '/alternatives/joon',
            '/alternatives/busykid',
            '/alternatives/homey',
            '/kids-reward-app-without-money',
        ] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Static/AiVisibilityLanding')
                    ->has('pageKey')
                    ->has('seo.canonical')
                );
        }
    }
}
