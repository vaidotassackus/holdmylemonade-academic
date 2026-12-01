// resources/js/utils/useDeepLinks.js
// Handles deep links from native app wrapper (Universal Links / App Links)

import { router } from '@inertiajs/vue3'

const TRUSTED_APP_ORIGIN = 'https://holdmylemonade.com'
const AUTH_CONSUME_PATH = '/auth/webview/consume'
const MAGIC_LINK_CONSUME_PATH = '/magic-link/consume'

function isTrustedHttpsUrl(url) {
    return url.protocol === 'https:'
        && url.hostname === 'holdmylemonade.com'
        && (url.port === '' || url.port === '443')
        && url.username === ''
        && url.password === ''
}

function isTrustedAuthConsumeUrl(url) {
    return isTrustedHttpsUrl(url)
        && url.pathname === AUTH_CONSUME_PATH
        && url.hash === ''
        && Boolean(url.searchParams.get('token'))
}

function isTrustedMagicLinkUrl(url) {
    return isTrustedHttpsUrl(url)
        && url.pathname === MAGIC_LINK_CONSUME_PATH
        && url.hash === ''
        && Boolean(url.searchParams.get('email'))
        && Boolean(url.searchParams.get('token'))
        && Boolean(url.searchParams.get('expires'))
        && Boolean(url.searchParams.get('signature'))
}

function widgetDestination(url) {
    if (
        url.protocol !== 'holdmylemonade:'
        || url.hostname !== 'dashboard'
        || url.port !== ''
        || url.username !== ''
        || url.password !== ''
        || url.search !== ''
        || url.hash !== ''
    ) {
        return null
    }

    if (url.pathname === '' || url.pathname === '/' || url.pathname === '/streak') {
        return '/app'
    }

    return null
}

/**
 * Initialize deep link listener.
 * Native app should call window.HML_HANDLE_DEEP_LINK(url) when a deep link is opened.
 */
export function initDeepLinks() {
    if (typeof window === 'undefined') return

    // Handler for deep links from native app
    window.HML_HANDLE_DEEP_LINK = (url) => {
        handleDeepLink(url)
    }

    // Also listen for custom event (alternative approach)
    window.addEventListener('hml-deep-link', (event) => {
        if (event?.detail?.url) {
            handleDeepLink(event.detail.url)
        }
    })

    // Check if app was opened with a deep link (initial URL)
    if (window.HML_INITIAL_DEEP_LINK) {
        // Small delay to ensure app is mounted
        setTimeout(() => {
            handleDeepLink(window.HML_INITIAL_DEEP_LINK)
        }, 100)
    }
}

/**
 * Handle a deep link URL and navigate to the appropriate page.
 */
export function handleDeepLink(url) {
    if (!url) return

    try {
        const urlObj = new URL(url)
        const widgetPath = widgetDestination(urlObj)
        if (widgetPath) {
            router.visit(widgetPath, {
                preserveState: false,
                preserveScroll: false,
            })
            return
        }

        // Native wrappers must only inject first-party HTTPS links. In
        // particular, custom-scheme auth links are intentionally ignored.
        if (!isTrustedHttpsUrl(urlObj) || urlObj.origin !== TRUSTED_APP_ORIGIN) {
            return
        }

        const path = urlObj.pathname
        const search = urlObj.search
        const isAuthConsume = path === AUTH_CONSUME_PATH
        const isMagicLinkConsume = path === MAGIC_LINK_CONSUME_PATH

        if (isAuthConsume) {
            if (isTrustedAuthConsumeUrl(urlObj)) {
                window.location.href = urlObj.toString()
            }
            return
        }

        if (isMagicLinkConsume) {
            if (isTrustedMagicLinkUrl(urlObj)) {
                window.location.href = urlObj.toString()
            }
            return
        }

        let decodedPath = path
        try {
            decodedPath = decodeURIComponent(path)
        } catch {
            return
        }
        if (
            decodedPath.startsWith('/auth/webview/')
            || decodedPath === MAGIC_LINK_CONSUME_PATH
            || decodedPath.startsWith(`${MAGIC_LINK_CONSUME_PATH}/`)
        ) {
            return
        }

        // Skip if already on this path (and same query string).
        if (window.location.pathname === path && window.location.search === search) {
            return
        }

        // Navigate using Inertia router (preserve query string)
        router.visit(path + search, {
            preserveState: false,
            preserveScroll: false,
        })
    } catch {}
}

// Auto-initialize when imported
if (typeof window !== 'undefined') {
    initDeepLinks()
}
