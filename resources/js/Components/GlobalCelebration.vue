<script setup>
import { watch, ref } from 'vue'
import LottieAnimation from '@/Components/LottieAnimation.vue'
import { celebrationState } from '@/utils/useLottieCelebration'
import LedDisplay from '@/Components/V3/LedDisplay.vue'

const visible = ref(false)
const lottieKey = ref(0)
// v3 look: a page whose shell has the v3 ground gets a card with the LED
// crown in place of the Lottie animation, and only for a celebration that
// has words (the daily momentum). The plain goal confetti needs no card.
const isV3 = ref(false)

watch(() => celebrationState.value.show, (newVal) => {
    if (newVal) {
        isV3.value = Boolean(document.querySelector('.hml-app-shell.v3-ground'))
        // Increment key to force re-render of Lottie animation
        lottieKey.value++
        visible.value = !isV3.value || Boolean(celebrationState.value.title)
    } else {
        visible.value = false
    }
})
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div
                v-if="visible && isV3"
                class="v3 pointer-events-none fixed inset-x-0 bottom-0 z-[9999] flex justify-center px-4 pb-[max(24px,var(--hml-safe-area-bottom))]"
            >
                <div class="v3-card v3-popover flex w-full max-w-md items-center gap-4 p-4" role="status" aria-live="polite" style="border-radius: 28px">
                    <LedDisplay show="crown" :size="72" />
                    <div class="min-w-0">
                        <div class="v3-h3">{{ celebrationState.title }}</div>
                        <div v-if="celebrationState.body" class="v3-muted mt-1 text-[15px]">{{ celebrationState.body }}</div>
                    </div>
                </div>
            </div>
            <div
                v-else-if="visible"
                :data-animation-src="celebrationState.animation"
                class="pointer-events-none fixed inset-0 z-[9999] flex items-center justify-center"
            >
                <LottieAnimation
                    :key="lottieKey"
                    :src="celebrationState.animation"
                    :width="500"
                    :height="500"
                    :loop="false"
                    :autoplay="true"
                    :lazy="false"
                    placeholder-color="transparent"
                />
                <div
                    v-if="celebrationState.title"
                    class="absolute bottom-[14%] mx-4 max-w-md rounded-xl border border-amber-400/50 bg-slate-950/95 px-6 py-4 text-center text-white shadow-2xl sm:bottom-[18%]"
                    role="status"
                    aria-live="polite"
                >
                    <div class="text-xl font-bold">{{ celebrationState.title }}</div>
                    <div v-if="celebrationState.body" class="mt-1 text-sm text-slate-200">
                        {{ celebrationState.body }}
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.3s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
