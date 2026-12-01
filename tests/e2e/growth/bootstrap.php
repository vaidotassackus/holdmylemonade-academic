<?php

// Loaded only by the local QA router / CLI helper, never by production routes.
$runtime = realpath((string) getenv('HML_GROWTH_QA_DIR'));
if (getenv('APP_ENV') !== 'testing' || ! $runtime
    || dirname($runtime) !== realpath(sys_get_temp_dir())
    || ! str_starts_with(basename($runtime), 'hml-growth-qa-')
    || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== $runtime.'/database.sqlite') {
    throw new RuntimeException('Refusing to run outside the isolated growth QA database.');
}
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->useEnvironmentPath($runtime); // Do not load either project's real .env.
$kernel = $app->make(PHP_SAPI === 'cli' ? Illuminate\Contracts\Console\Kernel::class : Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
if (config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== $runtime.'/database.sqlite'
    || config('database.connections.sqlite.url')) {
    throw new RuntimeException('Growth QA database configuration is not isolated.');
}
$application = getenv('HML_GROWTH_APP');
config([
    'session.files' => $runtime.'/'.$application.'-sessions',
    'view.compiled' => $runtime.'/'.$application.'-views',
    'services.admin_notifications.email' => null,
]);
$clock = is_file($runtime.'/clock.txt') ? trim(file_get_contents($runtime.'/clock.txt')) : '2026-09-01T12:00:00Z';
Illuminate\Support\Carbon::setTestNow($clock);
Carbon\CarbonImmutable::setTestNow($clock);
Illuminate\Support\Facades\Notification::fake();
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Http::preventStrayRequests();

return [$app, $kernel, $runtime];
