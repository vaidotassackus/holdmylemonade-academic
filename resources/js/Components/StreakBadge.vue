<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
    currentStreak: { type: Number, default: 0 },
    longestStreak: { type: Number, default: 0 },
    size: { type: String, default: 'md' }, // 'sm', 'md', 'lg'
    showLongest: { type: Boolean, default: true },
    active: { type: Boolean, default: true }, // false = didn't complete goal today
    pulseKey: { type: Number, default: 0 },
})

const isPulsing = ref(false)
let pulseTimeout = null

watch(
    () => props.pulseKey,
    (next, prev) => {
        if (next === prev) return

        isPulsing.value = false
        if (pulseTimeout) {
            clearTimeout(pulseTimeout)
        }

        const startPulse = () => {
            isPulsing.value = true
            pulseTimeout = setTimeout(() => {
                isPulsing.value = false
            }, 220)
        }

        if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(startPulse)
            return
        }

        startPulse()
    }
)

onBeforeUnmount(() => {
    if (pulseTimeout) {
        clearTimeout(pulseTimeout)
    }
})

const sizeClasses = computed(() => {
    if (props.size === 'sm') return 'text-xs px-2 py-0.5'
    if (props.size === 'lg') return 'text-lg px-4 py-2'
    return 'text-base px-3 py-1.5'
})

const flameSizeClasses = computed(() => {
    if (props.size === 'sm') return 'text-sm'
    if (props.size === 'lg') return 'text-xl'
    return 'text-base'
})

const widthClasses = computed(() => {
    if (props.size === 'sm') return 'min-w-[3.75rem] justify-center tabular-nums'
    if (props.size === 'lg') return 'min-w-[5rem] justify-center tabular-nums'
    return 'min-w-[4.25rem] justify-center tabular-nums'
})

const flameStyle = computed(() => {
    if (!props.active || props.currentStreak === 0) return 'grayscale opacity-40'
    if (props.currentStreak >= 100) return 'animate-pulse'
    if (props.currentStreak >= 30) return ''
    return ''
})

const badgeStyle = computed(() => {
    if (!props.active || props.currentStreak === 0) {
        // Inactive/grey style
        return {
            background: 'linear-gradient(135deg, #F5F5F5 0%, #E0E0E0 100%)',
            borderColor: '#9E9E9E',
            boxShadow: 'inset 0 1px 0 rgba(255,255,255,.7)',
            color: '#5B5B5B',
            fontWeight: '800',
        }
    }
    // Active/orange style
    return {
        background: 'linear-gradient(135deg, #FFF5E6 0%, #FFE4CC 100%)',
        borderColor: '#FF8C42',
        boxShadow: 'inset 0 1px 0 rgba(255,255,255,.7)',
        color: '#9B2C0F',
        fontWeight: '800',
    }
})
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full border"
        :class="[sizeClasses, widthClasses, { 'streak-pop': isPulsing }]"
        :style="badgeStyle"
    >
        <span class="leading-none" :class="[flameStyle, flameSizeClasses]">🔥</span>
        <span>{{ currentStreak }}</span>
        <span
            v-if="showLongest && longestStreak > currentStreak"
            class="text-xs font-normal opacity-60"
        >
            ({{ longestStreak }})
        </span>
    </span>
</template>

<style scoped>
.streak-pop {
    animation: streak-pop 220ms cubic-bezier(0.2, 0.85, 0.32, 1.35);
    transform-origin: center;
}

@keyframes streak-pop {
    0% {
        transform: scale(1);
    }
    40% {
        transform: scale(1.09);
    }
    100% {
        transform: scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .streak-pop {
        animation: none;
    }
}
</style>
