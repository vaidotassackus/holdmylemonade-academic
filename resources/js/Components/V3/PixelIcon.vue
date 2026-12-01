<script setup>
// A 12 x 12 pixel icon of the v3 look, in one colour (currentColor).
// The maps live in utils/pixelArt.js. Pixels are drawn without smoothing, so
// the icon stays crisp at any size; multiples of 12 px give even pixels.
// Decorative by default: give `label` when the icon stands alone.
import { computed } from 'vue'
import { iconPath } from '@/utils/pixelArt'

const props = defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 16 },
    label: { type: String, default: '' },
})

const d = computed(() => iconPath(props.name))
</script>

<template>
    <svg
        class="v3-px"
        viewBox="0 0 12 12"
        :width="size"
        :height="size"
        shape-rendering="crispEdges"
        xmlns="http://www.w3.org/2000/svg"
        :role="label ? 'img' : undefined"
        :aria-label="label || undefined"
        :aria-hidden="label ? undefined : 'true'"
        focusable="false"
    >
        <path :d="d" />
    </svg>
</template>
