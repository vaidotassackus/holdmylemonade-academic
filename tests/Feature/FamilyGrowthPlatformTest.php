<?php

namespace Tests\Feature;

use App\Services\FamilyGrowthRecorder;
use Illuminate\Http\Request;
use Tests\TestCase;

class FamilyGrowthPlatformTest extends TestCase
{
    private function platform(array $headers = [], string $uri = '/api/v1/goals'): string
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return FamilyGrowthRecorder::platformFor(Request::create($uri, 'POST', [], [], [], $server));
    }

    public function test_native_v2_apps_and_widgets_are_told_apart_from_the_web_by_their_client_header(): void
    {
        $iosAgent = 'Hold%20My%20Lemonade/46 CFNetwork/3860.100.1 Darwin/25.1.0';
        $this->assertSame('ios_v2', $this->platform(['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'User-Agent' => $iosAgent]));
        $this->assertSame('android_v2', $this->platform(['X-HML-Client' => 'HoldMyLemonadeNative/android', 'User-Agent' => 'okhttp/4.12.0']));
        $this->assertSame('android_v2', $this->platform(['X-HML-Client' => 'HoldMyLemonadeNative/android-widget']));
        // Without the header the same User-Agent is not recognised: it stays web, as before.
        $this->assertSame('web', $this->platform(['User-Agent' => $iosAgent]));
    }

    public function test_v1_app_web_and_unknown_apps_keep_their_previous_labels(): void
    {
        $this->assertSame('ios', $this->platform(['User-Agent' => 'Mozilla/5.0 (iPhone) HoldMyLemonadeApp/ios']));
        $this->assertSame('android', $this->platform([], '/api/v1/goals?hml_source=android_app'));
        $this->assertSame('native_unknown', $this->platform(['X-HML-Client' => 'app']));
        $this->assertSame('native_unknown', $this->platform([], '/api/v1/goals?hml_source=native_app'));
        $this->assertSame('web', $this->platform(['User-Agent' => 'Mozilla/5.0 (Macintosh) Firefox/145.0']));
    }
}
