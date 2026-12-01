<script setup>
// Rows in one card with hairlines between them. A list of plain texts (with
// one pixel icon on one pastel for the whole list), or blocks that carry an
// h3 and a paragraph (then a div, since they were never a list).
import { computed } from 'vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const props = defineProps({
    // Strings, or { title, text }.
    items: { type: Array, required: true },
    icon: { type: String, default: '' },
    tone: { type: String, default: 'mint' },
})

const rows = computed(() => props.items.map((item) => (typeof item === 'string' ? { text: item } : item)))
const blocks = computed(() => rows.value.some((row) => row.title))
</script>

<template>
    <component :is="blocks ? 'div' : 'ul'" class="v3-card pub-rows">
        <component
            :is="blocks ? 'div' : 'li'"
            v-for="(row, index) in rows"
            :key="index"
            class="pub-row"
            :class="{ 'v3-li-top': index > 0, 'pub-row-block': blocks }"
        >
            <span v-if="icon" class="v3-icon-tile v3-pastel" :class="`v3-${tone}`">
                <PixelIcon :name="icon" :size="24" />
            </span>
            <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                <h3 v-if="row.title" class="v3-h3 break-words">{{ row.title }}</h3>
                <p class="pub-row-text">{{ row.text }}</p>
            </div>
        </component>
    </component>
</template>

<style scoped>
.pub-rows {
    margin: 0;
    padding: 0;
    list-style: none;
    overflow: hidden;
}

.pub-row {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 56px;
    padding: 12px 20px;
}

.pub-row-block {
    align-items: flex-start;
    padding: 18px 20px;
}

.pub-row-text {
    margin: 0;
    font-size: 17px;
    line-height: 1.55;
    font-weight: 500;
}

.pub-row-block .pub-row-text {
    font-weight: 400;
    line-height: 1.65;
}

@media (max-width: 599px) {
    .pub-row { padding: 12px 16px; }
    .pub-row-block { padding: 16px; }
}
</style>
