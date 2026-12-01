/**
 * Dashboard route helpers
 */

const routeMap = {
    'goals.kid': '/goals',
    'goals.parent': '/family-goals',
    'awards.index': '/awards',
    'awards.parent': '/awards-manage',
    'family.index': '/family',
    'family.adults.index': '/family/adults',
    'family.adults.store': '/family/adults',
    'family.adults.update': (p) => `/family/adults/${p?.user}`,
    'family.adults.destroy': (p) => `/family/adults/${p?.user}`,
    'family.summary': '/family/summary',
    'children.index': '/children',
    'children.store': '/children',
    'children.update': (p) => `/children/${p?.child}`,
    'children.destroy': (p) => `/children/${p?.child}`,
}

function toRelativePath(value) {
    if (typeof value !== 'string' || value.trim() === '') {
        return '/'
    }

    const trimmed = value.trim()

    if (trimmed.startsWith('/')) {
        return trimmed
    }

    try {
        const origin = typeof window !== 'undefined' && window.location?.origin
            ? window.location.origin
            : 'https://holdmylemonade.com'
        const parsed = new URL(trimmed, origin)
        return `${parsed.pathname || '/'}${parsed.search || ''}${parsed.hash || ''}`
    } catch (_) {
        return trimmed
    }
}

/**
 * Get route path by name
 * @param {string} name - Route name
 * @param {object} params - Route parameters
 * @returns {string} Route path
 */
export function r(name, params = {}) {
    try {
        if (typeof route === 'function') {
            return toRelativePath(route(name, params))
        }
    } catch (_) {}

    const v = routeMap[name]
    return !v ? '/' : toRelativePath(typeof v === 'function' ? v(params) : v)
}

/**
 * Append tab query parameter to path
 * @param {string} path - Base path
 * @param {string} tab - Tab name
 * @returns {string} Path with tab parameter
 */
export function withTab(path, tab) {
    if (!tab) return path
    const joiner = path.includes('?') ? '&' : '?'
    return `${path}${joiner}tab=${tab}`
}
