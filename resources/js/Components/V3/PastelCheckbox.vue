<script setup>
// The checkbox of a goal: a rounded square with an ink border. Done is ink
// with a mint pixel check, waiting for a parent is sky with the hourglass.
// It is a picture of the state; the row or button around it is the control.
// When it turns done while on screen, the check draws itself in pixel by
// pixel, 18 ms each, left to right; under reduced motion it is simply there.
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { PIXEL_ICONS } from '@/utils/pixelArt'

const PIXEL_MS = 18

const props = defineProps({
    // '', 'on' or 'wait'
    state: { type: String, default: '' },
    // 'sm' 24 px, 'md' 28 px, 'lg' 32 px
    size: { type: String, default: 'md' },
})

const ICON = { sm: 14, md: 18, lg: 20 }

// The check's pixels in drawing order: along the stroke, left to right.
const CHECK_PIXELS = PIXEL_ICONS.check
    .flatMap((row, y) => [...row].map((char, x) => (char === '.' ? null : [x, y])))
    .filter(Boolean)
    .sort((a, b) => a[0] - b[0] || b[1] - a[1])

const drawn = ref(null)
const drawPath = computed(() => CHECK_PIXELS
    .slice(0, drawn.value ?? 0)
    .map(([x, y]) => `M${x} ${y}h1v1h-1z`)
    .join(''))

let timer = null

function stop() {
    if (timer !== null) {
        window.clearInterval(timer)
        timer = null
    }
    drawn.value = null
}

function reducedMotion() {
    return typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

watch(() => props.state, (to, from) => {
    stop()
    if (to !== 'on' || from === 'on' || reducedMotion()) return
    drawn.value = 0
    timer = window.setInterval(() => {
        drawn.value += 1
        if (drawn.value >= CHECK_PIXELS.length) stop()
    }, PIXEL_MS)
})

onBeforeUnmount(stop)
</script>

<template>
    <span
        class="v3-cbx"
        :class="{
            'v3-cbx-on': state === 'on',
            'v3-cbx-wait': state === 'wait',
            'v3-cbx-sm': size === 'sm',
            'v3-cbx-lg': size === 'lg',
        }"
        aria-hidden="true"
    >
        <svg
            v-if="state === 'on' && drawn !== null"
            class="v3-px"
            viewBox="0 0 12 12"
            :width="ICON[size] ?? 18"
            :height="ICON[size] ?? 18"
            shape-rendering="crispEdges"
            xmlns="http://www.w3.org/2000/svg"
            focusable="false"
        >
            <path :d="drawPath" />
        </svg>
        <PixelIcon v-else-if="state === 'on'" name="check" :size="ICON[size] ?? 18" />
        <PixelIcon v-else-if="state === 'wait'" name="wait" :size="(ICON[size] ?? 18) - 2" />
    </span>
</template>
