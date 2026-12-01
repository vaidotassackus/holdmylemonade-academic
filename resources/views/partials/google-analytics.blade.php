{{-- GA4 + Consent Mode v2 (native app WebView: fully disabled) --}}
<script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var gaId = @json(config('services.ga.measurement_id'));

        function isNativeRuntime() {
            try {
                var source = new URLSearchParams(window.location.search || '').get('hml_source');
                if (source === 'native_app' || source === 'ios_app' || source === 'android_app') return true;
            } catch (e) {}

            try {
                if (/HoldMyLemonadeApp\/(?:ios|android)/i.test(navigator.userAgent || '')) return true;
            } catch (e) {}

            try {
                if (window.HML_IS_NATIVE_APP || window.Capacitor?.isNativePlatform?.()) return true;
            } catch (e) {}

            return false;
        }

        if (!gaId || isNativeRuntime()) {
            return;
        }

        window.HML_GA_ID = gaId;

        // Queue consent and early Vue events before the deferred network script loads.
        window.dataLayer = window.dataLayer || [];
        function gtag(){ window.dataLayer.push(arguments); }
        window.gtag = gtag;

        // Consent Mode v2: pagal Apple guidelines default = denied
        gtag('consent', 'default', {
            'ad_storage': 'denied',
            'analytics_storage': 'denied',
            'ad_user_data': 'denied',
            'ad_personalization': 'denied',
            'wait_for_update': 500
        });

        // Full-page sign-in redirects can land in layouts without CookieConsent.
        // Restore only an explicit saved acceptance before any page/event config.
        try {
            if (window.localStorage.getItem('hml_cookie_consent_v1') === 'accepted') {
                gtag('consent', 'update', {
                    'ad_storage': 'granted',
                    'analytics_storage': 'granted',
                    'ad_user_data': 'granted',
                    'ad_personalization': 'granted'
                });
            }
        } catch (e) {}

        gtag('js', new Date());
        gtag('config', gaId, {
            'anonymize_ip': true,
            'send_page_view': false
        });

        gtag('config', 'AW-17927605550', { 'send_page_view': false });

        function sanitizedPageData() {
            var url = new URL(window.location.href);
            var sensitiveKey = /(?:^|_)(?:token|code|state|signature|email|hash|password|challenge|verification|invite|invitation|ref|expires)(?:_|$)/i;
            var pathname = url.pathname
                .replace(/^\/reset-password\/[^/?#]+/i, '/reset-password/:token')
                .replace(/^\/verify-email\/[^/?#]+\/[^/?#]+/i, '/verify-email/:id/:hash');

            Array.from(url.searchParams.keys()).forEach(function (key) {
                var normalizedKey = String(key || '')
                    .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
                    .replace(/[^a-z0-9]+/gi, '_');
                if (sensitiveKey.test(normalizedKey)) {
                    url.searchParams.delete(key);
                }
            });

            var search = url.searchParams.toString();
            var pagePath = pathname + (search ? '?' + search : '');

            return {
                location: url.origin + pagePath,
                path: pagePath
            };
        }

        // 3) Helperis: SPA page_view
        window.gaSendPageView = function () {
            try {
                var page = sanitizedPageData();
                gtag('event', 'page_view', {
                    client_type: 'web',
                    page_title: document?.title,
                    page_location: page.location,
                    page_path: page.path,
                });
            } catch (e) {}
        };

        // 4) Consent valdymui (cookie banner arba settings)
        window.gaGrantAnalytics = function () {
            try {
                gtag('consent', 'update', { 'analytics_storage': 'granted' });
                window.gaSendPageView();
            } catch (e) {}
        };

        window.gaDenyAnalytics = function () {
            try {
                gtag('consent', 'update', {
                    'analytics_storage': 'denied',
                    'ad_storage': 'denied',
                    'ad_user_data': 'denied',
                    'ad_personalization': 'denied'
                });
            } catch (e) {}
        };

        var loaded = false;
        function loadGA() {
            if (loaded || isNativeRuntime()) return;
            loaded = true;

            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(gaId);
            document.head.appendChild(s);
        }

        // Vue signals after its first painted frame. Keep early events queued.
        var scheduled = false;
        function scheduleGA() {
            if (scheduled) return;
            scheduled = true;
            if ('requestIdleCallback' in window) {
                requestIdleCallback(loadGA, { timeout: 3000 });
            } else {
                setTimeout(loadGA, 100);
            }
        }
        window.addEventListener('hml:app-ready', scheduleGA, { once: true });
        // Retain analytics when an asset fails or the app never mounts.
        setTimeout(scheduleGA, 10000);
    })();
</script>
