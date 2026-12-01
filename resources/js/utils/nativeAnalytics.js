import { isNativeApp } from './isNativeApp'

let analyticsEligible = false
let runtimeEnabled = null
let syncedEnabled = null
let collectionSyncQueue = Promise.resolve(false)

function wait(delay) {
    return new Promise((resolve) => window.setTimeout(resolve, delay))
}

function getBridge() {
    return window?.Capacitor?.Plugins?.HMLAnalytics || null
}

async function invokeBridge(method, payload, options = {}) {
    if (typeof window === 'undefined' || !isNativeApp()) return false

    const attempts = options.attempts ?? 12

    for (let attempt = 0; attempt < attempts; attempt += 1) {
        if (options.requiresConsent && !isNativeAnalyticsEnabled()) {
            return false
        }

        const bridge = getBridge()
        if (bridge && typeof bridge[method] === 'function') {
            try {
                const resolvedPayload = typeof payload === 'function' ? payload() : payload
                if (resolvedPayload === undefined) {
                    await bridge[method]()
                } else {
                    await bridge[method](resolvedPayload)
                }
                return true
            } catch {
                return false
            }
        }

        await wait(250)
    }

    return false
}

function preferredSetting() {
    return runtimeEnabled
}

function syncCollectionState() {
    if (typeof window === 'undefined' || !isNativeApp()) return Promise.resolve(false)

    collectionSyncQueue = collectionSyncQueue
        .catch(() => false)
        .then(async () => {
            const enabled = analyticsEligible && preferredSetting() === true

            // Every Inertia visit re-syncs, but Android logs a diagnostic event per enable call.
            if (enabled === syncedEnabled) return true

            const synced = await invokeBridge('setConsent', { enabled })
            if (synced) {
                syncedEnabled = enabled
            }

            return synced
        })

    return collectionSyncQueue
}

export function isNativeAnalyticsEnabled() {
    return Boolean(
        typeof window !== 'undefined' &&
        isNativeApp() &&
        analyticsEligible &&
        preferredSetting() === true
    )
}

export function setNativeAnalyticsEligibility(eligible, enabled = null) {
    analyticsEligible = eligible === true
    runtimeEnabled = enabled === true ? true : (enabled === false ? false : null)

    if (typeof window !== 'undefined') {
        window.HML_NATIVE_ANALYTICS_ELIGIBLE = analyticsEligible
        window.HML_NATIVE_ANALYTICS_ENABLED = runtimeEnabled
    }

    // Collection remains off until the authenticated family and its preference are known.
    syncCollectionState().catch(() => {})
}

export async function setNativeAnalyticsEnabled(enabled) {
    const normalized = enabled === true
    runtimeEnabled = normalized

    if (typeof window !== 'undefined') {
        window.HML_NATIVE_ANALYTICS_ENABLED = normalized
    }

    await syncCollectionState()

    if (!normalized) {
        await invokeBridge('resetAnalyticsData')
    }

    return normalized
}

export function initializeNativeAnalytics() {
    if (typeof window === 'undefined' || !isNativeApp()) return null

    runtimeEnabled = null
    analyticsEligible = false
    window.HML_NATIVE_ANALYTICS_ENABLED = runtimeEnabled
    window.HML_NATIVE_ANALYTICS_ELIGIBLE = false

    // Native collection is explicitly disabled until an authenticated family member is known.
    syncCollectionState().catch(() => {})

    return runtimeEnabled
}

export function logNativeAnalyticsEvent(name, params = {}) {
    if (!name || !isNativeAnalyticsEnabled()) return false

    invokeBridge('logEvent', { name, params }, { requiresConsent: true }).catch(() => {})
    return true
}
