<script setup>
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import { clearArticleRoutineDraft, readArticleRoutineDraft } from '@/utils/articleRoutineDraft'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    awardTemplates: { type: Array, default: () => [] },
    journeySource: { type: String, default: 'direct' },
})

const emit = defineEmits(['next', 'skip', 'back'])

const routineDraft = ref(readArticleRoutineDraft())
const hasRoutineDraft = computed(() => Boolean(routineDraft.value?.reward?.title))
const isSmartGoalDraft = computed(() => routineDraft.value?.source === 'smart_goal_generator')
const savedRewardEyebrow = computed(() => isSmartGoalDraft.value
    ? t('onboarding.createAward.smartGoalEyebrow')
    : t('onboarding.createAward.articleRoutineEyebrow'))
const savedRewardLead = computed(() => isSmartGoalDraft.value
    ? t('onboarding.createAward.smartGoalLead')
    : t('onboarding.createAward.articleRoutineLead'))
const form = useForm({
    title: routineDraft.value?.reward?.title || '',
    description: routineDraft.value?.reward?.description || '',
    price_lemo: routineDraft.value?.reward?.price_lemo || 10,
})

const selectedTemplate = ref(null)
const awardCreated = ref(false)

// The texts of a suggestion, as the old TemplateCard read them.
function templateTitle(template) {
    return template.title || (template.titleKey ? t(template.titleKey) : '')
}

function templateDesc(template) {
    return template.description || (template.descKey ? t(template.descKey) : '')
}

function selectTemplate(template) {
    selectedTemplate.value = template
    form.title = template.title || (template.titleKey ? t(template.titleKey) : '')
    form.description = template.description || (template.descKey ? t(template.descKey) : '')
    form.price_lemo = template.price_lemo || 30
}

function createAward() {
    form.post('/onboarding/award', {
        preserveScroll: true,
        onSuccess: () => {
            const source = hasRoutineDraft.value
                ? routineDraft.value.source || 'article_routine'
                : (selectedTemplate.value ? 'template' : 'manual')
            trackEvent('onboarding_award_created', {
                price_lemo: form.price_lemo,
                source,
                journey_source: props.journeySource,
            })
            trackEvent('award_created', {
                source: `onboarding_${source}`,
                price_lemo: form.price_lemo,
                journey_source: props.journeySource,
            })
            trackEvent('onboarding_completed', {
                source,
                first_win_ready: true,
                journey_source: props.journeySource,
            })

            if (hasRoutineDraft.value) {
                const activationEvent = source === 'smart_goal_generator'
                    ? 'smart_goal_activated'
                    : 'article_routine_activated'
                trackEvent(activationEvent, {
                    category: routineDraft.value.category,
                    locale: routineDraft.value.locale,
                    goal_count: routineDraft.value.goals?.length || 0,
                    article_slug: routineDraft.value.origin || null,
                })
                clearArticleRoutineDraft()
                routineDraft.value = null
            }

            awardCreated.value = true
        },
    })
}

function proceedNext() {
    emit('next')
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 text-center">
            <h1 class="v3-h2">{{ t('onboarding.createAward.title') }}</h1>
            <p class="v3-muted m-0">{{ t('onboarding.createAward.subtitle') }}</p>
        </div>

        <!-- Award created success -->
        <div v-if="awardCreated" class="v3-block v3-pastel v3-berry flex flex-col items-center gap-2 text-center">
            <PixelIcon name="gift" :size="36" />
            <h3 class="v3-h3">{{ t('onboarding.createAward.success') }}</h3>
            <p class="v3-small m-0">{{ t('onboarding.createAward.successDesc') }}</p>
        </div>

        <!-- Template suggestions -->
        <div v-if="!awardCreated && !hasRoutineDraft" class="flex flex-col gap-2">
            <h3 class="v3-label m-0">{{ t('onboarding.createAward.suggestions') }}</h3>
            <div class="flex flex-col gap-2">
                <button
                    v-for="template in awardTemplates"
                    :key="template.id"
                    type="button"
                    class="v3-choice flex w-full items-start gap-3"
                    :class="{ 'v3-choice-on': selectedTemplate?.id === template.id }"
                    :aria-pressed="selectedTemplate?.id === template.id ? 'true' : 'false'"
                    @click="selectTemplate(template)"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-bold">{{ templateTitle(template) }}</span>
                        <span v-if="templateDesc(template)" class="mt-1 block text-sm line-clamp-2 opacity-80">{{ templateDesc(template) }}</span>
                    </span>
                    <span class="v3-amt shrink-0">{{ template.price_lemo }}<LemoIcon /></span>
                </button>
            </div>
        </div>

        <!-- Saved plan's reward -->
        <div v-if="!awardCreated && hasRoutineDraft" class="v3-block v3-pastel v3-lilac">
            <p class="v3-eyebrow m-0">{{ savedRewardEyebrow }}</p>
            <p class="v3-small m-0 mt-1">{{ savedRewardLead }}</p>
        </div>

        <!-- Award form -->
        <div v-if="!awardCreated" class="flex flex-col gap-4">
            <h3 class="v3-h3">{{ t('onboarding.createAward.formTitle') }}</h3>

            <form @submit.prevent="createAward" class="flex flex-col gap-4">
                <div class="v3-field">
                    <label for="onboarding-award-title">{{ t('awards.parent.form.titleLabel') }} *</label>
                    <input
                        id="onboarding-award-title"
                        v-model="form.title"
                        type="text"
                        class="v3-input"
                        :placeholder="t('awards.form.titlePlaceholder')"
                        required
                    />
                    <p v-if="form.errors.title" class="v3-field-error m-0">{{ form.errors.title }}</p>
                </div>

                <div class="v3-field">
                    <label for="onboarding-award-price">{{ t('awards.parent.form.priceLabel') }} *</label>
                    <input
                        id="onboarding-award-price"
                        v-model.number="form.price_lemo"
                        type="number"
                        min="1"
                        class="v3-input v3-num"
                        required
                    />
                    <p v-if="form.errors.price_lemo" class="v3-field-error m-0">{{ form.errors.price_lemo }}</p>
                </div>

                <div class="v3-field">
                    <label for="onboarding-award-desc">{{ t('awards.parent.form.descriptionLabel') }}</label>
                    <textarea
                        id="onboarding-award-desc"
                        v-model="form.description"
                        rows="2"
                        class="v3-input"
                        :placeholder="t('awards.form.descriptionPlaceholder')"
                    />
                </div>

                <button
                    type="submit"
                    class="v3-btn v3-btn-ink w-full min-h-[56px]"
                    :disabled="form.processing"
                >
                    {{ form.processing ? '...' : t('onboarding.createAward.createButton') }}
                </button>
            </form>
        </div>

        <!-- Actions -->
        <div class="flex flex-col gap-2">
            <button
                v-if="awardCreated"
                type="button"
                class="v3-btn v3-btn-ink w-full min-h-[56px]"
                @click="proceedNext"
            >
                {{ t('onboarding.continue') }}
            </button>

            <div class="flex justify-between">
                <button type="button" class="v3-link" @click="emit('back')">
                    <PixelIcon name="back" :size="14" />
                    {{ t('onboarding.back') }}
                </button>
                <button type="button" class="v3-link" @click="emit('skip')">
                    {{ t('onboarding.skipForNow') }}
                </button>
            </div>
        </div>
    </div>
</template>
