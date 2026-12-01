import { isNativeApp } from './isNativeApp'
import { logNativeAnalyticsEvent } from './nativeAnalytics'
import { sanitizeAnalyticsLocation, sanitizeAnalyticsPath } from './analyticsUrl'

const HOLD_MY_IO_PERSONAL = /(?:^id$|_id$|_role$|email|username|name|title|token|path|location|url|href|^role$|^message$|transaction)/i

/** Event properties for Hold My IO: the same rule as for the native apps, nothing that could name anyone. */
export function holdMyIOProps(params = {}) {
    return Object.fromEntries(
        Object.entries(sanitizeParams(params))
            .filter(([key, value]) => !HOLD_MY_IO_PERSONAL.test(key) && ['string', 'number', 'boolean'].includes(typeof value))
            .slice(0, 25)
            .map(([key, value]) => [key, typeof value === 'string' ? value.slice(0, 100) : value])
    )
}
import { normalizeAnalyticsContext, validPurchaseContext, validConfirmedPurchase } from './analyticsContext'

function sanitizeParams(params = {}) {
    return Object.fromEntries(
        Object.entries(params || {}).filter(([, value]) => value !== undefined && value !== null && value !== '')
    )
}

function sanitizeWebParams(params = {}) {
    return Object.fromEntries(
        Object.entries(sanitizeParams(params)).map(([key, value]) => {
            if (typeof value !== 'string') {
                return [key, value]
            }

            if (/(?:location|url|href)$/i.test(key)) {
                return [key, sanitizeAnalyticsLocation(value)]
            }

            if (/(?:path)$/i.test(key)) {
                return [key, sanitizeAnalyticsPath(value)]
            }

            return [key, value]
        })
    )
}

function buildNativePayload(params = {}) {
    const currentPath = params?.path
        ?? params?.page_path
        ?? (typeof window !== 'undefined' ? window.location?.pathname || null : null)
    const payload = sanitizeParams({
        locale: typeof document !== 'undefined' ? document?.documentElement?.lang || null : null,
        ...normalizeAnalyticsContext(params),
        client_type: 'native_app',
        screen: getNativeScreen(currentPath),
    })

    return Object.fromEntries(
        Object.entries(payload).flatMap(([key, value]) => {
            const normalizedKey = key.replace(/([a-z])([A-Z])/g, '$1_$2').toLowerCase()

            // Native analytics is not linked to an HML account: never attach account or record IDs,
            // contact details, role information, tokens, raw errors, or full URLs.
            if (
                normalizedKey === 'id' ||
                normalizedKey.endsWith('_id') ||
                normalizedKey.endsWith('_role') ||
                normalizedKey.includes('email') ||
                normalizedKey.includes('username') ||
                normalizedKey.includes('name') ||
                normalizedKey.includes('title') ||
                normalizedKey.includes('token') ||
                normalizedKey.includes('path') ||
                normalizedKey.includes('location') ||
                normalizedKey.includes('url') ||
                normalizedKey.includes('href') ||
                ['role', 'is_parent', 'message'].includes(normalizedKey)
            ) {
                return []
            }

            if (typeof value === 'boolean') {
                return [[key, value ? 1 : 0]]
            }

            if (typeof value === 'number' && Number.isFinite(value)) {
                return [[key, value]]
            }

            if (typeof value === 'string') {
                return [[key, value.slice(0, 100)]]
            }

            return []
        })
    )
}

function getNativeScreen(path) {
    if (typeof path !== 'string') return path

    const segments = path.split(/[?#]/, 1)[0].split('/').filter(Boolean)
    if (['en', 'lt', 'de'].includes(segments[0])) {
        segments.shift()
    }

    const segment = segments[0] || 'home'
    return /^[a-z][a-z0-9-]{0,31}$/i.test(segment) ? segment.toLowerCase() : 'other'
}

function getCsrfToken() {
    if (typeof document === 'undefined') return null

    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || null
}

function buildPayload(params = {}) {
    if (typeof window === 'undefined') {
        return sanitizeParams(normalizeAnalyticsContext(params))
    }

    return sanitizeWebParams({
        ui_source: 'web_client',
        path: sanitizeAnalyticsPath(window.location?.href || '/'),
        locale: document?.documentElement?.lang || null,
        ...normalizeAnalyticsContext(params),
        client_type: 'web',
    })
}

function buildMetaEventId(name) {
    const normalizedName = String(name || 'event')
        .replace(/([a-z])([A-Z])/g, '$1_$2')
        .replace(/[^a-z0-9]+/gi, '_')
        .replace(/^_+|_+$/g, '')
        .toLowerCase() || 'event'

    let randomPart = ''
    try {
        randomPart = crypto.randomUUID()
    } catch {
        randomPart = `${Date.now()}_${Math.random().toString(36).slice(2)}`
    }

    return `hml_${normalizedName}_${randomPart}`
}

function trackMetaEvent(name, payload, eventId) {
    if (typeof window === 'undefined' || typeof window.hmlMetaTrack !== 'function') return false

    try {
        return window.hmlMetaTrack(name, payload, eventId) === true
    } catch {
        return false
    }
}

function postFallbackEvent(name, payload, metaEventId = null) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') return false

    const csrfToken = getCsrfToken()
    if (!csrfToken) return false

    fetch('/analytics/events', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        keepalive: true,
        body: JSON.stringify({
            name,
            params: payload,
            meta_event_id: metaEventId,
        }),
    }).catch(() => {})

    return true
}

function shouldMirrorToServer(name) {
    return /^insight_/.test(name) || [
        'article_routine_started',
        'article_routine_activated',
        'award_created',
        'award_redeem_requested',
        'award_redeemed',
        'child_created',
        'family_start_continuation_clicked',
        'family_start_continuation_viewed',
        'first_family_win',
        'goal_complete',
        'goal_created',
        'onboarding_award_created',
        'onboarding_child_created',
        'onboarding_completed',
        'onboarding_goal_created',
        'premium_page_viewed',
        'premium_access_enabled',
        'purchase',
        'purchase_start',
        'referral_accepted',
        'referral_copy',
        'referral_prompt_viewed',
        'sign_up',
        'smart_goal_activated',
        'smart_goal_generated',
        'smart_goal_generator_started',
        'smart_goal_saved',
        'starter_pack_installed',
        'family_child_create_attempt',
        'family_child_create_failed',
        'family_goal_create_attempt',
        'family_goal_create_failed',
        'family_reward_create_attempt',
        'family_reward_create_failed',
        'client_asset_stale_reload',
    ].includes(name)
}

export function trackEvent(name, params = {}, options = {}) {
    if (typeof window === 'undefined') return false

    if (isNativeApp()) {
        return logNativeAnalyticsEvent(name, buildNativePayload(params))
    }

    const payload = buildPayload(params)
    try { window.HoldMyIO?.track(name, holdMyIOProps(payload)) } catch {}
    const shouldPostFallback = shouldMirrorToServer(name)
    const metaEventId = name === 'purchase' && validConfirmedPurchase(payload)
        ? `hml_purchase_${payload.transaction_id}` : buildMetaEventId(name)

    trackMetaEvent(name, payload, metaEventId)

    if (typeof window.gtag === 'function') {
        window.gtag('event', name, payload)
        if (shouldPostFallback && options.serverFallback !== false) {
            postFallbackEvent(name, payload, metaEventId)
        }

        return true
    }

    return options.serverFallback === false ? false : postFallbackEvent(name, payload, metaEventId)
}

const pendingConfirmations = new Set()
const confirmedPurchases = new Set()

export function trackPendingPremiumActivation(purchaseStartedKey = 'hml_purchase_started', fallbackParams = {}) {
    if (typeof window === 'undefined') return false
    let context = null
    try {
        context = JSON.parse(window.sessionStorage?.getItem(purchaseStartedKey) || 'null')
    } catch {}
    if (!validPurchaseContext(context)) return false
    if (pendingConfirmations.has(purchaseStartedKey)) return true
    pendingConfirmations.add(purchaseStartedKey)

    // A Premium flag can mean a trial, grant or restore. Only a verified paid
    // transaction counts as a purchase. Retry briefly for webhook delivery.
    const confirm = async () => {
        try {
            for (const delay of [0, 2000, 4000, 8000]) {
                if (delay) await new Promise(resolve => window.setTimeout(resolve, delay))
                const query = new URLSearchParams({ provider: context.provider, since: context.started_at })
                const response = await fetch(`/billing/confirmed-purchase?${query}`, {
                    credentials: 'same-origin', headers: { Accept: 'application/json' },
                })
                if (!response.ok) return
                const { purchase } = await response.json()
                if (!validConfirmedPurchase(purchase) || purchase.provider !== context.provider) continue
                const key = `hml_purchase_${purchase.transaction_id}`
                let alreadySent = confirmedPurchases.has(key)
                try { alreadySent ||= window.localStorage.getItem(key) === '1' } catch {}
                if (!alreadySent) {
                    // Native events remain account-unlinked: no transaction IDs.
                    // The server ledger is the cross-platform financial source.
                    const native = isNativeApp()
                    const sent = trackEvent(native ? 'premium_purchase_confirmed' : 'purchase', {
                        ...fallbackParams,
                        entry_point: context.entry_point,
                        ...purchase,
                    })
                    if (!sent) return
                    confirmedPurchases.add(key)
                    try { window.localStorage.setItem(key, '1') } catch {}
                }
                try { window.sessionStorage.removeItem(purchaseStartedKey) } catch {}
                return
            }
        } catch {
            // Keep the context so a later visit can retry; never guess success.
        } finally {
            pendingConfirmations.delete(purchaseStartedKey)
        }
    }
    void confirm()

    return true
}
