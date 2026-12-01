<script setup>
import { computed, ref } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import V3Segmented from '@/Components/V3/V3Segmented.vue'
import { Head, Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'

const { t } = useI18n()
const { localizedUrl } = useLocalizedRoutes()

const search = ref('')
const activeCategory = ref('all')
const openKey = ref('addKid')

const categories = [
    { key: 'all', labelKey: 'faq.categories.all' },
    { key: 'start', labelKey: 'faq.categories.start' },
    { key: 'goals', labelKey: 'faq.categories.goals' },
    { key: 'lemo', labelKey: 'faq.categories.lemo' },
    { key: 'awards', labelKey: 'faq.categories.awards' },
    { key: 'account', labelKey: 'faq.categories.account' },
]

const questions = [
    { key: 'addKid', category: 'start', titleKey: 'faq.q.addKid.title', bodyKey: 'faq.q.addKid.body' },
    { key: 'inviteAdult', category: 'start', titleKey: 'faq.q.inviteAdult.title', bodyKey: 'faq.q.inviteAdult.body' },
    { key: 'primaryAdult', category: 'account', titleKey: 'faq.q.primaryAdult.title', bodyKey: 'faq.q.primaryAdult.body' },
    { key: 'getLemo', category: 'lemo', titleKey: 'faq.q.getLemo.title', bodyKey: 'faq.q.getLemo.body' },
    { key: 'editGoals', category: 'goals', titleKey: 'faq.q.editGoals.title', bodyKey: 'faq.q.editGoals.body' },
    { key: 'streaks', category: 'goals', titleKey: 'faq.q.streaks.title', bodyKey: 'faq.q.streaks.body' },
    { key: 'redeemAwards', category: 'awards', titleKey: 'faq.q.redeemAwards.title', bodyKey: 'faq.q.redeemAwards.body' },
    { key: 'completeGoal', category: 'goals', titleKey: 'faq.q.completeGoal.title', bodyKey: 'faq.q.completeGoal.body' },
    { key: 'switchAccounts', category: 'account', titleKey: 'faq.q.switchAccounts.title', bodyKey: 'faq.q.switchAccounts.body' },
    { key: 'badges', category: 'goals', titleKey: 'faq.q.badges.title', bodyKey: 'faq.q.badges.body' },
    { key: 'deleteGoal', category: 'goals', titleKey: 'faq.q.deleteGoal.title', bodyKey: 'faq.q.deleteGoal.body' },
    { key: 'notifications', category: 'account', titleKey: 'faq.q.notifications.title', bodyKey: 'faq.q.notifications.body' },
    { key: 'changePassword', category: 'account', titleKey: 'faq.q.changePassword.title', bodyKey: 'faq.q.changePassword.body' },
    { key: 'familyBalance', category: 'lemo', titleKey: 'faq.q.familyBalance.title', bodyKey: 'faq.q.familyBalance.body' },
    { key: 'activityFeed', category: 'start', titleKey: 'faq.q.activityFeed.title', bodyKey: 'faq.q.activityFeed.body' },
]

const normalizedSearch = computed(() => search.value.trim().toLowerCase())

const filteredQuestions = computed(() => {
    return questions.filter((question) => {
        const matchesCategory = activeCategory.value === 'all' || question.category === activeCategory.value
        if (!matchesCategory) return false

        const query = normalizedSearch.value
        if (!query) return true

        const title = t(question.titleKey).toLowerCase()
        const body = t(question.bodyKey).replace(/<[^>]*>/g, ' ').toLowerCase()

        return title.includes(query) || body.includes(query)
    })
})

const activeCategoryLabel = computed(() => {
    const category = categories.find((item) => item.key === activeCategory.value) ?? categories[0]
    return t(category.labelKey)
})

function toggleQuestion(key) {
    openKey.value = openKey.value === key ? '' : key
}

function setCategory(key) {
    activeCategory.value = key
    const firstQuestion = questions.find((question) => key === 'all' || question.category === key)
    openKey.value = firstQuestion?.key ?? ''
}

function clearSearch() {
    search.value = ''
}

// v3 look: the categories as one pill.
const categoryItems = computed(() => categories.map((category) => ({ key: category.key, label: t(category.labelKey) })))
</script>

<template>
    <Head :title="t('faq.title')" />

    <AppLayout look="v3">
        <main class="v3 v3-page" style="max-width: 880px">
            <V3PageHeader :eyebrow="t('faq.kicker')" :title="t('faq.title')" :description="t('faq.subtitle')" />

            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <label for="faq-search" class="sr-only">{{ t('faq.searchLabel') }}</label>
                    <div class="relative" style="flex: 1 1 260px">
                        <input
                            id="faq-search"
                            v-model="search"
                            type="search"
                            class="v3-input"
                            :class="{ 'pr-14': search }"
                            :placeholder="t('faq.searchPlaceholder')"
                        >
                        <button
                            v-if="search"
                            type="button"
                            class="v3-btn v3-btn-round absolute right-0.5 top-0.5"
                            :aria-label="t('actions.clear', 'Clear')"
                            :title="t('actions.clear', 'Clear')"
                            @click="clearSearch"
                        >
                            <PixelIcon name="close" :size="12" />
                        </button>
                    </div>
                    <p class="v3-muted v3-small m-0" role="status">
                        {{ t('faq.showing', { count: filteredQuestions.length, category: activeCategoryLabel }) }}
                    </p>
                </div>

                <nav :aria-label="t('faq.categoriesLabel')">
                    <V3Segmented
                        :model-value="activeCategory"
                        :items="categoryItems"
                        @update:model-value="setCategory"
                    />
                </nav>
            </div>

            <section class="flex flex-col gap-2.5">
                <article
                    v-for="(question, index) in filteredQuestions"
                    :key="question.key"
                    class="v3-card overflow-hidden"
                    style="border-radius: 24px"
                >
                    <button
                        type="button"
                        class="faq-question"
                        :aria-expanded="openKey === question.key ? 'true' : 'false'"
                        @click="toggleQuestion(question.key)"
                    >
                        <span class="faq-number v3-num">{{ index + 1 }}</span>
                        <span class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="v3-eyebrow" style="font-size: 11px">
                                {{ t(categories.find((category) => category.key === question.category)?.labelKey ?? 'faq.categories.all') }}
                            </span>
                            <span class="break-words text-[17px] font-bold leading-snug">{{ t(question.titleKey) }}</span>
                        </span>
                        <PixelIcon :name="openKey === question.key ? 'close' : 'plus'" :size="14" class="mt-1.5" />
                    </button>

                    <div
                        v-show="openKey === question.key"
                        class="border-t px-[18px] pb-5 pt-4"
                        style="border-color: rgb(var(--v3-line))"
                    >
                        <p class="faq-answer v3-muted m-0 max-w-3xl text-base" v-html="t(question.bodyKey)" />
                    </div>
                </article>

                <div v-if="filteredQuestions.length === 0" class="v3-card flex flex-col items-center gap-2 p-8 text-center">
                    <h2 class="v3-h3">{{ t('faq.noResultsTitle') }}</h2>
                    <p class="v3-muted m-0 text-[15px]">{{ t('faq.noResultsBody') }}</p>
                </div>
            </section>

            <section class="v3-tile v3-pastel v3-lemon" style="flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px">
                <div class="min-w-0" style="flex: 1 1 260px">
                    <h2 class="v3-h3">{{ t('faq.needHelp') }}</h2>
                    <p class="m-0 mt-1.5 text-[15px] font-medium">{{ t('faq.needHelpBody') }}</p>
                </div>
                <Link :href="localizedUrl('contact')" class="v3-btn v3-btn-ink">
                    {{ t('faq.contactUsLink') }}
                </Link>
            </section>
        </main>
    </AppLayout>
</template>

<style scoped>
.faq-question {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    width: 100%;
    min-height: 56px;
    padding: 16px 18px;
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}

.faq-number {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    margin-top: 2px;
    border-radius: 9px;
    background-color: #FFE58F;
    color: #151515;
    font-size: 13px;
    font-weight: 800;
}

.faq-answer { line-height: 1.65; }
.faq-answer :deep(b) { font-weight: 700; color: rgb(var(--v3-text)); }
</style>
