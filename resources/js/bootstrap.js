import axios from 'axios'

/**
 * Axios + Sanctum bazinė konfigūracija
 */
axios.defaults.withCredentials = true
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'

// Sanctum CSRF cookie + header names
axios.defaults.xsrfCookieName = 'XSRF-TOKEN'
axios.defaults.xsrfHeaderName = 'X-XSRF-TOKEN'

// Pasiimam XSRF-TOKEN cookie iš Sanctum (jei dar nėra)
axios.get('/sanctum/csrf-cookie', {
    withCredentials: true,
}).catch(() => {
    // tyliai ignoruojam: jei nepavyko, vėliau vis tiek bandysim per interceptor
})

/**
 * 419 gaudymas visoms axios užklausoms (vienas retry):
 * - jei gaunam 419 (Page Expired), pirmiausia atsikviečiam /sanctum/csrf-cookie
 * - tada pakartojam pradinę užklausą su nauju XSRF-TOKEN
 */
axios.interceptors.response.use(
    (res) => res,
    async (error) => {
        const status = error?.response?.status
        const config = error?.config || {}

        // Handle demo mode blocked responses
        if (status === 403 && error?.response?.data?.message === 'demo_blocked') {
            // Dynamically import toast to avoid circular dependency
            const { toast } = await import('./utils/toast.js')
            // Get translation if i18n is available, otherwise use default
            const msg = window.__demoBlockedMessage || 'Sign up to make changes'
            toast(msg, 'error')
            return Promise.reject(error)
        }

        if (status === 419 && !config.__retried) {
            config.__retried = true
            try {
                await axios.get('/sanctum/csrf-cookie', {
                    withCredentials: true,
                    headers: { 'Cache-Control': 'no-cache' },
                })
                return axios(config)
            } catch (_) {
                // jeigu ir po to failina, metam klaidą toliau
            }
        }

        return Promise.reject(error)
    }
)

// Kad būtų pasiekiamas per window.axios (jei kur nors naudoji tiesiogiai)
window.axios = axios
