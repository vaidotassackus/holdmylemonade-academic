import { ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'

const DASHBOARD_ACTIVITY_CACHE_PREFIX = 'hml_dashboard_activity_v1:'
const DASHBOARD_ACTIVITY_CACHE_MAX_AGE_MS = 1000 * 60 * 60 * 24

function getCacheKey(userId) {
    if (!userId) return null
    return `${DASHBOARD_ACTIVITY_CACHE_PREFIX}${userId}`
}

function readCache(userId) {
    const key = getCacheKey(userId)
    if (!key || typeof window === 'undefined') return null
    try {
        const raw = window.localStorage.getItem(key)
        const parsed = raw ? JSON.parse(raw) : null
        if (!parsed || typeof parsed !== 'object') return null

        const updatedAt = Number(parsed.updatedAt ?? parsed.updated_at ?? 0)
        if (Number.isFinite(updatedAt) && updatedAt > 0 && Date.now() - updatedAt > DASHBOARD_ACTIVITY_CACHE_MAX_AGE_MS) {
            window.localStorage.removeItem(key)
            return null
        }

        return parsed
    } catch {
        return null
    }
}

function writeCache(userId, activities) {
    const key = getCacheKey(userId)
    if (!key || typeof window === 'undefined') return
    try {
        window.localStorage.setItem(key, JSON.stringify({
            activities: Array.isArray(activities) ? activities : [],
            updatedAt: Date.now(),
        }))
    } catch {}
}

export function useDashboardActivity() {
    const page = usePage()
    const userId = page.props?.auth?.user?.id ?? null
    const cached = readCache(userId)
    const activities = ref([])

    if (Array.isArray(cached?.activities)) {
        activities.value = cached.activities
    }

    async function fetchActivityFeed() {
        try {
            const { data } = await axios.get('/activity-feed', {
                withCredentials: true,
                headers: { Accept: 'application/json' },
                params: { _: Date.now() },
            })
            activities.value = data?.activities || []
            writeCache(userId, activities.value)
        } catch (_) {
            const fallback = readCache(userId)
            if (Array.isArray(fallback?.activities)) {
                activities.value = fallback.activities
            } else {
                activities.value = []
            }
        }
    }

    return {
        activities,
        fetchActivityFeed,
    }
}
