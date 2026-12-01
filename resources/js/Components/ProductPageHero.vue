<script setup>
import LemoIcon from '@/Components/LemoIcon.vue'

defineProps({
    eyebrow: {
        type: String,
        default: '',
    },
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: '',
    },
    compact: {
        type: Boolean,
        default: false,
    },
})
</script>

<template>
    <section class="hml-page-hero" :class="{ 'hml-page-hero--compact': compact }">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div v-if="eyebrow || $slots.eyebrow" class="hml-page-eyebrow">
                    <slot name="eyebrow">
                        <LemoIcon />
                        <span>{{ eyebrow }}</span>
                    </slot>
                </div>

                <h1 class="hml-page-title">
                    <slot name="title">{{ title }}</slot>
                </h1>
                <p v-if="description || $slots.description" class="hml-page-lead">
                    <slot name="description">{{ description }}</slot>
                </p>

                <div v-if="$slots.metrics" class="mt-5 flex flex-wrap gap-2">
                    <slot name="metrics" />
                </div>
            </div>

            <div v-if="$slots.actions" class="w-full shrink-0 sm:w-auto">
                <slot name="actions" />
            </div>
        </div>
    </section>
</template>
