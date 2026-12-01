export function isNativeApp () {
    if (typeof window === 'undefined') return false

    if (window.HML_IS_NATIVE_APP === true) {
        return true
    }

    // Query param detection
    try {
        const params = new URLSearchParams(window.location.search || '')
        const source = params.get('hml_source') || ''
        if (source === 'native_app' || source === 'ios_app' || source === 'android_app') {
            return true
        }
    } catch (e) {
        // ignore
    }

    // Capacitor detection
    try {
        const cap = window?.Capacitor
        if (cap?.isNativePlatform?.()) {
            return true
        }
    } catch (e) {
        // ignore
    }

    // HML app-specific User-Agent detection
    try {
        const ua = navigator.userAgent || ''

        if (/HoldMyLemonadeApp\/(?:ios|android)/i.test(ua)) {
            return true
        }
    } catch (e) {
        // ignore
    }

    return false
}
