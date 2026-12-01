<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LlmsContextTest extends TestCase
{
    public function test_it_publishes_ai_readable_product_context_files(): void
    {
        $this->assertTrue(File::exists(public_path('llms.txt')));
        $this->assertTrue(File::exists(public_path('llms-full.txt')));

        $this->assertStringContainsString('Hold My Lemonade', File::get(public_path('llms.txt')));
        $this->assertStringContainsString('kids reward app without money', File::get(public_path('llms.txt')));
        $this->assertStringContainsString('Joon', File::get(public_path('llms-full.txt')));
        $this->assertStringContainsString('BusyKid', File::get(public_path('llms-full.txt')));
        $this->assertStringContainsString('Homey', File::get(public_path('llms-full.txt')));
    }

    public function test_it_serves_the_short_llm_context_as_plain_text(): void
    {
        $this->get('/llms.txt')
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8')
            ->assertSee('Hold My Lemonade');
    }
}
