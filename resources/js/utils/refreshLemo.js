// resources/js/utils/refreshLemo.js
import { router } from '@inertiajs/vue3'

export async function refreshLemo() {
    try {
        await router.reload({ only: ['balance'] })
    } catch (e) {}
}
