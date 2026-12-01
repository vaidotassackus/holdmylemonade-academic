export function isIosInApp () {
    try {
        const params = new URLSearchParams(window.location.search || '')
        if (params.get('hml_source') === 'ios_app') {
            return true
        }
    } catch (e) {
        // ignore
    }

    try {
        const cap = window?.Capacitor
        if (cap?.isNativePlatform?.() && cap?.getPlatform?.() === 'ios') {
            return true
        }
    } catch (e) {
        // ignore
    }

    return false
}
