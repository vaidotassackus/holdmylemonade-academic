<script setup>
// The signature of the v3 look: 16 x 16 round dots on a black rounded square.
// `show` is 'lemo', the name of a pixel icon, or a number such as 3 or '+5'.
// A new picture steps in column by column, left to right, 22 ms a column.
// Under prefers-reduced-motion the picture is simply there.
// At rest Lemo, the crown and the gift hop one dot up and back about every
// 3.6 s (iOS design-v3.md); under reduced motion they stand still.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { LED_DIM_PATH, LED_SIZE, blankLedFrame, ledFrame, ledLayers, ledSweep } from '@/utils/pixelArt'

const COLUMN_MS = 22
const HOPPERS = ['lemo', 'crown', 'gift']

const props = defineProps({
    show: { type: [String, Number], default: 'lemo' },
    size: { type: [Number, String], default: 96 },
    label: { type: String, default: '' },
})

function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

const frame = ref(prefersReducedMotion() ? ledFrame(props.show) : blankLedFrame())
const layers = computed(() => ledLayers(frame.value))
const box = computed(() => {
    const size = typeof props.size === 'number' ? `${props.size}px` : props.size
    return { width: size, height: size }
})

const sweeping = ref(true)
const hops = computed(() => !sweeping.value && HOPPERS.includes(String(props.show)))

let timer = null

function stop() {
    if (timer !== null) {
        window.clearInterval(timer)
        timer = null
    }
    sweeping.value = false
}

function change(to) {
    stop()
    const next = ledFrame(to)

    if (prefersReducedMotion()) {
        frame.value = next
        return
    }

    sweeping.value = true
    const prev = frame.value
    let column = 0
    timer = window.setInterval(() => {
        frame.value = ledSweep(prev, next, column)
        column += 1
        if (column >= LED_SIZE) stop()
    }, COLUMN_MS)
}

onMounted(() => change(props.show))
watch(() => props.show, (to) => change(to))
onBeforeUnmount(stop)
</script>

<template>
    <span class="v3-led" :style="box">
        <svg
            viewBox="0 0 16 16"
            xmlns="http://www.w3.org/2000/svg"
            :role="label ? 'img' : undefined"
            :aria-label="label || undefined"
            :aria-hidden="label ? undefined : 'true'"
            focusable="false"
        >
            <path class="v3-led-dim" :d="LED_DIM_PATH" />
            <g :class="{ 'v3-led-hop': hops }">
                <path
                    v-for="layer in layers"
                    :key="layer.color"
                    class="v3-led-lit"
                    :stroke="layer.color"
                    :d="layer.d"
                />
            </g>
        </svg>
    </span>
</template>
