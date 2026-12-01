<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import LemoBadge from '@/Components/LemoBadge.vue'

const { t } = useI18n()

const props = defineProps({
    goal: {
        type: Object,
        required: true,
    },
})

const emit = defineEmits(['open-reflection'])

const completedAt = computed(() => {
    if (!props.goal.completed_at) return ''
    return new Date(props.goal.completed_at).toLocaleDateString()
})

const hasReflection = computed(() => !!props.goal.reflection)

const feelingEmoji = computed(() => {
    const feeling = props.goal.reflection?.feeling
    if (!feeling) return null
    const emojis = {
        proud: '😊',
        happy: '😄',
        accomplished: '🏆',
        challenging: '💪',
        relieved: '😌',
    }
    return emojis[feeling] || null
})

function openReflection() {
    emit('open-reflection', props.goal)
}
</script>

<template>
    <div class="bg-white dark:bg-slate-900 rounded-2xl border dark:border-slate-700 shadow-sm p-4 hover:shadow-md transition-shadow min-w-0 overflow-hidden">
        <!-- Header with status -->
        <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
                <h4 class="font-semibold text-gray-900 dark:text-slate-100 truncate">
                    {{ goal.title }}
                </h4>
                <p v-if="goal.description" class="text-sm text-gray-500 dark:text-slate-400 mt-1 line-clamp-2">
                    {{ goal.description }}
                </p>
            </div>
            <span class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-200">
                ✅
            </span>
        </div>

        <!-- Meta info -->
        <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
            <!-- Lemo earned -->
            <LemoBadge :value="goal.target_lemo" size="sm" :show-label="true" />

            <!-- Completion date -->
            <span class="text-gray-500 dark:text-slate-400 text-xs">
                {{ t('history.card.completed') }}: {{ completedAt }}
            </span>
        </div>

        <!-- Reflection section -->
        <div class="mt-4 pt-3 border-t border-gray-100 dark:border-slate-700">
            <div v-if="hasReflection" class="space-y-2">
                <div class="flex items-center gap-2">
                    <span v-if="feelingEmoji" class="text-lg">{{ feelingEmoji }}</span>
                    <span class="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">
                        {{ t(`history.reflection.feelings.${goal.reflection.feeling}`, goal.reflection.feeling) }}
                    </span>
                </div>
                <p class="text-sm text-gray-700 dark:text-slate-300 leading-relaxed">
                    {{ goal.reflection.content }}
                </p>
                <button
                    @click="openReflection"
                    class="text-xs text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 font-medium"
                >
                    {{ t('history.card.editReflection') }}
                </button>
            </div>

            <button
                v-else
                @click="openReflection"
                class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl border-2 border-dashed border-gray-200 dark:border-slate-600 text-gray-500 dark:text-slate-400 hover:border-indigo-300 hover:text-indigo-600 dark:hover:border-indigo-500 dark:hover:text-indigo-400 transition-colors text-sm"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                </svg>
                {{ t('history.card.addReflection') }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>
