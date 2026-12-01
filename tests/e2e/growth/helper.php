<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
[$app, $kernel, $runtime] = require __DIR__.'/bootstrap.php';
switch ($argv[1] ?? '') {
    case 'reset':
        file_put_contents($runtime.'/clock.txt', '2026-09-01T12:00:00Z');
        Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
        App\Models\User::factory()->create([
            'name' => 'Growth QA admin', 'email' => 'growth-admin@example.test',
            'password' => Illuminate\Support\Facades\Hash::make('growth-qa-password'),
            'is_admin' => true, 'family_id' => null,
        ]);
        break;
    case 'report':
        echo json_encode(app(App\Services\FamilyGrowthReportService::class)->build(
            Carbon\CarbonImmutable::now('Europe/Vilnius')->startOfDay(), 'Europe/Vilnius'
        ));
        break;
    case 'evidence':
        echo json_encode([
            'families' => Illuminate\Support\Facades\DB::table('families')->count(),
            'attributions' => Illuminate\Support\Facades\DB::table('family_campaign_attributions')->count(),
            'events' => Illuminate\Support\Facades\DB::table('family_growth_events')->select('event', 'provenance')->get(),
        ]);
        break;
    default:
        throw new RuntimeException('Unknown growth QA helper action.');
}
