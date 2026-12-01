<script setup>
import { computed } from 'vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const props = defineProps({
    value: { type: [Number, String], default: 0 },
    size: { type: String, default: 'md' }, // 'sm', 'md', 'lg'
    showLabel: { type: Boolean, default: false },
    label: { type: String, default: 'Lemo' },
    autoWidth: { type: Boolean, default: false },
})

const formatted = computed(() =>
    new Intl.NumberFormat('lt-LT').format(Number(props.value) || 0)
)

const sizeClasses = computed(() => {
    if (props.size === 'sm') return 'text-xs px-2 py-0.5'
    if (props.size === 'lg') return 'text-base px-4 py-2'
    return 'text-sm px-3 py-1'
})

// The Lemo mark is pixel art: 12 or 24 px keep every pixel sharp.
const iconClasses = computed(() => (props.size === 'lg' ? 'h-6 w-6' : 'h-3 w-3'))

const widthClasses = computed(() => {
    if (props.autoWidth) return ''
    if (props.size === 'sm') return 'min-w-[4.25rem]'
    if (props.size === 'lg') return 'min-w-[5.25rem]'
    return 'min-w-[4.75rem]'
})
</script>

<template>
    <span
        class="inline-flex w-fit items-center justify-center gap-1 rounded-full border font-extrabold tabular-nums
               bg-yellow-100 border-yellow-300 text-yellow-900
               dark:bg-yellow-900/40 dark:border-yellow-700 dark:text-yellow-200"
        :class="[sizeClasses, widthClasses]"
    >
    <LemoIcon :class="iconClasses" />
    <span>{{ formatted }}</span>
    <span v-if="showLabel" class="text-[10px] font-extrabold leading-none opacity-80">
      {{ label }}
    </span>
  </span>
</template>
