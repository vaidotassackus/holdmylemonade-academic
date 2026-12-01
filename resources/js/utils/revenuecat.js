import { isNativeApp } from './isNativeApp'

let sdkPromise
function loadSdk() {
    return sdkPromise ??= Promise.all([
        import('@capacitor/core'),
        import('@revenuecat/purchases-capacitor'),
    ]).then(([core, purchases]) => {
        if (!core.Capacitor.isNativePlatform()) return null
        return { ...core, ...purchases }
    })
}

const API_KEYS = {
    ios: import.meta.env.VITE_RC_IOS_API_KEY,
    android: import.meta.env.VITE_RC_ANDROID_API_KEY,
}

const ENTITLEMENT_ID = import.meta.env.VITE_RC_ENTITLEMENT_ID || 'premium'

function isNativePlatform () {
    return typeof window !== 'undefined' && isNativeApp()
}

function getApiKey (Capacitor) {
    return API_KEYS[Capacitor.getPlatform()] || ''
}

let configured = false
let currentUserId = null
let isLoggingIn = false
let pendingUserId = null

async function configureRevenueCat (userId) {
    if (!isNativePlatform()) {
        return false
    }

    const sdk = await loadSdk()
    if (!sdk) return false
    const apiKey = getApiKey(sdk.Capacitor)
    if (!apiKey) {
        return false
    }

    const { Purchases, LOG_LEVEL } = sdk
    if (import.meta.env.DEV) {
        Purchases.setLogLevel({ level: LOG_LEVEL.DEBUG })
    }

    await Purchases.configure({
        apiKey,
        appUserID: userId || null,
    })

    configured = true
    currentUserId = userId || null
    return true
}

export async function syncRevenueCatUser (userId) {
    const id = userId ? String(userId) : null

    if (!isNativePlatform()) {
        return
    }

    // If already logging in, queue the request
    if (isLoggingIn) {
        pendingUserId = id
        return
    }

    // Skip if already synced to this user
    if (id === currentUserId) {
        return
    }

    isLoggingIn = true

    try {
        if (!configured) {
            await configureRevenueCat(id)
            return
        }

        const { Purchases } = await loadSdk()
        if (!id && currentUserId) {
            await Purchases.logOut()
            currentUserId = null
            return
        }

        if (id && id !== currentUserId) {
            await Purchases.logIn({ appUserID: id })
            currentUserId = id
        }
    } catch (err) {
    } finally {
        isLoggingIn = false

        // Process queued request if any
        if (pendingUserId !== null && pendingUserId !== currentUserId) {
            const nextId = pendingUserId
            pendingUserId = null
            await syncRevenueCatUser(nextId)
        }
    }
}

export async function presentRevenueCatPaywall () {
    if (!isNativePlatform()) {
        return
    }

    try {
        if (!await loadSdk()) return
        const { RevenueCatUI } = await import('@revenuecat/purchases-capacitor-ui')
        await RevenueCatUI.presentPaywall()
    } catch (err) {}
}

export async function presentRevenueCatCustomerCenter () {
    if (!isNativePlatform()) {
        return
    }

    try {
        if (!await loadSdk()) return
        const { RevenueCatUI } = await import('@revenuecat/purchases-capacitor-ui')
        await RevenueCatUI.presentCustomerCenter()
    } catch (err) {}
}

export async function getRevenueCatCustomerInfo () {
    if (!isNativePlatform()) {
        return null
    }

    try {
        const { Purchases } = await loadSdk()
        const { customerInfo } = await Purchases.getCustomerInfo()
        return customerInfo
    } catch (err) {
        return null
    }
}

export async function isRevenueCatPremiumActive () {
    const info = await getRevenueCatCustomerInfo()
    return !!info?.entitlements?.active?.[ENTITLEMENT_ID]
}

export async function restoreRevenueCatPurchases () {
    if (!isNativePlatform()) {
        return null
    }

    try {
        const { Purchases } = await loadSdk()
        return await Purchases.restorePurchases()
    } catch (err) {
        return null
    }
}

export function getRevenueCatBridge () {
    return {
        syncUser: syncRevenueCatUser,
        presentPaywall: presentRevenueCatPaywall,
        presentCustomerCenter: presentRevenueCatCustomerCenter,
        getCustomerInfo: getRevenueCatCustomerInfo,
        isPremiumActive: isRevenueCatPremiumActive,
        restorePurchases: restoreRevenueCatPurchases,
    }
}
