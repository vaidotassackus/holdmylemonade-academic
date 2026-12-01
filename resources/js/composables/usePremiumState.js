import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'

const PREMIUM_STATE_STORAGE_KEY = 'hml.premium.state.v1'
const PREMIUM_STATE_EVENT = 'hml:premium-state-changed'
const PREMIUM_STATE_TTL_MS = 1000 * 60 * 60 * 2

function readStoredPremiumState() {
    if (typeof window === 'undefined') return false

    try {
        const raw = window.localStorage.getItem(PREMIUM_STATE_STORAGE_KEY)
        if (!raw) return false

        const parsed = JSON.parse(raw)
        const updatedAt = Number(parsed?.updatedAt || 0)
        if (!parsed?.active || !Number.isFinite(updatedAt) || (Date.now() - updatedAt) > PREMIUM_STATE_TTL_MS) {
            window.localStorage.removeItem(PREMIUM_STATE_STORAGE_KEY)
            return false
        }

        return true
    } catch {
        return false
    }
}

function writeStoredPremiumState(active) {
    if (typeof window === 'undefined') return

    try {
        if (active) {
            window.localStorage.setItem(PREMIUM_STATE_STORAGE_KEY, JSON.stringify({
                active: true,
                updatedAt: Date.now(),
            }))
        } else {
            window.localStorage.removeItem(PREMIUM_STATE_STORAGE_KEY)
        }
    } catch {}

    window.dispatchEvent(new CustomEvent(PREMIUM_STATE_EVENT, {
        detail: { active: Boolean(active) },
    }))
}

export function usePremiumState() {
    const page = usePage()
    const localPremiumActive = ref(readStoredPremiumState())
    const serverPremiumActive = computed(() => Boolean(page.props?.auth?.user?.is_premium ?? false))

    function refreshLocalPremiumState() {
        localPremiumActive.value = readStoredPremiumState()
    }

    function markPremiumActivated() {
        writeStoredPremiumState(true)
        localPremiumActive.value = true
    }

    function clearPremiumActivated() {
        writeStoredPremiumState(false)
        localPremiumActive.value = false
    }

    function onStorage(event) {
        if (event.key && event.key !== PREMIUM_STATE_STORAGE_KEY) return
        refreshLocalPremiumState()
    }

    function onPremiumStateChanged() {
        refreshLocalPremiumState()
    }

    onMounted(() => {
        window.addEventListener('storage', onStorage)
        window.addEventListener(PREMIUM_STATE_EVENT, onPremiumStateChanged)
    })

    onBeforeUnmount(() => {
        window.removeEventListener('storage', onStorage)
        window.removeEventListener(PREMIUM_STATE_EVENT, onPremiumStateChanged)
    })

    watch(serverPremiumActive, (value) => {
        if (value) {
            markPremiumActivated()
        }
    }, { immediate: true })

    return {
        effectiveIsPremium: computed(() => serverPremiumActive.value || localPremiumActive.value),
        markPremiumActivated,
        clearPremiumActivated,
    }
}
