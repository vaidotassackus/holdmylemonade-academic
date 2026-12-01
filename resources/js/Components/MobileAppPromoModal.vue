<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import LemoIcon from '@/Components/LemoIcon.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()
const visible = ref(true)

const appStoreUrl = 'https://apps.apple.com/lt/app/hold-my-lemonade/id6755819137'
const googlePlayUrl = 'https://play.google.com/store/apps/details?id=com.holdmylemonade.app'

function close() {
    visible.value = false
    document.body.style.overflow = ''
    document.removeEventListener('keydown', onKeydown)
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        close()
    }
}

onMounted(() => {
    document.body.style.overflow = 'hidden'
    document.addEventListener('keydown', onKeydown)

    axios.post('/mobile-app-promo/shown').catch(() => {
        // If persistence fails, the suggestion may be offered again later.
    })
})

onBeforeUnmount(() => {
    document.body.style.overflow = ''
    document.removeEventListener('keydown', onKeydown)
})
</script>

<!-- v3 look: the LED Lemo on mint (the colour of done), the two stores as rows. -->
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
                class="hml-safe-overlay v3-shade fixed inset-0 z-[10000] flex items-end justify-center sm:items-center"
                @click.self="close"
            >
                <section
                    class="hml-modal-panel v3 v3-card v3-dialog relative w-full sm:max-w-3xl"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="mobile-app-promo-title"
                >
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round absolute right-4 top-4 z-20"
                        :aria-label="t('mobileAppPromo.closeLabel')"
                        @click="close"
                    >
                        <PixelIcon name="close" :size="14" />
                    </button>

                    <div class="grid sm:grid-cols-[0.85fr_1.15fr]">
                        <div class="v3-pastel v3-mint hidden flex-col items-center justify-center gap-5 p-8 sm:flex">
                            <LedDisplay show="lemo" :size="168" />
                            <span class="v3-pill v3-pill-card">{{ t('mobileAppPromo.today') }}</span>
                        </div>

                        <div class="flex flex-col gap-4 px-6 pb-7 pt-14 sm:px-10 sm:pb-10 sm:pt-12">
                            <div class="sm:hidden"><LedDisplay show="lemo" :size="88" /></div>
                            <p class="v3-eyebrow m-0">{{ t('mobileAppPromo.eyebrow') }}</p>
                            <h2 id="mobile-app-promo-title" class="v3-h2">{{ t('mobileAppPromo.title') }}</h2>
                            <p class="v3-muted m-0 text-base">{{ t('mobileAppPromo.body') }}</p>

                            <span class="v3-pill v3-pastel v3-mint self-start">
                                <PixelIcon name="check" :size="10" />{{ t('mobileAppPromo.benefit') }}
                            </span>

                            <div class="mt-2 grid gap-2.5">
                                <a :href="appStoreUrl" target="_blank" rel="noopener noreferrer" class="store-row store-row--ink">
                                    <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M16.37 1.98c.06.93-.27 1.84-.78 2.59-.63.91-1.68 1.6-2.68 1.52-.09-.93.3-1.9.88-2.64.58-.75 1.64-1.48 2.58-1.47zM21.5 17.08c-.46 1.06-.68 1.53-1.26 2.47-.81 1.27-1.95 2.86-3.36 2.87-1.26.01-1.58-.82-3.29-.82s-2.07.8-3.31.83c-1.4.02-2.47-1.44-3.28-2.71-2.27-3.6-2.5-7.82-1.11-9.96.99-1.55 2.58-2.47 4.08-2.49 1.27-.02 2.47.86 3.29.86.8 0 2.3-1.06 3.87-.91.66.03 2.52.27 3.71 2.02-.1.06-2.21 1.28-2.19 3.82.02 3.05 2.67 4.07 2.85 4.15z" /></svg>
                                    <span class="flex flex-col text-left">
                                        <span class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('mobileAppPromo.downloadOn') }}</span>
                                        <span class="text-lg font-bold leading-5">App Store</span>
                                    </span>
                                    <PixelIcon name="next" :size="14" class="ml-auto" />
                                </a>

                                <a :href="googlePlayUrl" target="_blank" rel="noopener noreferrer" class="store-row store-row--line">
                                    <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M3.6 2.4c-.46-.26-.98-.21-1.38.11L13.5 13.8l3.1-3.1-9.66-8.3-.34-.2zM14.6 12l2.89 2.9 3.2-1.85c.6-.35.6-1.23 0-1.58l-3.2-1.85L14.6 12zM13.5 13.8L2.22 3.49c-.2.2-.32.49-.32.81v15.4c0 .32.12.61.32.81L13.5 13.8zM14.6 12l3.1 3.1-9.66 8.3c.47.21 1 .17 1.45-.08l7-4.04 4.2-2.42c.6-.35.6-1.23 0-1.58l-4.2-2.42-7-4.04c-.45-.26-.98-.29-1.45-.08L14.6 12z" /></svg>
                                    <span class="flex flex-col text-left">
                                        <span class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('mobileAppPromo.getItOn') }}</span>
                                        <span class="text-lg font-bold leading-5">Google Play</span>
                                    </span>
                                    <PixelIcon name="next" :size="14" class="ml-auto" />
                                </a>
                            </div>

                            <button type="button" class="v3-link self-center" @click="close">
                                {{ t('mobileAppPromo.continueWeb') }}
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.store-row {
    display: flex;
    align-items: center;
    gap: 16px;
    min-height: 60px;
    padding: 10px 20px;
    border-radius: 20px;
    text-decoration: none;
}
.store-row--ink { background-color: rgb(var(--v3-button)); color: rgb(var(--v3-on-button)); }
.store-row--line { border: 1.5px solid rgb(var(--v3-text)); color: rgb(var(--v3-text)); }
</style>
