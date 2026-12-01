<script setup>
// A goal as a pastel row: checkbox, title, "+N" with the Lemo mark.
// The whole row is the button. Goals carry no icons of their own.
import { ref, watch } from 'vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const props = defineProps({
    title: { type: String, required: true },
    lemo: { type: [Number, String], default: null },
    // lemon, mint, sky, berry, peach or lilac
    tone: { type: String, default: 'lemon' },
    done: { type: Boolean, default: false },
    waiting: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    // What a screen reader says in place of the title, e.g. "Complete: ...".
    label: { type: String, default: '' },
})

defineEmits(['press'])

// When the goal turns done on screen the row squashes, overshoots and
// settles (the keyframes in v3.css, off under reduced motion).
const pop = ref(false)
watch(() => props.done, (to, from) => {
    if (to && !from) pop.value = true
})
</script>

<template>
    <button
        type="button"
        class="v3-goal v3-pastel"
        :class="[`v3-${waiting ? 'sky' : tone}`, { 'v3-goal-done': done, 'v3-goal-busy': busy, 'v3-goal-pop': pop }]"
        :disabled="done || waiting || busy"
        :aria-label="label || undefined"
        :aria-busy="busy ? 'true' : undefined"
        @click="$emit('press')"
        @animationend="pop = false"
    >
        <PastelCheckbox :state="done ? 'on' : (waiting ? 'wait' : '')" size="lg" />
        <span class="flex min-w-0 flex-col gap-0.5">
            <span class="v3-goal-title break-words">{{ title }}</span>
            <span v-if="$slots.default" class="v3-small"><slot /></span>
        </span>
        <span v-if="lemo !== null && lemo !== ''" class="v3-amt">+{{ lemo }}<LemoIcon /></span>
    </button>
</template>
