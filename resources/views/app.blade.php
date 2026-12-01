@php
    $hmlSource = strtolower((string) request()->query('hml_source', ''));
    $hmlUserAgent = (string) request()->userAgent();
    $hmlIsNativeRequest = in_array($hmlSource, ['native_app', 'ios_app', 'android_app'], true)
        || preg_match('/HoldMyLemonadeApp\/(?:ios|android)/i', $hmlUserAgent) === 1;
    $hmlCanUseMetaTracking = ! $hmlIsNativeRequest && request()->user()?->isKid() !== true;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="csp-nonce" content="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
    <title inertia>{{ config('app.name', 'Hold My Lemonade') }}</title>

    {{-- Preconnect for third-party origins --}}
    @if(app()->environment('production') && !$hmlIsNativeRequest)
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    <link rel="preconnect" href="https://www.googletagmanager.com" crossorigin>
        @if($hmlCanUseMetaTracking && config('services.meta.pixel_id'))
    <link rel="dns-prefetch" href="https://connect.facebook.net">
    <link rel="preconnect" href="https://connect.facebook.net" crossorigin>
        @endif
    @endif

    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">

    <script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
        window.HML_IS_NATIVE_APP = @json($hmlIsNativeRequest);

        (function loadCapacitorBridge() {
            const isCapacitorOrigin = () => {
                if (window.location.protocol === 'capacitor:') {
                    return true
                }
                if (window.location.protocol === 'http:' && window.location.hostname === 'localhost' && window.location.port === '') {
                    return true
                }
                return false
            }

            if (!isCapacitorOrigin()) {
                return
            }

            const sources = [
                'capacitor://localhost/capacitor.js',
                'http://localhost/capacitor.js',
            ]

            function tryLoad(index) {
                if (index >= sources.length) {
                    return
                }
                const script = document.createElement('script')
                script.src = sources[index]
                script.onerror = () => tryLoad(index + 1)
                document.head.appendChild(script)
            }

            tryLoad(0)
        })()
    </script>

    {{-- Vite assets --}}
    {{-- Structured data, rendered server side so search engines do not have to
         run our JavaScript to see it. --}}
    @foreach(($page['props']['structuredData'] ?? []) as $hmlSchema)
        <script type="application/ld+json" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($hmlSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endforeach

    @unless($hmlIsNativeRequest)
        {{-- Hold My IO (our own analytics, EU): no cookies; page views and events are sent from app.js
             with cleaned paths. Before analytics consent visitors are only counted within a day. --}}
        <script src="https://holdmy.io/sdk/holdmyio.js" data-key="pk_live_hml-web_a23f71cbcfa31bb40505" data-spa="false" data-pageviews="false" defer nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @endunless
    @vite(['resources/css/app.css','resources/js/app.js'])

    {{-- Only the current page and its translations belong on the critical path. --}}
    @foreach(array_unique(['resources/js/Pages/'.($page['component'] ?? '').'.vue', 'resources/js/i18n/en.json', 'resources/js/i18n/'.app()->getLocale().'.json']) as $hmlModule)
        @php
            try {
                $hmlModuleUrl = Illuminate\Support\Facades\Vite::asset($hmlModule);
                $hmlOrigin = request()->getSchemeAndHttpHost();
                if (str_starts_with($hmlModuleUrl, $hmlOrigin.'/')) {
                    $hmlModuleUrl = substr($hmlModuleUrl, strlen($hmlOrigin));
                }
            } catch (Illuminate\Foundation\ViteException $exception) {
                $hmlModuleUrl = null;
            }
        @endphp
        @if($hmlModuleUrl)
            <link rel="modulepreload" href="{{ $hmlModuleUrl }}" crossorigin nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
        @endif
    @endforeach

    {{-- GA4 tik production'e --}}
    @if(app()->environment('production') && !$hmlIsNativeRequest && config('services.ga.measurement_id'))
        @include('partials.google-analytics')
    @endif

    @if(app()->environment('production') && $hmlCanUseMetaTracking && config('services.meta.pixel_id'))
        @include('partials.meta-pixel')
    @endif

</head>
<body class="font-sans antialiased bg-gray-50">
<div class="safe-area min-h-screen">
    @inertia
</div>
</body>
</html>
