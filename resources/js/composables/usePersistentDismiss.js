import { computed, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'

export function usePersistentDismiss(keyName) {
    const page = usePage()
    const dismissed = ref(false)
    const storageKey = computed(() => {
        const userId = page.props?.auth?.user?.id ?? 'guest'
        return `hml_dismissed_ui:${keyName}:${userId}`
    })

    function syncFromStorage() {
        if (typeof window === 'undefined') return

        try {
            dismissed.value = window.localStorage.getItem(storageKey.value) === '1'
        } catch {
            dismissed.value = false
        }
    }

    function dismiss() {
        dismissed.value = true

        try {
            window.localStorage.setItem(storageKey.value, '1')
        } catch {}
    }

    onMounted(syncFromStorage)
    watch(storageKey, syncFromStorage)

    return {
        dismissed,
        dismiss,
    }
}
