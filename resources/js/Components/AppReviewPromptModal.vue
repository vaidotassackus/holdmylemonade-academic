<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { trackEvent } from '@/utils/analytics'
import LedDisplay from '@/Components/V3/LedDisplay.vue'

const { t } = useI18n()
const visible = ref(true)

// Deep links straight to the rating form. Android uses the market scheme so the
// Play app opens its own sheet instead of a browser tab.
const APP_STORE_REVIEW = 'https://apps.apple.com/app/id6755819137?action=write-review'
const PLAY_REVIEW = 'market://details?id=com.holdmylemonade.app'
const PLAY_FALLBACK = 'https://play.google.com/store/apps/details?id=com.holdmylemonade.app'

const isIos = computed(() => /HoldMyLemonadeApp\/ios/i.test(navigator.userAgent))
const reviewUrl = computed(() => (isIos.value ? APP_STORE_REVIEW : PLAY_REVIEW))

function close() {
    visible.value = false
    document.body.style.overflow = ''
    document.removeEventListener('keydown', onKeydown)
}

function dismiss() {
    trackEvent('app_review_prompt_dismissed', { platform: isIos.value ? 'ios' : 'android' })
    close()
}

function openStore() {
    trackEvent('app_review_prompt_accepted', { platform: isIos.value ? 'ios' : 'android' })

    if (isIos.value) {
        window.location.href = APP_STORE_REVIEW
    } else {
        // The market scheme fails silently in a plain WebView, so fall back.
        const timer = setTimeout(() => { window.location.href = PLAY_FALLBACK }, 700)
        window.addEventListener('pagehide', () => clearTimeout(timer), { once: true })
        window.location.href = PLAY_REVIEW
    }

    close()
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        dismiss()
    }
}

onMounted(() => {
    document.body.style.overflow = 'hidden'
    document.addEventListener('keydown', onKeydown)

    // Written as soon as it appears: asking twice is worse than never asking.
    axios.post('/app-review-prompt/shown').catch(() => {})
    trackEvent('app_review_prompt_shown', { platform: isIos.value ? 'ios' : 'android' })
})

onBeforeUnmount(() => {
    document.body.style.overflow = ''
    document.removeEventListener('keydown', onKeydown)
})
</script>

<!-- v3 look: the LED star over a short card. -->
<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="visible"
                class="v3-shade fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-center"
                role="dialog"
                aria-modal="true"
                :aria-label="t('appReview.title')"
                @click.self="dismiss"
            >
                <div class="v3 v3-card v3-dialog flex w-full max-w-sm flex-col items-center gap-3 p-6 text-center">
                    <LedDisplay show="star" :size="96" />
                    <h2 class="v3-h3 mt-1">{{ t('appReview.title') }}</h2>
                    <p class="v3-muted m-0 text-[15px]">{{ t('appReview.body') }}</p>
                    <div class="mt-3 flex w-full flex-col gap-2">
                        <button type="button" class="v3-btn v3-btn-ink w-full" @click="openStore">
                            {{ t('appReview.rate') }}
                        </button>
                        <button type="button" class="v3-btn w-full" @click="dismiss">
                            {{ t('appReview.later') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
