<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    titleKey: { type: String, default: '' },
    title: { type: String, default: '' },
    descKey: { type: String, default: '' },
    description: { type: String, default: '' },
    lemo: { type: Number, required: true },
    selected: { type: Boolean, default: false },
})

const emit = defineEmits(['select'])

const title = computed(() => props.title || (props.titleKey ? t(props.titleKey) : ''))
const description = computed(() => props.description || (props.descKey ? t(props.descKey) : ''))
</script>

<template>
    <button
        type="button"
        class="w-full text-left p-4 rounded-xl border-2 transition-all duration-200 hover:shadow-md"
        :class="{
            'border-amber-400 bg-amber-50 shadow-md': selected,
            'border-gray-200 bg-white hover:border-amber-300': !selected,
        }"
        @click="emit('select')"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
                <h3 class="font-medium text-gray-900 truncate">{{ title }}</h3>
                <p v-if="description" class="text-sm text-gray-500 mt-1 line-clamp-2">{{ description }}</p>
            </div>
            <div class="flex-shrink-0">
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-sm font-medium bg-yellow-100 text-yellow-800">
                    {{ lemo }}
                </span>
            </div>
        </div>
    </button>
</template>
