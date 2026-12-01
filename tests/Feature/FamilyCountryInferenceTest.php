<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Services\FamilyCountryInferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class FamilyCountryInferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_infers_country_from_header_timezone_or_locale(): void
    {
        $service = app(FamilyCountryInferenceService::class);

        $headerRequest = Request::create('/app', 'GET', server: [
            'HTTP_CF_IPCOUNTRY' => 'LT',
        ]);

        $this->assertSame([
            'country_code' => 'LT',
            'country_source' => 'geo_header',
        ], $service->infer($headerRequest, 'Europe/Berlin', 'de'));

        $this->assertSame([
            'country_code' => 'LT',
            'country_source' => 'timezone',
        ], $service->infer(Request::create('/app'), 'Europe/Vilnius', 'en'));

        $this->assertSame([
            'country_code' => 'DE',
            'country_source' => 'locale',
        ], $service->infer(Request::create('/app'), null, 'de'));
    }

    public function test_it_applies_country_to_family_without_user_choice(): void
    {
        $service = app(FamilyCountryInferenceService::class);
        $family = Family::query()->create([
            'name' => 'Country family',
            'default_locale' => 'en',
        ]);
        $user = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
        ]);

        $service->applyToUserFamily(Request::create('/app'), $user, 'Europe/Vilnius', 'en');

        $family->refresh();
        $this->assertSame('LT', $family->country_code);
        $this->assertSame('timezone', $family->country_source);
        $this->assertNotNull($family->country_inferred_at);

        $service->applyToUserFamily(Request::create('/app'), $user, null, 'de');

        $family->refresh();
        $this->assertSame('LT', $family->country_code);
        $this->assertSame('timezone', $family->country_source);

        $service->applyToUserFamily(
            Request::create('/app', 'GET', server: ['HTTP_CF_IPCOUNTRY' => 'US']),
            $user,
            'Europe/Vilnius',
            'en',
        );

        $family->refresh();
        $this->assertSame('US', $family->country_code);
        $this->assertSame('geo_header', $family->country_source);
    }

    public function test_repeated_inference_does_not_write_or_inspect_the_schema(): void
    {
        $family = Family::query()->create([
            'name' => 'Country family',
            'country_code' => 'LT',
            'country_source' => 'timezone',
            'country_inferred_at' => now()->subDay(),
        ]);
        $user = User::factory()->create(['family_id' => $family->id]);
        $user->setRelation('family', $family);
        $before = $family->refresh()->getAttributes();
        $connection = $family->getConnection();
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        app(FamilyCountryInferenceService::class)->applyToUserFamily(
            Request::create('/app'), $user, 'Europe/Vilnius', 'lt',
        );

        $queries = $connection->getQueryLog();
        $connection->disableQueryLog();
        $this->assertSame([], $queries);
        $this->assertSame($before, $family->fresh()->getAttributes());
    }

    public function test_more_reliable_source_can_upgrade_the_same_country(): void
    {
        $family = Family::query()->create([
            'name' => 'Country family', 'country_code' => 'LT', 'country_source' => 'locale',
        ]);
        $user = User::factory()->create(['family_id' => $family->id]);
        app(FamilyCountryInferenceService::class)->applyToUserFamily(
            Request::create('/app'), $user, 'Europe/Vilnius', 'lt',
        );
        $this->assertSame('timezone', $family->fresh()->country_source);
    }
}
