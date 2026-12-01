<script setup>
// A section of a public page: an h2 and its text. Paragraphs and lists put
// straight into the slot get the reading type (17 px, about 68 characters).
defineProps({
    title: { type: String, required: true },
})
</script>

<template>
    <section class="flex flex-col gap-4">
        <h2 class="v3-h2 break-words">{{ title }}</h2>
        <div class="pub-body">
            <slot />
        </div>
    </section>
</template>

<style scoped>
.pub-body {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.pub-body > :deep(p),
.pub-body > :deep(ul) {
    margin: 0;
    max-width: 68ch;
    font-size: 17px;
    line-height: 1.65;
}

.pub-body > :deep(ul) {
    padding-left: 1.25em;
    list-style: disc;
}

.pub-body > :deep(ul) > li + li { margin-top: 4px; }
</style>
