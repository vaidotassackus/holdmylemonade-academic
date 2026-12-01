<script setup>
// The streak flame says whether the streak is alive. Lit: a red pixel flame
// with an orange and a yellow core, flickering between two frames in steps
// (still under prefers-reduced-motion). Waiting: one grey flame, still.
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { FLAME_FRAMES, iconPath } from '@/utils/pixelArt'

const props = defineProps({
    lit: { type: Boolean, default: false },
    size: { type: [Number, String], default: 18 },
    // Replaces the default "today is done" / "today still waits" label.
    label: { type: String, default: '' },
})

const { t } = useI18n()
const text = computed(() => props.label
    || t(props.lit ? 'family.streakTooltipTodayActive' : 'family.streakTooltipTodayPending'))
const waiting = iconPath('flame')
</script>

<template>
    <svg
        v-if="lit"
        class="v3-px v3-flame"
        viewBox="0 0 12 12"
        :width="size"
        :height="size"
        shape-rendering="crispEdges"
        xmlns="http://www.w3.org/2000/svg"
        role="img"
        :aria-label="text"
        focusable="false"
    >
        <g class="v3-f1">
            <path v-for="layer in FLAME_FRAMES[0]" :key="layer.fill" :fill="layer.fill" :d="layer.d" />
        </g>
        <g class="v3-f2">
            <path v-for="layer in FLAME_FRAMES[1]" :key="layer.fill" :fill="layer.fill" :d="layer.d" />
        </g>
    </svg>
    <svg
        v-else
        class="v3-px"
        viewBox="0 0 12 12"
        :width="size"
        :height="size"
        shape-rendering="crispEdges"
        xmlns="http://www.w3.org/2000/svg"
        role="img"
        :aria-label="text"
        focusable="false"
        style="opacity: 0.38"
    >
        <path :d="waiting" />
    </svg>
</template>
