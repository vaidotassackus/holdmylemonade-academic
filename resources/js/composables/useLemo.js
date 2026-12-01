import { ref } from 'vue'
import axios from 'axios'

const lemo = ref(null)

export function useLemo() {
    async function fetchBalance() {
        const url = `${import.meta.env.VITE_API_URL ?? ''}/api/v1/balance`.replace(/\/+$/, '').replace(/^(?!https?:)/, '')
        const { data } = await axios.get(url || '/api/v1/balance', { withCredentials: true })
        lemo.value = Number(data?.balance ?? 0)
        window.dispatchEvent(new CustomEvent('lemo:updated', { detail: lemo.value }))
    }
    return { lemo, fetchBalance }
}
