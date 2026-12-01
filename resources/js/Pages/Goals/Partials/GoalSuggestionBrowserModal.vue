<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGoalSuggestionCatalog } from '@/composables/useGoalSuggestionCatalog'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()
const { categories, searchSuggestions } = useGoalSuggestionCatalog()

const props = defineProps({
    open: { type: Boolean, default: false },
})

const emit = defineEmits(['update:open', 'close', 'select'])

const query = ref('')
const activeCategory = ref(null)

const filteredGroups = computed(() =>
    searchSuggestions(query.value, activeCategory.value)
)

const totalResults = computed(() =>
    filteredGroups.value.reduce((sum, g) => sum + g.suggestions.length, 0)
)

watch(() => props.open, (isOpen) => {
    if (isOpen) {
        query.value = ''
        activeCategory.value = null
    }
})

function closeModal() {
    emit('update:open', false)
    emit('close')
}

function selectSuggestion(s) {
    emit('select', {
        title: s.title,
        description: s.description,
        target_lemo: s.target_lemo,
    })
    closeModal()
}

function toggleCategory(catId) {
    activeCategory.value = activeCategory.value === catId ? null : catId
}

function onKeydown(e) {
    if (e.key === 'Escape' && props.open) closeModal()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
    <div
        v-if="open"
        class="hml-safe-overlay fixed inset-0 z-50 flex items-end sm:items-center justify-center overscroll-contain"
        aria-modal="true"
        aria-labelledby="goal-ideas-title"
        role="dialog"
    >
        <!-- backdrop -->
        <div class="v3-shade absolute inset-0" @click="closeModal" />

        <!-- modal -->
        <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-2xl">
            <div class="v3-dialog-head">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h2 id="goal-ideas-title" class="v3-h3">{{ t('suggestions.browser.modalTitle') }}</h2>
                    <p class="v3-muted m-0 text-[15px]">{{ t('suggestions.browser.lead') }}</p>
                </div>
                <button
                    type="button"
                    class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                    :aria-label="t('actions.close')"
                    @click="closeModal"
                >
                    <PixelIcon name="close" :size="14" />
                </button>
            </div>

            <!-- Filters and results share scrolling so short windows can reach both. -->
            <div class="v3-dialog-body">
                <input
                    v-model="query"
                    type="search"
                    class="v3-input"
                    :placeholder="t('suggestions.browser.searchPlaceholder')"
                    :aria-label="t('suggestions.browser.searchPlaceholder')"
                >

                <!-- category chips -->
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="v3-btn v3-btn-sm"
                        :class="!activeCategory ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="!activeCategory ? 'true' : 'false'"
                        @click="activeCategory = null"
                    >
                        {{ t('suggestions.browser.allCategories') }}
                    </button>
                    <button
                        v-for="cat in categories"
                        :key="cat.id"
                        type="button"
                        class="v3-btn v3-btn-sm"
                        :class="activeCategory === cat.id ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="activeCategory === cat.id ? 'true' : 'false'"
                        @click="toggleCategory(cat.id)"
                    >
                        {{ cat.label }}
                    </button>
                </div>

                <!-- empty state -->
                <div v-if="!filteredGroups.length" class="flex flex-col items-center gap-1.5 py-10 text-center">
                    <p class="m-0 text-base font-bold">{{ t('suggestions.browser.noResults') }}</p>
                    <p class="v3-muted m-0 text-sm">{{ t('suggestions.browser.noResultsHint') }}</p>
                </div>

                <!-- grouped results -->
                <template v-else>
                    <section v-for="group in filteredGroups" :key="group.categoryId" class="flex flex-col gap-2">
                        <div class="flex items-baseline gap-2">
                            <h3 class="v3-eyebrow m-0">{{ group.categoryLabel }}</h3>
                            <span class="v3-muted v3-num text-xs font-semibold">{{ group.suggestions.length }}</span>
                        </div>

                        <div
                            v-for="(s, idx) in group.suggestions"
                            :key="idx"
                            class="idea-row"
                        >
                            <div class="flex min-w-0 flex-1 flex-col gap-1" style="flex-basis: 220px">
                                <div class="break-words text-base font-semibold leading-tight">{{ s.title }}</div>
                                <div v-if="s.description" class="v3-muted line-clamp-2 text-[13px]">{{ s.description }}</div>
                                <span class="v3-amt mt-0.5 text-sm">+{{ s.target_lemo }}<LemoIcon /></span>
                            </div>
                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="selectSuggestion(s)">
                                {{ t('suggestions.browser.use') }}
                            </button>
                        </div>
                    </section>
                </template>
            </div>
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

.idea-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 18px;
    background-color: rgb(var(--v3-text) / 0.05);
}
</style>
