<script setup>
// A person: their photo, or their initial on their pastel (a kid's own
// colour, lemon for a grown-up).
import { computed } from 'vue'

const props = defineProps({
    name: { type: String, default: '' },
    src: { type: String, default: '' },
    tone: { type: String, default: 'lemon' },
    size: { type: Number, default: 36 },
})

const initial = computed(() => {
    const value = String(props.name ?? '').trim()
    return value ? Array.from(value)[0].toLocaleUpperCase() : '?'
})
const box = computed(() => ({
    width: `${props.size}px`,
    height: `${props.size}px`,
    fontSize: `${Math.round(props.size * 0.43)}px`,
}))
</script>

<template>
    <span class="v3-ava" :class="`v3-${tone}`" :style="box" aria-hidden="true">
        <img v-if="src" :src="src" alt="">
        <template v-else>{{ initial }}</template>
    </span>
</template>
