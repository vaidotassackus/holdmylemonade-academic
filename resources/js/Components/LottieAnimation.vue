<script setup>
import { ref, onMounted, onUnmounted } from 'vue'

const props = defineProps({
    // Path to JSON file in public folder (e.g., '/animations/lemo-coin.json')
    src: { type: String, required: true },
    // Play automatically
    autoplay: { type: Boolean, default: true },
    // Loop animation
    loop: { type: Boolean, default: true },
    // Animation speed (1 = normal)
    speed: { type: Number, default: 1 },
    // Width/height
    width: { type: [String, Number], default: 'auto' },
    height: { type: [String, Number], default: 'auto' },
    // Lazy load (delay until idle)
    lazy: { type: Boolean, default: true },
    // Placeholder background color
    placeholderColor: { type: String, default: '#fef3c7' },
})

const emit = defineEmits(['complete', 'loaded'])

const container = ref(null)
const isLoaded = ref(false)
let animation = null

function formatSize(val) {
    if (val === 'auto') return 'auto'
    if (typeof val === 'number') return `${val}px`
    return val
}

async function initAnimation() {
    if (!container.value) return

    // Dynamic import: only loads when needed
    const lottie = (await import('lottie-web/build/player/lottie_light')).default

    // Load animation data
    let animationData = null
    try {
        const response = await fetch(props.src)
        animationData = await response.json()
    } catch (e) {
        console.warn('Failed to load Lottie animation:', props.src, e)
        return
    }

    animation = lottie.loadAnimation({
        container: container.value,
        renderer: 'svg',
        loop: props.loop,
        autoplay: props.autoplay,
        animationData,
    })

    animation.setSpeed(props.speed)

    animation.addEventListener('complete', () => {
        emit('complete')
    })

    // Set loaded immediately: animation is ready
    isLoaded.value = true
    emit('loaded')
}

onMounted(() => {
    if (props.lazy) {
        // Delay loading until browser is idle or after 200ms
        if ('requestIdleCallback' in window) {
            requestIdleCallback(() => initAnimation(), { timeout: 500 })
        } else {
            setTimeout(() => initAnimation(), 200)
        }
    } else {
        initAnimation()
    }
})

onUnmounted(() => {
    if (animation) {
        animation.destroy()
        animation = null
    }
})

// Expose methods for parent control
function play() {
    animation?.play()
}

function pause() {
    animation?.pause()
}

function stop() {
    animation?.stop()
}

defineExpose({ play, pause, stop })
</script>

<template>
    <div
        class="lottie-wrapper"
        :style="{
            width: formatSize(width),
            height: formatSize(height),
        }"
    >
        <!-- Placeholder shown until animation loads -->
        <div
            v-if="!isLoaded"
            class="lottie-placeholder"
            :style="{ backgroundColor: placeholderColor }"
        />
        <!-- Animation container -->
        <div
            ref="container"
            class="lottie-container"
            :class="{ 'lottie-loaded': isLoaded }"
        />
    </div>
</template>

<style scoped>
.lottie-wrapper {
    position: relative;
    overflow: hidden;
}
.lottie-placeholder {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    opacity: 0.5;
    animation: pulse 1.5s ease-in-out infinite;
}
.lottie-container {
    width: 100%;
    height: 100%;
    opacity: 0;
    transition: opacity 0.3s ease-in;
}
.lottie-container.lottie-loaded {
    opacity: 1;
}
@keyframes pulse {
    0%, 100% { opacity: 0.4; }
    50% { opacity: 0.7; }
}
</style>
