<script setup>
// The top of a public page: the h1, a muted lead, and the page's buttons if
// it has any (the ink one first, a line one second).
defineProps({
    title: { type: String, required: true },
    lead: { type: String, default: '' },
})
</script>

<template>
    <header class="flex flex-col gap-4">
        <h1 class="v3-h1 break-words">{{ title }}</h1>
        <p v-if="lead" class="v3-muted m-0 max-w-[60ch] text-[18px] leading-[1.55]">{{ lead }}</p>
        <div v-if="$slots.actions" class="flex flex-wrap gap-3 pt-2">
            <slot name="actions" />
        </div>
    </header>
</template>
