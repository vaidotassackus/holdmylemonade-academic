<script setup>
// Progress as square segments, ten by default (or one a thing when few).
// Pass `value` as a percentage, or `on` as the number of lit segments.
// Any progress lights at least one segment, and only 100% lights them all.
import { computed } from 'vue'

const props = defineProps({
    value: { type: Number, default: 0 },
    on: { type: Number, default: null },
    total: { type: Number, default: 10 },
    large: { type: Boolean, default: false },
    // Without a label the bar is decorative: the numbers stand next to it.
    label: { type: String, default: '' },
})

const count = computed(() => Math.max(1, Math.round(props.total)))
const lit = computed(() => {
    if (props.on !== null) return Math.max(0, Math.min(count.value, Math.round(props.on)))

    const value = Math.max(0, Math.min(100, Number(props.value) || 0))
    if (value <= 0) return 0
    if (value >= 100) return count.value
    return Math.max(1, Math.min(count.value - 1, Math.round((value / 100) * count.value)))
})
</script>

<template>
    <span
        class="v3-segs"
        :class="{ 'v3-segs-lg': large }"
        :role="label ? 'img' : undefined"
        :aria-label="label || undefined"
        :aria-hidden="label ? undefined : 'true'"
    >
        <i v-for="n in count" :key="n" :class="{ on: n <= lit }" />
    </span>
</template>
