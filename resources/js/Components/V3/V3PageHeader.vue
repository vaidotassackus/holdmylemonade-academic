<script setup>
// The top of a v3 page: a small line of counts or a date, the title, and on
// the right the one thing the page starts (a button, the balance).
defineProps({
    eyebrow: { type: String, default: '' },
    title: { type: String, required: true },
    description: { type: String, default: '' },
})
</script>

<template>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex min-w-0 flex-col gap-2.5">
            <span v-if="eyebrow || $slots.eyebrow" class="v3-eyebrow">
                <slot name="eyebrow">{{ eyebrow }}</slot>
            </span>
            <h1 class="v3-h1 break-words"><slot name="title">{{ title }}</slot></h1>
            <p v-if="description || $slots.description" class="v3-muted m-0 max-w-2xl text-base">
                <slot name="description">{{ description }}</slot>
            </p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
