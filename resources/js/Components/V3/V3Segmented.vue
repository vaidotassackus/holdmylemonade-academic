<script setup>
// Tabs or a filter as one pill: the choice that is on is ink. It scrolls
// sideways when the choices do not fit, with the edge that has more behind
// it fading out and the chosen one kept in view.
import { ref } from 'vue'
import { useEdgeFade } from '@/composables/useEdgeFade'

const props = defineProps({
    // [{ key, label, count? }]
    items: { type: Array, required: true },
    modelValue: { type: [String, Number], default: '' },
    label: { type: String, default: '' },
})

defineEmits(['update:modelValue'])

const rowEl = ref(null)
const { moreStart, moreEnd } = useEdgeFade(rowEl, {
    selected: '[aria-pressed="true"]',
    watchSource: () => [props.modelValue, props.items.length],
})
</script>

<template>
    <div
        ref="rowEl"
        class="v3-seg"
        :class="{ 'v3-fade-start': moreStart, 'v3-fade-end': moreEnd }"
        role="group"
        :aria-label="label || undefined"
    >
        <button
            v-for="item in items"
            :key="item.key"
            type="button"
            class="v3-seg-item"
            :class="{ 'v3-seg-on': item.key === modelValue }"
            :aria-pressed="item.key === modelValue ? 'true' : 'false'"
            @click="$emit('update:modelValue', item.key)"
        >
            <span>{{ item.label }}</span>
            <span v-if="item.count !== undefined && item.count !== null" class="v3-num">{{ item.count }}</span>
        </button>
    </div>
</template>
