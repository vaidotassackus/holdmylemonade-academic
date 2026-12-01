import { computed, onMounted, ref, unref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'

const DEFAULT_PROMPT_COOLDOWN_MS = 1000 * 60 * 60 * 24

export function usePromptCooldown(keyName, cooldownMs = DEFAULT_PROMPT_COOLDOWN_MS) {
    const page = usePage()
    const allowedToShow = ref(false)
    const storageKey = computed(() => {
        const userId = page.props?.auth?.user?.id ?? 'guest'
        const resolvedKey = typeof keyName === 'function' ? keyName() : unref(keyName)
        return `hml_prompt_cooldown:${resolvedKey}:${userId}`
    })

    function readLastShownAt() {
        if (typeof window === 'undefined') return 0

        try {
            const raw = Number(window.localStorage.getItem(storageKey.value) || '0')
            return Number.isFinite(raw) ? raw : 0
        } catch {
            return 0
        }
    }

    function writeLastShownAt(timestamp) {
        if (typeof window === 'undefined') return

        try {
            window.localStorage.setItem(storageKey.value, String(timestamp))
        } catch {}
    }

    function evaluatePromptDisplay(eligible) {
        if (!eligible) {
            allowedToShow.value = false
            return
        }

        if (allowedToShow.value) {
            return
        }

        const now = Date.now()
        const lastShownAt = readLastShownAt()
        if (!lastShownAt || now - lastShownAt >= cooldownMs) {
            allowedToShow.value = true
            writeLastShownAt(now)
            return
        }

        allowedToShow.value = false
    }

    onMounted(() => {
        allowedToShow.value = false
    })

    watch(storageKey, () => {
        allowedToShow.value = false
    })

    return {
        allowedToShow,
        evaluatePromptDisplay,
    }
}
