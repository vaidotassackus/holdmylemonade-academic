import { ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { r } from '@/utils/dashboardRoutes'

const DASHBOARD_FAMILY_CACHE_PREFIX = 'hml_dashboard_family_v1:'
const DASHBOARD_FAMILY_CACHE_MAX_AGE_MS = 1000 * 60 * 60 * 24

function getCacheKey(userId) {
    if (!userId) return null
    return `${DASHBOARD_FAMILY_CACHE_PREFIX}${userId}`
}

function readCache(userId) {
    const key = getCacheKey(userId)
    if (!key || typeof window === 'undefined') return null
    try {
        const raw = window.localStorage.getItem(key)
        const parsed = raw ? JSON.parse(raw) : null
        if (!parsed || typeof parsed !== 'object') return null

        const updatedAt = Number(parsed.updatedAt ?? parsed.updated_at ?? 0)
        if (Number.isFinite(updatedAt) && updatedAt > 0 && Date.now() - updatedAt > DASHBOARD_FAMILY_CACHE_MAX_AGE_MS) {
            window.localStorage.removeItem(key)
            return null
        }

        return parsed
    } catch {
        return null
    }
}

function writeCache(userId, value) {
    const key = getCacheKey(userId)
    if (!key || typeof window === 'undefined') return
    try {
        window.localStorage.setItem(key, JSON.stringify(value))
    } catch {}
}

export function useDashboardFamily() {
    const page = usePage()
    const userId = page.props?.auth?.user?.id ?? null

    const initialKids = Array.isArray(page.props?.kids) ? page.props.kids : []
    const initialAdults = Array.isArray(page.props?.adults) ? page.props.adults : []

    const kids = ref([...initialKids])
    const adults = ref([...initialAdults])
    const familyStreaks = ref({})
    const cached = readCache(userId)

    if (cached?.kids && Array.isArray(cached.kids)) {
        kids.value = [...cached.kids]
    }
    if (cached?.adults && Array.isArray(cached.adults)) {
        adults.value = [...cached.adults]
    }
    if (cached?.familyStreaks && typeof cached.familyStreaks === 'object') {
        familyStreaks.value = cached.familyStreaks
    }

    async function fetchFamily() {
        try {
            const { data } = await axios.get(r('family.summary'), {
                withCredentials: true,
                headers: { Accept: 'application/json' },
            })

            const adultsList = data?.adults ?? []
            const kidsList = data?.kids ?? []

            adults.value = Array.isArray(adultsList)
                ? adultsList.map(a => ({ ...a, is_primary: !!a.is_primary }))
                : []

            kids.value = Array.isArray(kidsList)
                ? kidsList.map(k => ({
                    ...k,
                    balance: Number(k.balance ?? 0),
                    saving_goal: k.saving_goal
                        ? {
                            ...k.saving_goal,
                            price_lemo: Number(k.saving_goal.price_lemo ?? 0),
                            balance: Number(k.saving_goal.balance ?? k.balance ?? 0),
                            remaining_lemo: Number(k.saving_goal.remaining_lemo ?? 0),
                            progress: Number(k.saving_goal.progress ?? 0),
                            can_redeem: Boolean(k.saving_goal.can_redeem),
                        }
                        : null,
                }))
                : []

            writeCache(userId, {
                kids: kids.value,
                adults: adults.value,
                familyStreaks: familyStreaks.value,
                updatedAt: Date.now(),
            })
        } catch (_) {
            // silent
        }
    }

    async function fetchFamilyStreaks() {
        try {
            const { data } = await axios.get(`/streaks/family-web?_=${Date.now()}`, {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'Cache-Control': 'no-cache',
                    Pragma: 'no-cache',
                },
            })
            familyStreaks.value = data?.streaks || {}
            writeCache(userId, {
                kids: kids.value,
                adults: adults.value,
                familyStreaks: familyStreaks.value,
                updatedAt: Date.now(),
            })
        } catch (_) {
            const fallback = readCache(userId)
            if (!fallback?.familyStreaks) {
                familyStreaks.value = {}
            }
        }
    }

    return {
        kids,
        adults,
        familyStreaks,
        fetchFamily,
        fetchFamilyStreaks,
    }
}
