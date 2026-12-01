const SENSITIVE_QUERY_KEY = /(?:^|_)(?:token|code|state|signature|email|hash|password|challenge|verification|invite|invitation|ref|expires)(?:_|$)/i

function isSensitiveQueryKey(key) {
    const normalized = String(key || '')
        .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
        .replace(/[^a-z0-9]+/gi, '_')

    return SENSITIVE_QUERY_KEY.test(normalized)
}

function sanitizePathname(pathname = '/') {
    return String(pathname || '/')
        .replace(/^\/reset-password\/[^/?#]+/i, '/reset-password/:token')
        .replace(/^\/verify-email\/[^/?#]+\/[^/?#]+/i, '/verify-email/:id/:hash')
}

function sanitizeSearchParams(searchParams) {
    const sanitized = new URLSearchParams(searchParams)

    for (const key of [...sanitized.keys()]) {
        if (isSensitiveQueryKey(key)) {
            sanitized.delete(key)
        }
    }

    const query = sanitized.toString()
    return query ? `?${query}` : ''
}

export function sanitizeAnalyticsPath(value = '/') {
    try {
        const base = typeof window !== 'undefined' ? window.location.origin : 'https://holdmylemonade.com'
        const url = new URL(String(value || '/'), base)

        return `${sanitizePathname(url.pathname)}${sanitizeSearchParams(url.searchParams)}`
    } catch {
        return sanitizePathname(String(value || '/').split(/[?#]/, 1)[0])
    }
}

/**
 * Path for Hold My IO: the cleaned path without the query string, with numbers in it
 * replaced (/goals/123 becomes /goals/:id), so pages group together and no record id
 * leaves the site. Secret routes (reset-password, verify-email) are already replaced by
 * sanitizePathname; readable slugs (/learn/how-to-save) stay as they are.
 */
export function holdMyIOPath(value = '/') {
    const path = sanitizeAnalyticsPath(value).split('?', 1)[0]
    return path
        .split('/')
        .map((segment) => (/^\d+$/.test(segment) ? ':id' : segment))
        .join('/') || '/'
}

export function sanitizeAnalyticsLocation(value) {
    try {
        const base = typeof window !== 'undefined' ? window.location.origin : 'https://holdmylemonade.com'
        const url = new URL(String(value || base), base)

        return `${url.origin}${sanitizeAnalyticsPath(url.href)}`
    } catch {
        return sanitizeAnalyticsPath(value)
    }
}
