<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import { writeArticleRoutineDraft } from '@/utils/articleRoutineDraft'
import { generateSmartGoal } from '@/utils/smartGoalGenerator'
import { smartGoalPresets } from '@/utils/familyStarterPlans'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const props = defineProps({
    locale: { type: String, default: 'en' },
    articleSlug: { type: String, default: '' },
})

const { t } = useI18n()
const wish = ref('')
const timeframe = ref('week')
const result = ref(null)
const error = ref('')
const generatorSection = ref(null)
let generatorObserver = null
let generatorViewed = false
let generatorStarted = false

const timeframeOptions = computed(() => [
    { value: 'today', label: t('articles.smartGoal.timeframeToday') },
    { value: 'week', label: t('articles.smartGoal.timeframeWeek') },
    { value: 'month', label: t('articles.smartGoal.timeframeMonth') },
])
const presets = computed(() => smartGoalPresets(props.locale))

function usePreset(preset) {
    wish.value = preset.wish
    timeframe.value = preset.timeframe
    generate()
}

const smartRows = computed(() => result.value ? [
    { key: 'specific', letter: 'S', label: t('articles.smartGoal.specific'), value: result.value.smart.specific },
    { key: 'measurable', letter: 'M', label: t('articles.smartGoal.measurable'), value: result.value.smart.measurable },
    { key: 'achievable', letter: 'A', label: t('articles.smartGoal.achievable'), value: result.value.smart.achievable },
    { key: 'relevant', letter: 'R', label: t('articles.smartGoal.relevant'), value: result.value.smart.relevant },
    { key: 'time_bound', letter: 'T', label: t('articles.smartGoal.timeBound'), value: result.value.smart.time_bound },
] : [])

function generate() {
    error.value = ''
    const generated = generateSmartGoal({
        wish: wish.value,
        timeframe: timeframe.value,
        locale: props.locale,
    })

    if (!generated) {
        error.value = t('articles.smartGoal.validation')
        return
    }

    result.value = generated

    if (!generatorStarted) {
        generatorStarted = true
        trackEvent('smart_goal_generator_started', {
            locale: props.locale,
            article_slug: props.articleSlug,
        })
    }

    trackEvent('smart_goal_generated', {
        locale: props.locale,
        article_slug: props.articleSlug,
        timeframe: generated.timeframe,
        goal_profile: generated.profile,
    })
}

function saveToFamily() {
    if (!result.value) return

    const draft = writeArticleRoutineDraft({
        source: 'smart_goal_generator',
        origin: props.articleSlug,
        locale: props.locale,
        category: 'motivation',
        goals: [{
            title: result.value.title,
            description: result.value.description,
            target_lemo: result.value.target_lemo,
        }],
        reward: result.value.reward,
    })

    if (!draft) {
        error.value = t('articles.smartGoal.saveError')
        return
    }

    trackEvent('smart_goal_saved', {
        locale: props.locale,
        article_slug: props.articleSlug,
        timeframe: result.value.timeframe,
        goal_profile: result.value.profile,
    })

    router.visit('/register?entry=smart_goal_generator')
}

onMounted(() => {
    if (!generatorSection.value || typeof IntersectionObserver === 'undefined') return

    generatorObserver = new IntersectionObserver((entries) => {
        if (generatorViewed || !entries.some(entry => entry.isIntersecting)) return
        generatorViewed = true
        trackEvent('smart_goal_generator_viewed', {
            locale: props.locale,
            article_slug: props.articleSlug,
        }, { serverFallback: false })
        generatorObserver?.disconnect()
    }, { threshold: 0.35 })

    generatorObserver.observe(generatorSection.value)
})

onBeforeUnmount(() => generatorObserver?.disconnect())
</script>

<template>
    <section
        ref="generatorSection"
        class="v3-card mx-auto mt-10 max-w-3xl overflow-hidden"
        aria-labelledby="smart-goal-generator-title"
    >
        <div class="flex flex-col gap-2 p-5 sm:p-6">
            <p class="v3-eyebrow m-0">
                {{ t('articles.smartGoal.eyebrow') }}
            </p>
            <h2 id="smart-goal-generator-title" class="v3-h2">
                {{ t('articles.smartGoal.title') }}
            </h2>
            <p class="v3-muted m-0">
                {{ t('articles.smartGoal.subtitle') }}
            </p>
        </div>

        <form class="v3-li-top flex flex-col gap-5 p-5 sm:p-6" @submit.prevent="generate">
            <fieldset class="v3-field m-0 border-0 p-0">
                <legend class="v3-field-label mb-2 p-0">
                    {{ t('growthEntry.presetTitle') }}
                </legend>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="preset in presets"
                        :key="preset.id"
                        type="button"
                        class="v3-choice"
                        @click="usePreset(preset)"
                    >
                        {{ preset.label }}
                    </button>
                </div>
                <p class="v3-field-hint m-0">{{ t('growthEntry.presetHint') }}</p>
            </fieldset>

            <div class="v3-field">
                <label for="smart-goal-wish">
                    {{ t('articles.smartGoal.wishLabel') }}
                </label>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <input
                        id="smart-goal-wish"
                        v-model="wish"
                        type="text"
                        maxlength="120"
                        autocomplete="off"
                        class="v3-input min-w-0 flex-1"
                        :placeholder="t('articles.smartGoal.wishPlaceholder')"
                        @input="error = ''"
                    />
                    <button
                        type="submit"
                        class="v3-btn v3-btn-ink shrink-0"
                        style="min-height: 48px"
                    >
                        {{ result ? t('articles.smartGoal.generateAgain') : t('articles.smartGoal.generate') }}
                    </button>
                </div>
            </div>

            <fieldset class="v3-field m-0 border-0 p-0">
                <legend class="v3-field-label mb-2 p-0">
                    {{ t('articles.smartGoal.timeframeLabel') }}
                </legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="option in timeframeOptions"
                        :key="option.value"
                        class="v3-choice timeframe-choice"
                        :class="{ 'v3-choice-on': timeframe === option.value }"
                    >
                        <input
                            v-model="timeframe"
                            type="radio"
                            name="smart-goal-timeframe"
                            :value="option.value"
                            class="sr-only"
                        />
                        <span>{{ option.label }}</span>
                    </label>
                </div>
            </fieldset>

            <p v-if="error" class="v3-field-error m-0" role="alert">
                {{ error }}
            </p>
        </form>

        <div v-if="result" class="v3-li-top" aria-live="polite">
            <div class="flex flex-col gap-3 p-5 sm:p-6">
                <p class="v3-eyebrow m-0">
                    {{ t('articles.smartGoal.resultEyebrow') }}
                </p>
                <div class="v3-goal v3-pastel v3-lemon" style="cursor: default">
                    <PastelCheckbox size="lg" />
                    <div class="flex min-w-0 flex-col gap-1">
                        <h3 class="v3-goal-title m-0 break-words">
                            {{ result.title }}
                        </h3>
                        <span class="v3-small" style="font-weight: 500">{{ result.description }}</span>
                    </div>
                    <span class="v3-amt">+{{ result.target_lemo }}<LemoIcon label="Lemo" /></span>
                </div>
            </div>

            <div class="v3-li-top">
                <div
                    v-for="row in smartRows"
                    :key="row.key"
                    class="v3-li"
                    style="align-items: flex-start"
                >
                    <span class="smart-letter v3-num" aria-hidden="true">
                        {{ row.letter }}
                    </span>
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <p class="v3-eyebrow m-0">
                            {{ row.label }}
                        </p>
                        <p class="m-0 text-[16px]">
                            {{ row.value }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="v3-li-top flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <div class="flex flex-col gap-1">
                    <p class="v3-eyebrow m-0">
                        {{ t('articles.smartGoal.rewardLabel') }}
                    </p>
                    <p class="v3-label m-0 flex flex-wrap items-center gap-x-2">
                        <span>{{ result.reward.title }}</span>
                        <span aria-hidden="true">·</span>
                        <span class="v3-amt">{{ result.reward.price_lemo }}<LemoIcon label="Lemo" /></span>
                    </p>
                </div>
                <button
                    type="button"
                    class="v3-btn v3-btn-ink"
                    @click="saveToFamily"
                >
                    {{ t('articles.smartGoal.save') }}
                </button>
            </div>
        </div>
    </section>
</template>

<style scoped>
/* The radio itself is hidden; its label is the choice, so the label shows
   the keyboard focus. */
.timeframe-choice {
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding-left: 8px;
    padding-right: 8px;
}

.timeframe-choice:has(input:focus-visible) {
    outline: 3px solid #FFD94D;
    outline-offset: 2px;
}

.smart-letter {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 10px;
    border: 1px solid rgb(var(--v3-line));
    font-size: 15px;
    font-weight: 800;
}
</style>
