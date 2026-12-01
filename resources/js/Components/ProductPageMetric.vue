<script setup>
import { computed } from 'vue'

const props = defineProps({
    tone: {
        type: String,
        default: 'slate',
    },
})

const tones = {
    slate: {
        shell: 'border-slate-200 bg-white/75 text-slate-600 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-300',
        dot: 'bg-slate-300 dark:bg-slate-500',
    },
    indigo: {
        shell: 'border-indigo-200 bg-white/85 text-slate-700 dark:border-indigo-900/70 dark:bg-slate-900/80 dark:text-slate-200',
        dot: 'bg-indigo-500',
    },
    amber: {
        shell: 'border-amber-300 bg-amber-100/80 text-amber-950 dark:border-amber-500/40 dark:bg-slate-900/80 dark:text-amber-100',
        dot: 'bg-amber-500',
    },
    emerald: {
        shell: 'border-emerald-200 bg-emerald-50/80 text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100',
        dot: 'bg-emerald-500',
    },
    sky: {
        shell: 'border-sky-200 bg-sky-50/80 text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
        dot: 'bg-sky-500',
    },
}

const toneClasses = computed(() => tones[props.tone] ?? tones.slate)
</script>

<template>
    <span class="hml-page-metric" :class="toneClasses.shell">
        <slot name="icon">
            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="toneClasses.dot" />
        </slot>
        <strong class="font-semibold">
            <slot />
        </strong>
    </span>
</template>
