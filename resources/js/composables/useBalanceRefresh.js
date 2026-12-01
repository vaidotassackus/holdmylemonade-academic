// paprastas dalinis reload tik 'balance' propui
import { router } from '@inertiajs/vue3'

export function useBalanceRefresh () {
    async function refreshBalance () {
        try {
            await router.reload({ only: ['balance'] })
        } catch (e) {}
    }
    return { refreshBalance }
}
