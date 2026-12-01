<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { Link } from '@inertiajs/vue3'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'

const { t } = useI18n()
const { localizedUrl } = useLocalizedRoutes()

defineProps({
    // 'v3': a flat v3 card at the bottom (the sign-in and app pages).
    look: { type: String, default: '' },
})

const visible = ref(false)
const CHOICE_KEY = 'hml_cookie_consent_v1' // jei keisi logiką, didink versiją
const META_CONSENT_COOKIE = 'hml_meta_consent'

function writeMetaConsentCookie(status) {
    if (typeof document === 'undefined') return

    const maxAge = 60 * 60 * 24 * 180
    const secure = window.location.protocol === 'https:' ? '; Secure' : ''
    document.cookie = `${META_CONSENT_COOKIE}=${status}; Path=/; Max-Age=${maxAge}; SameSite=Lax${secure}`
}

function updateGtagConsent(status) {
    // status: 'accepted' arba 'rejected'
    if (typeof window === 'undefined') return

    const granted = status === 'accepted'
    // Hold My IO: with consent a random id in localStorage (returning visitors), without it nothing is stored
    try { window.HoldMyIO?.consent(granted) } catch {}

    // jeigu gtag dar neužsikrovė, tiesiog push'inam į dataLayer
    const consentUpdate = {
        'ad_storage': granted ? 'granted' : 'denied',
        'analytics_storage': granted ? 'granted' : 'denied',
        'ad_user_data': granted ? 'granted' : 'denied',
        'ad_personalization': granted ? 'granted' : 'denied',
    }

    if (typeof window.gtag === 'function') {
        window.gtag('consent', 'update', consentUpdate)
    } else if (Array.isArray(window.dataLayer)) {
        window.dataLayer.push(['consent', 'update', consentUpdate])
    }
}

function applySavedChoice(choice) {
    if (!choice) return
    writeMetaConsentCookie(choice)
    updateGtagConsent(choice)

    if (choice === 'accepted') {
        window.hmlGrantMetaConsent?.()
    } else {
        window.hmlDenyMetaConsent?.()
    }
}

function acceptAll() {
    localStorage.setItem(CHOICE_KEY, 'accepted')
    writeMetaConsentCookie('accepted')
    updateGtagConsent('accepted')
    window.hmlGrantMetaConsent?.()
    visible.value = false
}

function rejectNonEssential() {
    localStorage.setItem(CHOICE_KEY, 'rejected')
    writeMetaConsentCookie('rejected')
    updateGtagConsent('rejected')
    window.hmlDenyMetaConsent?.()
    visible.value = false
}

onMounted(() => {
    try {
        const saved = localStorage.getItem(CHOICE_KEY)
        if (!saved) {
            // jokio pasirinkimo, rodome banerį
            visible.value = true
        } else {
            // jau yra pasirinkimas, pritaikom ir nieko nerodom
            applySavedChoice(saved)
        }
    } catch (e) {
        // jei kažkas blogai su localStorage, nerodom banerio, bet paliekam default=denied
    }
})
</script>

<template>
    <transition name="fade-up">
        <div
            v-if="visible && look === 'v3'"
            class="hml-safe-overlay v3 fixed inset-x-0 bottom-0 z-50"
            aria-live="polite"
        >
            <div class="hml-modal-panel v3-card v3-popover mx-auto flex max-w-3xl flex-wrap items-center gap-4 p-5" style="border-radius: 24px">
                <div class="min-w-0" style="flex: 1 1 320px">
                    <h2 class="v3-h3">{{ t('cookies.title') }}</h2>
                    <p class="v3-muted m-0 mt-1.5 text-[15px]">{{ t('cookies.text') }}</p>
                    <Link :href="localizedUrl('privacy')" class="v3-link" style="font-size: 14px; min-height: 36px">
                        {{ t('cookies.moreLink') }}
                    </Link>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="v3-btn v3-btn-line" @click="rejectNonEssential">
                        {{ t('cookies.reject') }}
                    </button>
                    <button type="button" class="v3-btn v3-btn-ink" @click="acceptAll">
                        {{ t('cookies.accept') }}
                    </button>
                </div>
            </div>
        </div>
        <div
            v-else-if="visible"
            class="hml-safe-overlay fixed inset-x-0 bottom-0 z-50"
            aria-live="polite"
        >
            <div class="hml-modal-panel mx-auto max-w-4xl rounded-2xl border border-gray-200 bg-white shadow-xl p-4 sm:p-5">
                <div class="flex flex-col sm:flex-row sm:items-start gap-3 sm:gap-4">
                    <div class="flex-1 min-w-0">
                        <h2 class="text-sm font-semibold text-gray-900 mb-1">
                            {{ t('cookies.title') }}
                        </h2>
                        <p class="text-xs sm:text-sm text-gray-600 leading-relaxed">
                            {{ t('cookies.text') }}
                        </p>
                        <Link
                            :href="localizedUrl('privacy')"
                            class="mt-1 inline-block text-xs text-indigo-600 hover:text-indigo-500 underline underline-offset-2"
                        >
                            {{ t('cookies.moreLink') }}
                        </Link>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2 sm:items-center sm:justify-end sm:flex-shrink-0">
                        <button
                            type="button"
                            class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl border border-gray-300 px-3 py-2 text-xs sm:text-sm text-gray-700 hover:bg-gray-50"
                            @click="rejectNonEssential"
                        >
                            {{ t('cookies.reject') }}
                        </button>
                        <button
                            type="button"
                            class="w-full sm:w-auto inline-flex items-center justify-center rounded-xl px-3 py-2 text-xs sm:text-sm font-medium
                                   bg-indigo-600 text-white hover:bg-indigo-500 shadow-sm"
                            @click="acceptAll"
                        >
                            {{ t('cookies.accept') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </transition>
</template>

<style scoped>
.fade-up-enter-active,
.fade-up-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease;
}
.fade-up-enter-from,
.fade-up-leave-to {
    opacity: 0;
    transform: translateY(8px);
}
</style>
