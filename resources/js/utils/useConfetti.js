// resources/js/utils/useConfetti.js
import confetti from 'canvas-confetti'
import { playGoalCompleteSound, playBadgeEarnedSound, playLemoEarnedSound } from './useSounds'
import { fireLottieConfetti } from './useLottieCelebration'

// The v3 look (docs/brand/v3-web.md): flat square pixels in the brand's
// pastels and flame colours, and none at all under prefers-reduced-motion.
// A page is in the look when its shell has the v3 ground.
function isV3Page() {
    return typeof document !== 'undefined' && Boolean(document.querySelector('.hml-app-shell.v3-ground'))
}

const V3_PIXELS = { shapes: ['square'], flat: true, scalar: 0.9, disableForReducedMotion: true }
const V3_COLORS = ['#FFE58F', '#BFEBD2', '#C4DCFF', '#FFCCD9', '#FFD5B8', '#DCD2FF', '#151515']
const V3_GOLD = ['#FFE58F', '#FFD94D', '#F2B528', '#FF9F1C', '#151515']

// Wraps confetti options for the page's look.
function pixels(options, colors = V3_COLORS) {
    return isV3Page() ? { ...options, ...V3_PIXELS, colors } : options
}

// Standard celebration confetti (used for goal completion)
export function fireConfetti(withSound = true) {
    if (withSound) {
        playGoalCompleteSound()
    }

    // The Lottie overlay belongs to the old look; v3 pages get the pixels only.
    if (!isV3Page()) fireLottieConfetti()

    const duration = 2 * 1000 // 2s
    const animationEnd = Date.now() + duration

    const defaults = {
        startVelocity: 35,
        spread: 360,
        ticks: 60,
        zIndex: 9999,
    }

    function randomInRange(min, max) {
        return Math.random() * (max - min) + min
    }

    const interval = setInterval(() => {
        const timeLeft = animationEnd - Date.now()

        if (timeLeft <= 0) {
            return clearInterval(interval)
        }

        const particleCount = 50 * (timeLeft / duration)

        // iš kairės
        confetti(pixels({
            ...defaults,
            particleCount,
            origin: {
                x: randomInRange(0.1, 0.3),
                y: Math.random() - 0.2,
            },
        }))

        // iš dešinės
        confetti(pixels({
            ...defaults,
            particleCount,
            origin: {
                x: randomInRange(0.7, 0.9),
                y: Math.random() - 0.2,
            },
        }))
    }, 250)
}

// Badge/milestone celebration: golden confetti burst
export function fireBadgeConfetti() {
    playBadgeEarnedSound()

    // Golden/yellow color scheme for badges
    const colors = ['#fbbf24', '#f59e0b', '#d97706', '#fcd34d', '#fef3c7']

    // Center burst
    confetti(pixels({
        particleCount: 100,
        spread: 70,
        origin: { y: 0.6 },
        colors,
        zIndex: 9999,
    }, V3_GOLD))

    // Delayed side bursts
    setTimeout(() => {
        confetti(pixels({
            particleCount: 50,
            angle: 60,
            spread: 55,
            origin: { x: 0 },
            colors,
            zIndex: 9999,
        }, V3_GOLD))
        confetti(pixels({
            particleCount: 50,
            angle: 120,
            spread: 55,
            origin: { x: 1 },
            colors,
            zIndex: 9999,
        }, V3_GOLD))
    }, 150)
}

// Lemo coins animation: small yellow particles rising
export function fireLemoAnimation(originX = 0.5, originY = 0.7) {
    playLemoEarnedSound()

    // Lemon yellow colors
    const colors = ['#facc15', '#fde047', '#fef08a']

    confetti({
        particleCount: 30,
        startVelocity: 25,
        spread: 40,
        origin: { x: originX, y: originY },
        colors,
        shapes: ['circle'],
        gravity: 0.8,
        scalar: 0.8,
        ticks: 100,
        zIndex: 9999,
    })
}

// Streak milestone celebration, based on streak length
export function fireStreakCelebration(streakDays) {
    playBadgeEarnedSound()

    // Intensity scales with milestone
    let particleMultiplier = 1
    let colors = ['#f97316', '#fb923c', '#fdba74'] // Orange for basic streaks

    if (streakDays >= 100) {
        particleMultiplier = 3
        colors = ['#a855f7', '#c084fc', '#e879f9', '#fbbf24', '#f59e0b'] // Purple + gold for 100+
    } else if (streakDays >= 30) {
        particleMultiplier = 2
        colors = ['#3b82f6', '#60a5fa', '#93c5fd', '#fbbf24'] // Blue + gold for 30+
    } else if (streakDays >= 7) {
        particleMultiplier = 1.5
        colors = ['#22c55e', '#4ade80', '#86efac', '#fbbf24'] // Green + gold for 7+
    }

    // Fire emoji-shaped burst (approximation with circles)
    const duration = 2500
    const animationEnd = Date.now() + duration

    // Initial big burst
    confetti({
        particleCount: Math.floor(80 * particleMultiplier),
        spread: 100,
        origin: { y: 0.6 },
        colors,
        zIndex: 9999,
    })

    // Continuous smaller bursts
    const interval = setInterval(() => {
        if (Date.now() > animationEnd) {
            return clearInterval(interval)
        }

        confetti({
            particleCount: Math.floor(20 * particleMultiplier),
            spread: 60,
            origin: {
                x: Math.random(),
                y: Math.random() * 0.4 + 0.3,
            },
            colors,
            zIndex: 9999,
        })
    }, 300)
}
