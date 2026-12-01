import axios from 'axios'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'

const INSIGHT_STATE_EVENT = 'hml:insight-state-changed'
const INSIGHT_STATUS_DISMISSED = 'dismissed'
const INSIGHT_STATUS_ACTED_ON = 'acted_on'
const INSIGHT_STATUSES = new Set([INSIGHT_STATUS_DISMISSED, INSIGHT_STATUS_ACTED_ON])

function normalizeInsightStateEntry(entry) {
    const status = String(entry?.status || '').trim()
    if (!INSIGHT_STATUSES.has(status)) return null

    return {
        status,
        hidden_until: entry?.hidden_until || null,
    }
}

function normalizeInsightStateMap(rawStateMap) {
    if (!rawStateMap || typeof rawStateMap !== 'object') {
        return {}
    }

    return Object.fromEntries(
        Object.entries(rawStateMap)
            .map(([insightId, entry]) => [insightId, normalizeInsightStateEntry(entry)])
            .filter(([, entry]) => Boolean(entry))
    )
}

export function useInsightState() {
    const page = usePage()
    const userId = computed(() => page.props?.auth?.user?.id ?? null)
    const serverStateMap = computed(() => normalizeInsightStateMap(page.props?.insightStateMap ?? {}))
    const stateMap = ref({})

    function broadcastState(nextState) {
        if (typeof window === 'undefined') return

        window.dispatchEvent(new CustomEvent(INSIGHT_STATE_EVENT, {
            detail: {
                userId: userId.value,
                stateMap: nextState,
            },
        }))
    }

    async function setInsightStatus(insightId, status) {
        if (!insightId || !userId.value || !INSIGHT_STATUSES.has(status)) return null
        if (stateMap.value?.[insightId]?.status === status) {
            return stateMap.value[insightId]
        }

        const previousState = { ...stateMap.value }
        const optimisticState = {
            ...stateMap.value,
            [insightId]: {
                status,
                hidden_until: null,
            },
        }

        stateMap.value = optimisticState
        broadcastState(optimisticState)

        try {
            const { data } = await axios.post('/insights/state', {
                insight_id: insightId,
                status,
            })

            const persistedEntry = normalizeInsightStateEntry(data?.state) ?? optimisticState[insightId]
            const nextState = {
                ...stateMap.value,
                [insightId]: persistedEntry,
            }

            stateMap.value = nextState
            broadcastState(nextState)

            return persistedEntry
        } catch (error) {
            stateMap.value = previousState
            broadcastState(previousState)
            throw error
        }
    }

    async function dismissInsight(insightId) {
        return setInsightStatus(insightId, INSIGHT_STATUS_DISMISSED)
    }

    async function markInsightActedOn(insightId) {
        return setInsightStatus(insightId, INSIGHT_STATUS_ACTED_ON)
    }

    async function resetDismissedInsights() {
        if (!userId.value) return null

        const previousState = { ...stateMap.value }
        const nextState = Object.fromEntries(
            Object.entries(stateMap.value).filter(([, entry]) => entry?.status !== INSIGHT_STATUS_DISMISSED)
        )

        stateMap.value = nextState
        broadcastState(nextState)

        try {
            await axios.post('/insights/state', {
                reset_dismissed: true,
            })

            return true
        } catch (error) {
            stateMap.value = previousState
            broadcastState(previousState)
            throw error
        }
    }

    function getInsightStatus(insightId) {
        return stateMap.value?.[insightId]?.status || null
    }

    function isInsightHidden(insightId) {
        return Boolean(getInsightStatus(insightId))
    }

    function syncState(event = null) {
        if (event?.detail?.userId && userId.value && String(event.detail.userId) !== String(userId.value)) {
            return
        }

        stateMap.value = normalizeInsightStateMap(event?.detail?.stateMap ?? serverStateMap.value)
    }

    watch(serverStateMap, (nextState) => {
        stateMap.value = nextState
    }, { immediate: true })

    onMounted(() => {
        window.addEventListener(INSIGHT_STATE_EVENT, syncState)
    })

    onBeforeUnmount(() => {
        window.removeEventListener(INSIGHT_STATE_EVENT, syncState)
    })

    return {
        insightStateMap: computed(() => stateMap.value),
        dismissInsight,
        markInsightActedOn,
        resetDismissedInsights,
        getInsightStatus,
        isInsightHidden,
    }
}
