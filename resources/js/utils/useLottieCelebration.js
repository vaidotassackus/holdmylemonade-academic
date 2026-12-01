// Global Lottie celebration state
import { ref } from 'vue'
import { LOTTIE_ANIMATIONS } from './lottieAnimations'

// Reactive state for the global celebration overlay
export const celebrationState = ref({
    show: false,
    animation: LOTTIE_ANIMATIONS.confetti,
    duration: 2500,
    title: '',
    body: '',
})

/**
 * Fire a Lottie celebration animation
 * @param {string} animation - Animation URL (defaults to confetti)
 * @param {number} duration - Duration in ms (defaults to 2500)
 */
export function fireLottieCelebration(animation = LOTTIE_ANIMATIONS.confetti, duration = 2500, copy = {}) {
    celebrationState.value = {
        show: true,
        animation,
        duration,
        title: String(copy?.title || ''),
        body: String(copy?.body || ''),
    }

    setTimeout(() => {
        celebrationState.value.show = false
    }, duration)
}

/**
 * Fire confetti celebration (victory/success animation)
 */
export function fireLottieConfetti() {
    fireLottieCelebration(LOTTIE_ANIMATIONS.success, 2500)
}

/**
 * Fire trophy celebration
 */
export function fireLottieTrophy() {
    fireLottieCelebration(LOTTIE_ANIMATIONS.trophy, 3000)
}

/**
 * Fire star celebration
 */
export function fireLottieStar() {
    fireLottieCelebration(LOTTIE_ANIMATIONS.star, 2000)
}

export function fireDailyMomentumCelebration(title, body) {
    fireLottieCelebration(LOTTIE_ANIMATIONS.fireworks, 3500, { title, body })
}
