<script setup>
// The trail above a public page in the v3 look. Only the article pages use
// it; they sit inside a `.v3` scope, which gives the colours.
import { Link } from '@inertiajs/vue3'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

defineProps({
    items: {
        type: Array,
        required: true,
        // Each item: { label: string, href?: string }
        // Last item should have no href (current page)
    },
})
</script>

<template>
    <nav aria-label="Breadcrumb">
        <ol class="v3-small m-0 flex list-none flex-wrap items-center gap-x-2 p-0">
            <li v-for="(item, i) in items" :key="i" class="flex min-w-0 items-center gap-2">
                <PixelIcon v-if="i > 0" name="next" :size="12" class="v3-muted" />
                <Link
                    v-if="item.href"
                    :href="item.href"
                    class="crumb-link v3-muted"
                >
                    {{ item.label }}
                </Link>
                <span v-else aria-current="page" class="max-w-[200px] truncate sm:max-w-none">
                    {{ item.label }}
                </span>
            </li>
        </ol>
    </nav>
</template>

<style scoped>
/* A text link with a 44 px target that turns ink and underlined on hover. */
.crumb-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    text-decoration: none;
}

.crumb-link:hover {
    color: rgb(var(--v3-text));
    text-decoration: underline;
    text-underline-offset: 3px;
}
</style>
