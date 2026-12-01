const HAPTICS_STORAGE_KEY = 'hml_haptics_enabled'

export function isHapticsSupported() {
    return typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function'
}

export function isHapticsEnabled() {
    if (typeof window === 'undefined') return false

    try {
        const stored = window.localStorage.getItem(HAPTICS_STORAGE_KEY)
        return stored === null ? true : stored === 'true'
    } catch {
        return true
    }
}

export function setHapticsEnabled(enabled) {
    if (typeof window === 'undefined') return

    try {
        window.localStorage.setItem(HAPTICS_STORAGE_KEY, String(Boolean(enabled)))
    } catch {}
}

export function triggerLightHaptic() {
    if (!isHapticsSupported() || !isHapticsEnabled()) return false

    try {
        return Boolean(navigator.vibrate(10))
    } catch {
        return false
    }
}

if (typeof window !== 'undefined') {
    window.HML_IS_HAPTICS_ENABLED = isHapticsEnabled
    window.HML_SET_HAPTICS_ENABLED = setHapticsEnabled
    // Backwards-compatible alias (keep until all call sites are migrated)
    window.HML_HAPTICS_ENABLED = isHapticsEnabled
}
