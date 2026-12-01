import '../css/app.css'
// The v3 look: tokens and parts. After app.css, so its dark overrides do not reach it.
import '../css/v3.css'
import './bootstrap'

import { createApp, h } from 'vue'
import { createInertiaApp, router as inertiaRouter } from '@inertiajs/vue3'

// Ziggy
import { route, ZiggyVue } from 'ziggy-js'

// i18n
import i18n, { loadLocale, setLocale } from './i18n'
import { getRevenueCatBridge, syncRevenueCatUser } from './utils/revenuecat'
import { syncAppBridgeToken } from './utils/appBridgeToken'
import { trackEvent } from './utils/analytics'
import { initializeWebVitals } from './utils/webVitals'
import { holdMyIOPath, sanitizeAnalyticsLocation, sanitizeAnalyticsPath } from './utils/analyticsUrl'
import { isNativeApp } from './utils/isNativeApp'
import { initializeNativeAnalytics, setNativeAnalyticsEligibility } from './utils/nativeAnalytics'

// iOS detection
import { isIosInApp } from './utils/isIosInApp'

// Celebration sounds (initializes global functions)
import './utils/useSounds'

// Deep links (Universal Links / App Links)
import './utils/useDeepLinks'

// iOS flag (naudojam GA blokavimui)
const IS_IOS_APP = typeof window !== 'undefined' ? isIosInApp() : false
const IS_NATIVE_APP = typeof window !== 'undefined' ? isNativeApp() : false
if (typeof window !== 'undefined') {
    window.HML_IS_IOS_APP = IS_IOS_APP
    window.HML_IS_NATIVE_APP = IS_NATIVE_APP
    initializeNativeAnalytics()
    // Hold My IO cleans every path it reads from location by itself (events sent before the first
    // page view, such as client_asset_stale_reload) with the same rule as our page views.
    try { window.HoldMyIO?.setPathFilter?.(holdMyIOPath) } catch {}
}

/* ---------------- Theme (light/dark) ---------------- */
const THEME_STORAGE_KEY = 'hml_theme_preference'
const THEME_OPTIONS = ['light', 'dark']

function applyTheme (theme) {
    if (typeof document === 'undefined') return
    document.documentElement.classList.toggle('dark', theme === 'dark')
    document.documentElement.setAttribute('data-theme', theme)
}

function getThemePreference () {
    if (typeof window === 'undefined') return 'light'
    try {
        const stored = window.localStorage.getItem(THEME_STORAGE_KEY)
        return THEME_OPTIONS.includes(stored) ? stored : 'light'
    } catch {
        return 'light'
    }
}

function resolveTheme (preference) {
    return preference
}

function setThemePreference (preference) {
    const normalized = THEME_OPTIONS.includes(preference) ? preference : 'light'
    try {
        window.localStorage.setItem(THEME_STORAGE_KEY, normalized)
    } catch {}
    applyTheme(resolveTheme(normalized))
    return normalized
}

function syncThemeFromPreference () {
    applyTheme(resolveTheme(getThemePreference()))
}

if (typeof window !== 'undefined') {
    syncThemeFromPreference()
    window.HML_SET_THEME_PREFERENCE = setThemePreference
    window.HML_GET_THEME_PREFERENCE = getThemePreference
    window.HML_APPLY_LIGHT_THEME = () => applyTheme('light')

    // Attempt to sync Siri app token for native app
    syncAppBridgeToken()
}

const ASSET_RELOAD_MARKER_KEY = 'hml_asset_reload_marker'

function shouldReloadForAssetIssue (kind) {
    if (typeof window === 'undefined') return false

    try {
        const raw = window.sessionStorage.getItem(ASSET_RELOAD_MARKER_KEY)
        if (!raw) return true

        const marker = JSON.parse(raw)
        if (
            marker &&
            marker.path === window.location.pathname &&
            Number(marker.at) > 0 &&
            (Date.now() - Number(marker.at)) < 15000
        ) {
            return false
        }
    } catch {}

    return true
}

function reloadForAssetIssue (kind, details = {}) {
    if (typeof window === 'undefined') return
    if (!shouldReloadForAssetIssue(kind)) return

    try {
        window.sessionStorage.setItem(ASSET_RELOAD_MARKER_KEY, JSON.stringify({
            kind,
            path: window.location.pathname,
            at: Date.now(),
        }))
    } catch {}

    trackEvent('client_asset_stale_reload', {
        kind,
        source: details.source || null,
        message: details.message || null,
    })

    window.setTimeout(() => {
        const url = new URL(window.location.href)
        url.searchParams.set('_v', String(Date.now()))
        window.location.replace(url.toString())
    }, 50)
}

function getUserTimezone () {
    if (typeof window === 'undefined' || typeof Intl === 'undefined') {
        return null
    }

    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || null
    } catch {
        return null
    }
}

if (typeof window !== 'undefined' && window.axios) {
    const tz = getUserTimezone()
    if (tz) {
        window.axios.defaults.headers.common['X-User-Timezone'] = tz
    }
    window.axios.defaults.headers.common['X-HML-Client'] = IS_NATIVE_APP ? 'app' : 'web'
}

if (typeof window !== 'undefined') {
    window.addEventListener('vite:preloadError', (event) => {
        event?.preventDefault?.()

        reloadForAssetIssue('vite_preload_error', {
            message:
                event?.payload?.message ||
                event?.reason?.message ||
                'vite preload error',
        })
    })

    window.addEventListener('error', (event) => {
        const target = event?.target
        const source = target?.src || target?.href || ''
        const message = event?.message || event?.error?.message || ''

        const isMissingBuildAsset =
            typeof source === 'string' &&
            source.includes('/build/assets/')

        const isChunkLoadError =
            typeof message === 'string' &&
            /Loading chunk|Importing a module script failed|Failed to fetch dynamically imported module/i.test(message)

        if (!isMissingBuildAsset && !isChunkLoadError) {
            return
        }

        reloadForAssetIssue('asset_load_error', {
            source: source || null,
            message: message || null,
        })
    }, true)
}

function syncRuntimeZiggyLocation () {
    if (typeof window === 'undefined' || !window.Ziggy) return

    window.Ziggy.location = window.location.href
    window.Ziggy.url = window.location.origin
    window.Ziggy.port = window.location.port ? Number(window.location.port) : null
}

/* ----------- XSRF headeris ----------- */
function getXsrfFromCookie () {
    try {
        const c = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))
        return c ? decodeURIComponent(c.split('=')[1]) : ''
    } catch {
        return ''
    }
}

function toSameOriginRouteValue (value) {
    if (typeof value !== 'string' || !value) return value
    if (typeof window === 'undefined') return value

    try {
        const parsed = new URL(value, window.location.origin)
        if (parsed.origin !== window.location.origin) {
            return `${parsed.pathname || '/'}${parsed.search || ''}${parsed.hash || ''}`
        }

        return value
    } catch {
        return value
    }
}

function buildRuntimeZiggy (pageProps = {}) {
    if (typeof window === 'undefined') {
        return pageProps?.ziggy || null
    }

    const sharedZiggy = pageProps?.ziggy || {}

    return {
        ...sharedZiggy,
        url: window.location.origin,
        port: window.location.port ? Number(window.location.port) : null,
        location: window.location.href,
    }
}

inertiaRouter.on('before', (event) => {
    const token = getXsrfFromCookie()
    const tz = getUserTimezone()
    if (!event?.detail?.visit?.headers) {
        event.detail.visit.headers = {}
    }
    if (token) {
        event.detail.visit.headers['X-XSRF-TOKEN'] = token
    }
    if (tz) {
        event.detail.visit.headers['X-User-Timezone'] = tz
    }
    event.detail.visit.headers['X-HML-Client'] = IS_NATIVE_APP ? 'app' : 'web'
})

/* ----------- Device token (WebView) ----------- */
const DEVICE_TOKEN_REQUEST_STORAGE_KEY = 'hml_device_token_requested_at'
const DEVICE_TOKEN_REQUEST_EVERY_MS = 10 * 60 * 1000

function normalizeDevicePayload (payload = {}) {
    const cachedPayload = getLastDeviceTokenPayload()
    const token =
        payload.token ||
        payload.device_token ||
        payload.deviceToken ||
        window.HML_DEVICE_TOKEN ||
        cachedPayload?.token
    if (!token) {
        return null
    }

    return {
        token,
        platform:
            payload.platform ||
            payload.device_platform ||
            payload.devicePlatform ||
            window.HML_DEVICE_PLATFORM ||
            cachedPayload?.platform,
        device_id:
            payload.device_id ||
            payload.deviceId ||
            window.HML_DEVICE_ID ||
            cachedPayload?.device_id,
        app_version:
            payload.app_version ||
            payload.appVersion ||
            window.HML_APP_VERSION ||
            cachedPayload?.app_version,
        timezone:
            payload.timezone ||
            payload.timeZone ||
            getUserTimezone() ||
            cachedPayload?.timezone,
    }
}

function markDeviceTokenSent (token) {
    try {
        localStorage.setItem('hml_device_token_last', token)
    } catch {}
}

function getLastDeviceTokenPayload () {
    try {
        const raw = localStorage.getItem('hml_device_token_last_payload')
        return raw ? JSON.parse(raw) : null
    } catch {
        return null
    }
}

function getLastDeviceTokenUserId () {
    try {
        return localStorage.getItem('hml_device_token_last_user_id')
    } catch {
        return null
    }
}

function setLastDeviceTokenUserId (userId) {
    try {
        if (userId) {
            localStorage.setItem('hml_device_token_last_user_id', String(userId))
        } else {
            localStorage.removeItem('hml_device_token_last_user_id')
        }
    } catch {}
}

function setLastDeviceTokenPayload (payload) {
    try {
        localStorage.setItem('hml_device_token_last_payload', JSON.stringify({
            token: payload.token,
            platform: payload.platform || null,
            device_id: payload.device_id || null,
            app_version: payload.app_version || null,
            timezone: payload.timezone || null,
        }))
    } catch {}
}

function shouldRequestNativeDeviceToken () {
    if (typeof window === 'undefined' || !isNativeApp()) return false
    if (!window.HML_IS_AUTH) return false

    const userId = window.HML_USER_ID || 'unknown'
    try {
        const raw = window.sessionStorage.getItem(DEVICE_TOKEN_REQUEST_STORAGE_KEY)
        const last = raw ? JSON.parse(raw) : null
        if (
            last &&
            String(last.user_id || '') === String(userId) &&
            Number(last.at) > 0 &&
            Date.now() - Number(last.at) < DEVICE_TOKEN_REQUEST_EVERY_MS
        ) {
            return false
        }
    } catch {}

    return true
}

function markNativeDeviceTokenRequested () {
    try {
        window.sessionStorage.setItem(DEVICE_TOKEN_REQUEST_STORAGE_KEY, JSON.stringify({
            user_id: window.HML_USER_ID || null,
            at: Date.now(),
        }))
    } catch {}
}

function postToNativeBridge (payload) {
    const json = JSON.stringify(payload)

    const call = (fn, arg = payload) => {
        try {
            if (typeof fn === 'function') {
                fn(arg)
                return true
            }
        } catch {}
        return false
    }
    const invoke = (target, method, arg = payload) => {
        try {
            if (target && typeof target[method] === 'function') {
                target[method](arg)
                return true
            }
        } catch {}
        return false
    }

    let sent = false
    sent = call(window.HML_REQUEST_DEVICE_TOKEN) || sent
    sent = call(window.HML_GET_DEVICE_TOKEN) || sent
    sent = call(window.HML_REFRESH_DEVICE_TOKEN) || sent

    try {
        window.webkit?.messageHandlers?.hmlDeviceToken?.postMessage(payload)
        sent = true
    } catch {}
    try {
        window.webkit?.messageHandlers?.hmlBridge?.postMessage(payload)
        sent = true
    } catch {}
    try {
        window.webkit?.messageHandlers?.hmlNative?.postMessage(payload)
        sent = true
    } catch {}

    sent = invoke(window.HMLBridge, 'requestDeviceToken', payload) || sent
    sent = invoke(window.HMLBridge, 'postMessage', json) || sent
    sent = invoke(window.HMLAndroid, 'postMessage', json) || sent
    sent = invoke(window.Android, 'postMessage', json) || sent
    sent = invoke(window.Android, 'notify', json) || sent
    sent = invoke(window.Capacitor?.Plugins?.HMLBridge, 'requestDeviceToken', payload) || sent
    sent = invoke(window.Capacitor?.Plugins?.HMLBridge, 'notify', payload) || sent

    try {
        window.dispatchEvent(new CustomEvent('hml-request-device-token', { detail: payload }))
        sent = true
    } catch {}

    return sent
}

function requestNativeDeviceToken (reason = 'auth', options = {}) {
    if (typeof window === 'undefined' || !isNativeApp() || !window.HML_IS_AUTH) return false
    if (!options.force && !shouldRequestNativeDeviceToken()) return false

    const payload = {
        type: 'HML_REQUEST_DEVICE_TOKEN',
        reason,
        user_id: window.HML_USER_ID || null,
        family_id: window.HML_FAMILY_ID || null,
    }

    const sent = postToNativeBridge(payload)
    if (!options.force) {
        markNativeDeviceTokenRequested()
    }

    return sent
}

function syncDeviceTokenAfterAuth (reason = 'auth') {
    registerDeviceToken({}, {
        isAuthenticated: window.HML_IS_AUTH,
        csrfToken: window.HML_CSRF_TOKEN,
    })

    if (!window.HML_IS_AUTH) return

    const requestedNativeToken = requestNativeDeviceToken(reason)

    ;[500, 1500, 4000].forEach((delay) => {
        window.setTimeout(() => {
            if (requestedNativeToken) {
                requestNativeDeviceToken(`${reason}_retry`, { force: true })
            }
            registerDeviceToken({}, {
                isAuthenticated: window.HML_IS_AUTH,
                csrfToken: window.HML_CSRF_TOKEN,
            })
        }, delay)
    })
}

async function registerDeviceToken (payload = {}, options = {}) {
    const normalized = normalizeDevicePayload(payload)
    if (!normalized || !normalized.token || !normalized.platform) {
        return
    }

    const isAuthenticated =
        options.isAuthenticated ??
        (typeof window !== 'undefined' ? window.HML_IS_AUTH : null)
    if (isAuthenticated === false) {
        return
    }

    const currentUserId = typeof window !== 'undefined' ? window.HML_USER_ID : null
    const lastUserId = getLastDeviceTokenUserId()
    const lastPayload = getLastDeviceTokenPayload()
    if (
        currentUserId &&
        lastUserId &&
        String(currentUserId) === String(lastUserId) &&
        lastPayload &&
        lastPayload.token === normalized.token &&
        lastPayload.platform === normalized.platform &&
        lastPayload.device_id === (normalized.device_id || null) &&
        lastPayload.app_version === (normalized.app_version || null) &&
        lastPayload.timezone === (normalized.timezone || null)
    ) {
        return
    }

    let csrf = options.csrfToken || (typeof window !== 'undefined' ? window.HML_CSRF_TOKEN : '')
    if (!csrf) {
        csrf = getXsrfFromCookie()
    }
    if (!csrf) {
        try {
            const response = await fetch('/_csrf-json', {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            })
            const data = await response.json()
            csrf = data?.token || ''
        } catch {
            csrf = ''
        }
    }
    if (!csrf) {
        return
    }

    try {
        const response = await fetch('/device-tokens', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-XSRF-TOKEN': getXsrfFromCookie(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify(normalized),
        })
        if (response.ok) {
            markDeviceTokenSent(normalized.token)
            setLastDeviceTokenPayload(normalized)
            setLastDeviceTokenUserId(currentUserId)
        } else {
            if (response.status === 419) {
                setTimeout(() => registerDeviceToken(normalized), 1500)
            }
        }
    } catch {}
}

if (typeof window !== 'undefined') {
    window.HML_REGISTER_DEVICE = (payload) => registerDeviceToken(payload)
    window.addEventListener('hml-device-token', (event) => {
        if (event?.detail) {
            registerDeviceToken(event.detail)
        }
    })
}

/* ---------------- User activity heartbeat ---------------- */
const ACTIVITY_HEARTBEAT_EVERY_MS = 5 * 60 * 1000
let lastActivityHeartbeatAt = 0

function sendActivityHeartbeat () {
    if (typeof window === 'undefined' || !window.HML_IS_AUTH) return
    if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return

    const now = Date.now()
    if (now - lastActivityHeartbeatAt < ACTIVITY_HEARTBEAT_EVERY_MS) return

    lastActivityHeartbeatAt = now
    window.axios?.post('/activity/heartbeat').catch(() => {})
}

if (typeof window !== 'undefined') {
    window.addEventListener('focus', sendActivityHeartbeat)
    window.addEventListener('pageshow', sendActivityHeartbeat)

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            sendActivityHeartbeat()
        }
    })

    window.setInterval(sendActivityHeartbeat, ACTIVITY_HEARTBEAT_EVERY_MS)
}

/* ---------------- GA4 page_view ---------------- */
function sendGaPageView () {
    if (IS_NATIVE_APP) {
        trackEvent('page_view', {
            page_path: sanitizeAnalyticsPath(window.location.href),
            page_title: document.title || undefined,
        })
        return
    }

    try { window.HoldMyIO?.page(holdMyIOPath(window.location.href)) } catch {}

    if (typeof window.gtag !== 'function') return

    window.gtag('event', 'page_view', {
        client_type: 'web',
        page_location: sanitizeAnalyticsLocation(window.location.href),
        page_path: sanitizeAnalyticsPath(window.location.href),
        page_title: document.title || undefined,
    })
}

function sendMetaPageView () {
    if (IS_NATIVE_APP || typeof window.hmlMetaPageView !== 'function') return

    try {
        window.hmlMetaPageView()
    } catch {}
}

/* ---------------- Inertia App ---------------- */
const pages = import.meta.glob('./Pages/**/*.vue')

// Fetch translations alongside the page chunk, before setup waits for either.
Promise.all([loadLocale('en'), loadLocale(document.documentElement.lang)]).catch(() => {})

function syncNativeAnalyticsAccess(pageProps = {}) {
    const role = pageProps?.auth?.user?.role ?? pageProps?.user?.role ?? null
    const familyAnalyticsEnabled = pageProps?.auth?.family?.native_analytics_enabled
    const eligible = ['parent', 'kid'].includes(role)
        && Boolean(pageProps?.auth?.user?.family_id ?? pageProps?.user?.family_id)

    setNativeAnalyticsEligibility(
        eligible,
        familyAnalyticsEnabled !== false,
    )
}

createInertiaApp({
    // Home, static and SEO titles already name the brand, so don't add it twice.
    title: (title) => {
        if (!title) return 'Hold My Lemonade'
        return title.includes('Hold My Lemonade') ? title : `${title} | Hold My Lemonade`
    },
    resolve: (name) => {
        const page = pages[`./Pages/${name}.vue`]
        if (!page) {
            throw new Error(`Page not found: ./Pages/${name}.vue`)
        }
        return page()
    },
    async setup({ el, App, props, plugin }) {
        // i18n locale
        const initialLocale =
            props?.initialPage?.props?.locale ||
            props?.page?.props?.locale ||
            'en'

        await setLocale(initialLocale)

        const ziggyConfig = buildRuntimeZiggy(
            props?.initialPage?.props || props?.page?.props || {}
        )

        const app = createApp({ render: () => h(App, props) })
        app.use(plugin)
        app.use(ZiggyVue, ziggyConfig)
        app.use(i18n)

        window.Ziggy = ziggyConfig
        syncRuntimeZiggyLocation()
        window.route = (name, params, absolute) => {
            syncRuntimeZiggyLocation()
            const resolved = route(name, params, absolute, window.Ziggy)
            return typeof resolved === 'string' ? toSameOriginRouteValue(resolved) : resolved
        }
        window.HML_IS_AUTH = Boolean(props?.initialPage?.props?.isAuthenticated)
        window.HML_CSRF_TOKEN = props?.initialPage?.props?.csrf_token || ''
        window.HML_USER_ID = props?.initialPage?.props?.auth?.user?.id || null
        window.HML_FAMILY_ID = props?.initialPage?.props?.auth?.user?.family_id || null
        syncNativeAnalyticsAccess(props?.initialPage?.props)
        syncThemeFromPreference()
        window.HML_RC = getRevenueCatBridge()
        window.notifyNative = (message) => {
            const payload = { message }
            const json = JSON.stringify(payload)

            // iOS WebKit bridge
            try {
                window.webkit?.messageHandlers?.hmlConsole?.postMessage(payload)
                return
            } catch (e) {}

            // Android WebView bridges (string payloads are most common)
            try {
                window.HMLAndroid?.postMessage?.(json)
                return
            } catch (e) {}
            try {
                window.Android?.postMessage?.(json)
                return
            } catch (e) {}
            try {
                window.Android?.notify?.(json)
                return
            } catch (e) {}

            // Capacitor plugin bridge (if provided by native wrapper)
            try {
                window.Capacitor?.Plugins?.HMLBridge?.notify?.(payload)
            } catch (e) {}
        }

        app.mount(el)
        requestAnimationFrame(() => requestAnimationFrame(() => {
            window.dispatchEvent(new Event('hml:app-ready'))
            initializeWebVitals(props?.initialPage?.component).catch(() => {})
        }))

        // pirmas page_view
        sendGaPageView()
        sendMetaPageView()

        // WebView: register device token if wrapper injected it, or request it from native.
        syncDeviceTokenAfterAuth('initial_mount')

        if (window.HML_IS_AUTH) {
            syncRevenueCatUser(window.HML_USER_ID)
        }
    },
})

inertiaRouter.on('success', (event) => {
    syncRuntimeZiggyLocation()

    const page = event.detail?.page
    if (!page?.props) {
        return
    }

    // Update i18n locale on navigation
    const newLocale = page.props.locale
    if (newLocale && i18n.global.locale.value !== newLocale) {
        setLocale(newLocale).catch(console.error)
    }

    window.HML_IS_AUTH = Boolean(page.props.isAuthenticated)
    window.HML_CSRF_TOKEN = page.props.csrf_token || ''
    window.HML_USER_ID = page.props?.auth?.user?.id || null
    window.HML_FAMILY_ID = page.props?.auth?.user?.family_id || null
    syncNativeAnalyticsAccess(page.props)
    syncThemeFromPreference()
    sendGaPageView()
    sendMetaPageView()

    if (window.HML_IS_AUTH) {
        // Register device token (non-blocking)
        syncDeviceTokenAfterAuth('navigation')

        // Sync RevenueCat user
        syncRevenueCatUser(window.HML_USER_ID)
    } else {
        syncRevenueCatUser(null)
    }
})
