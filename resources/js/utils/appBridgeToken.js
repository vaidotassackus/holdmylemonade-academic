import axios from 'axios'
import { isNativeApp } from './isNativeApp'

const STORAGE_KEY = 'hml_app_token_refreshed_at'
const REFRESH_EVERY_HOURS = 12

function shouldRefresh() {
    try {
        const last = Number(window.localStorage.getItem(STORAGE_KEY) || 0)
        if (!last) return true
        const ageMs = Date.now() - last
        return ageMs > REFRESH_EVERY_HOURS * 60 * 60 * 1000
    } catch {
        return true
    }
}

function markRefreshed() {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(Date.now()))
    } catch {}
}

export async function syncAppBridgeToken() {
    if (typeof window === 'undefined' || !isNativeApp()) return
    if (!shouldRefresh()) return

    const handler = window.HML_SET_APP_TOKEN
    if (typeof handler !== 'function') return

    try {
        const res = await axios.post('/auth/app-token')
        const token = res?.data?.token
        if (token) {
            handler(token)
            markRefreshed()
        }
    } catch {
        // ignore; will retry later
    }
}

export function clearAppBridgeToken() {
    if (typeof window === 'undefined') return
    try {
        window.localStorage.removeItem(STORAGE_KEY)
    } catch {}

    const handler = window.HML_CLEAR_APP_TOKEN
    if (typeof handler === 'function') {
        handler()
    }
}
