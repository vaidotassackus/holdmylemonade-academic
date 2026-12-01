function toUnixSeconds(value) {
    if (value === null || value === undefined || value === '') return null

    if (typeof value === 'number' && Number.isFinite(value)) {
        return value > 1_000_000_000_000 ? Math.floor(value / 1000) : Math.floor(value)
    }

    if (typeof value === 'string') {
        const trimmed = value.trim()
        if (!trimmed) return null

        const asNumber = Number(trimmed)
        if (Number.isFinite(asNumber)) {
            return asNumber > 1_000_000_000_000 ? Math.floor(asNumber / 1000) : Math.floor(asNumber)
        }

        const parsedMs = Date.parse(trimmed)
        if (!Number.isNaN(parsedMs)) return Math.floor(parsedMs / 1000)
    }

    return null
}

function nextLocalMidnightUnix() {
    const next = new Date()
    next.setHours(24, 0, 0, 0)
    return Math.floor(next.getTime() / 1000)
}

export function resolveStreakEndsAt(rawValue) {
    const normalized = toUnixSeconds(rawValue)
    return normalized ?? nextLocalMidnightUnix()
}

export function pushIosWidgetData({ streakCount, streakEndsAt, lemoCount, goalsCount, completedToday }) {
    if (typeof window === 'undefined') return
    const fn = window.HML_SET_WIDGET_DATA
    if (typeof fn !== 'function') return

    try {
        // Sync metrics to iOS WidgetKit extension via native bridge.
        fn({
            streakCount: Number(streakCount ?? 0),
            streakEndsAt,
            lemoCount: Number(lemoCount ?? 0),
            goalsCount: Number(goalsCount ?? 0),
            completedToday: Boolean(completedToday),
        })
    } catch (error) {
        if (import.meta.env.DEV) {
            console.debug('[ios-widget] bridge call failed', error)
        }
    }
}
