<script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        var pixelId = @json(config('services.meta.pixel_id'));
        var loaded = false;
        var consentCookie = 'hml_meta_consent=accepted';

        function hasConsent() {
            return document.cookie.split('; ').indexOf(consentCookie) !== -1;
        }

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

        function installPixel() {
            if (loaded) return true;
            if (!pixelId || !hasConsent() || isNativeRuntime()) return false;

            !function(f,b,e,v,n,t,s)
            {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
            n.callMethod.apply(n,arguments):n.queue.push(arguments)};
            if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
            n.queue=[];t=b.createElement(e);t.async=!0;
            t.src=v;s=b.getElementsByTagName(e)[0];
            s.parentNode.insertBefore(t,s)}(window, document,'script',
            'https://connect.facebook.net/en_US/fbevents.js');

            window.fbq('set', 'autoConfig', false, pixelId);
            window.fbq('init', pixelId);
            loaded = true;

            return true;
        }

        function cleanParams(params) {
            var cleaned = {};
            var blocked = /(?:email|username|name|title|token|password|signature|hash|family_id|user_id|child_id)$/i;

            Object.entries(params || {}).forEach(function(entry) {
                var key = String(entry[0] || '');
                var value = entry[1];
                if (!key || blocked.test(key)) return;

                if (typeof value === 'boolean' || typeof value === 'number') {
                    cleaned[key] = value;
                    return;
                }

                if (typeof value === 'string' && value.trim() !== '') {
                    cleaned[key] = value.trim().slice(0, 120);
                }
            });

            return cleaned;
        }

        function mapEvent(name) {
            var events = {
                page_view: { name: 'PageView', standard: true },
                sign_up: { name: 'CompleteRegistration', standard: true },
                purchase_start: { name: 'InitiateCheckout', standard: true },
                purchase: { name: 'Purchase', standard: true },
                onboarding_completed: { name: 'HML_OnboardingCompleted', standard: false },
                onboarding_child_created: { name: 'HML_OnboardingChildCreated', standard: false },
                onboarding_goal_created: { name: 'HML_OnboardingGoalCreated', standard: false },
                onboarding_award_created: { name: 'HML_OnboardingAwardCreated', standard: false },
                child_created: { name: 'HML_ChildCreated', standard: false },
                goal_created: { name: 'HML_GoalCreated', standard: false },
                award_created: { name: 'HML_AwardCreated', standard: false },
                first_family_win: { name: 'HML_FirstFamilyWin', standard: false },
                starter_pack_installed: { name: 'HML_StarterPackInstalled', standard: false },
                article_routine_activated: { name: 'HML_ArticleRoutineActivated', standard: false },
                smart_goal_activated: { name: 'HML_SmartGoalActivated', standard: false },
            };

            return events[name] || null;
        }

        window.hmlMetaPageView = function() {
            if (!installPixel() || typeof window.fbq !== 'function') return false;
            window.fbq('track', 'PageView');
            return true;
        };

        window.hmlMetaTrack = function(name, params, eventId) {
            var mapped = mapEvent(name);
            if (!mapped || !installPixel() || typeof window.fbq !== 'function') return false;

            var options = eventId ? { eventID: eventId } : undefined;
            if (mapped.standard) {
                window.fbq('track', mapped.name, cleanParams(params || {}), options);
            } else {
                window.fbq('trackCustom', mapped.name, cleanParams(params || {}), options);
            }

            return true;
        };

        window.hmlGrantMetaConsent = function() {
            if (installPixel()) {
                window.hmlMetaPageView();
            }
        };

        window.hmlDenyMetaConsent = function() {};
    })();
</script>
