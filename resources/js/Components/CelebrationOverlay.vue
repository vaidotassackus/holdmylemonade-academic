<script setup>
import { ref, watch } from 'vue'
import LottieAnimation from '@/Components/LottieAnimation.vue'
import { LOTTIE_ANIMATIONS } from '@/utils/lottieAnimations'

const props = defineProps({
    show: { type: Boolean, default: false },
    duration: { type: Number, default: 2500 }, // ms
})

const emit = defineEmits(['done'])

const lottieRef = ref(null)
const visible = ref(false)

watch(() => props.show, (newVal) => {
    if (newVal) {
        visible.value = true
        // Auto-hide after duration
        setTimeout(() => {
            visible.value = false
            emit('done')
        }, props.duration)
    }
})
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div
                v-if="visible"
                class="fixed inset-0 z-[9999] pointer-events-none flex items-center justify-center"
            >
                <LottieAnimation
                    ref="lottieRef"
                    :src="LOTTIE_ANIMATIONS.confetti"
                    :width="400"
                    :height="400"
                    :loop="false"
                    :autoplay="true"
                    :lazy="false"
                    placeholder-color="transparent"
                />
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
