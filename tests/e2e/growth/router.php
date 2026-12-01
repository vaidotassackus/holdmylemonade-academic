<?php

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403);
    exit;
}
$public = realpath(getcwd().'/public');
$file = realpath($public.'/'.ltrim(rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/'));
if ($file && str_starts_with($file, $public.'/') && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
    return false;
}
[$app, $kernel, $runtime] = require __DIR__.'/bootstrap.php';
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
foreach (Illuminate\Support\Facades\Notification::sentNotifications() as $recipients) {
    foreach ($recipients as $notifications) {
        foreach ($notifications[App\Notifications\MagicLoginLinkNotification::class] ?? [] as $sent) {
            file_put_contents($runtime.'/mail-'.hash('sha256', $sent['notifiable']->email).'.json', json_encode([
                'url' => $sent['notification']->magicLink,
            ]));
        }
    }
}
$response->send();
$kernel->terminate($request, $response);
