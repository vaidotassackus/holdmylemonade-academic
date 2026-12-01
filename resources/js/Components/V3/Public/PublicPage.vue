<script setup>
// The frame of a public page in the v3 look, inside GuestLayout look="v3".
// GuestLayout keeps these pages in its narrow column (max-w-md); `width`
// lets a page step out of it to the wider column it had before, centred.
defineProps({
    width: { type: String, default: '' },
    // A short page (a form): less air between its parts.
    compact: { type: Boolean, default: false },
})
</script>

<template>
    <main
        class="v3 pub-page"
        :class="{ 'pub-page-wide': width, 'pub-page-compact': compact }"
        :style="width ? { '--pub-w': width } : null"
    >
        <slot />
    </main>
</template>

<style scoped>
.pub-page {
    display: flex;
    flex-direction: column;
    gap: 48px;
    padding: 8px 0 24px;
}

.pub-page-wide {
    --pub-fit: min(calc(100vw - 3rem), var(--pub-w));
    width: var(--pub-fit);
    margin-inline: calc((100% - var(--pub-fit)) / 2);
}

.pub-page-compact { gap: 24px; }

@media (max-width: 599px) {
    .pub-page:not(.pub-page-compact) { gap: 36px; }
}
</style>
