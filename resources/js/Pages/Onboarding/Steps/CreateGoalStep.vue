<script setup>
import { ref, computed, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import { readArticleRoutineDraft } from '@/utils/articleRoutineDraft'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    children: { type: Array, default: () => [] },
    goalTemplates: { type: Array, default: () => [] },
    journeySource: { type: String, default: 'direct' },
})

const emit = defineEmits(['next', 'skip', 'back'])

const form = useForm({
    title: '',
    description: '',
    target_lemo: 5,
    child_id: props.children[0]?.id || '',
})

const selectedTemplate = ref(null)
const goalCreated = ref(false)
const localError = ref('')
const routineDraft = ref(readArticleRoutineDraft())
const hasRoutineDraft = computed(() => Boolean(routineDraft.value?.goals?.length))
const isSmartGoalDraft = computed(() => routineDraft.value?.source === 'smart_goal_generator')
const savedPlanEyebrow = computed(() => isSmartGoalDraft.value
    ? t('onboarding.createGoal.smartGoalEyebrow')
    : t('onboarding.createGoal.articleRoutineEyebrow'))
const savedPlanTitle = computed(() => isSmartGoalDraft.value
    ? t('onboarding.createGoal.smartGoalTitle')
    : t('onboarding.createGoal.articleRoutineTitle'))
const savedPlanButton = computed(() => isSmartGoalDraft.value
    ? t('onboarding.createGoal.smartGoalButton')
    : t('onboarding.createGoal.articleRoutineButton', { count: routineDraft.value?.goals?.length || 0 }))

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
    form.target_lemo = template.target_lemo || 15
    localError.value = ''
    form.clearErrors()
}

function ensureDefaults() {
    if (props.children.length && !props.children.some(child => String(child.id) === String(form.child_id))) {
        form.child_id = props.children[0].id
    }

    if (!String(form.title || '').trim() && props.goalTemplates.length && !selectedTemplate.value) {
        selectTemplate(props.goalTemplates[0])
    }
}

function validateBeforeSubmit() {
    ensureDefaults()
    localError.value = ''
    form.clearErrors()

    const errors = {}

    if (!form.child_id) {
        errors.child_id = t('newGoal.childPlaceholder')
    }

    if (!hasRoutineDraft.value && !String(form.title || '').trim()) {
        errors.title = t('newGoal.titlePlaceholder')
    }

    if (!hasRoutineDraft.value && (!Number.isFinite(Number(form.target_lemo)) || Number(form.target_lemo) < 1)) {
        errors.target_lemo = t('newGoal.minLemoHint')
    }

    if (Object.keys(errors).length) {
        form.setError(errors)
        localError.value = t('onboarding.createGoal.validationError', 'Please choose a child and add a goal title.')
        return false
    }

    return true
}

function createGoal() {
    if (!validateBeforeSubmit()) {
        return
    }

    const source = hasRoutineDraft.value
        ? routineDraft.value.source || 'article_routine'
        : (selectedTemplate.value ? 'template' : 'manual')
    const goalCount = hasRoutineDraft.value ? routineDraft.value.goals.length : 1

    form
        .transform(data => hasRoutineDraft.value
            ? {
                child_id: data.child_id,
                goals: routineDraft.value.goals,
            }
            : data)
        .post('/onboarding/goal', {
            preserveScroll: true,
            onSuccess: () => {
                trackEvent('onboarding_goal_created', {
                    goal_count: goalCount,
                    target_lemo: hasRoutineDraft.value ? null : form.target_lemo,
                    source,
                    journey_source: props.journeySource,
                })
                trackEvent('goal_created', {
                    source: `onboarding_${source}`,
                    goal_count: goalCount,
                    child_scope: 'single',
                    journey_source: props.journeySource,
                })
                goalCreated.value = true
            },
            onError: () => {
                localError.value = t('onboarding.createGoal.createFailed', 'Goal could not be created. Please check the fields and try again.')
            },
        })
}

function proceedNext() {
    emit('next')
}

const hasChildren = computed(() => props.children.length > 0)

watch(
    () => [props.children, props.goalTemplates],
    ensureDefaults,
    { immediate: true, deep: true },
)
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 text-center">
            <h1 class="v3-h2">{{ t('onboarding.createGoal.title') }}</h1>
            <p class="v3-muted m-0">{{ t('onboarding.createGoal.subtitle') }}</p>
        </div>

        <!-- No children warning -->
        <div v-if="!hasChildren" class="v3-block v3-pastel v3-lemon flex flex-col items-center gap-1 text-center">
            <p class="v3-label m-0">{{ t('onboarding.createGoal.noChildren') }}</p>
            <button type="button" class="v3-link" @click="emit('back')">
                <PixelIcon name="back" :size="14" />
                {{ t('onboarding.createGoal.addChildFirst') }}
            </button>
        </div>

        <template v-else>
            <!-- Goal created success -->
            <div v-if="goalCreated" class="v3-block v3-pastel v3-mint flex flex-col items-center gap-2 text-center">
                <PixelIcon name="check" :size="36" />
                <h3 class="v3-h3">{{ t('onboarding.createGoal.success') }}</h3>
                <p class="v3-small m-0">{{ t('onboarding.createGoal.successDesc') }}</p>
            </div>

            <!-- Template suggestions -->
            <div v-if="!goalCreated && !hasRoutineDraft" class="flex flex-col gap-2">
                <h3 class="v3-label m-0">{{ t('onboarding.createGoal.suggestions') }}</h3>
                <div class="flex flex-col gap-2">
                    <button
                        v-for="template in goalTemplates"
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
                        <span class="v3-amt shrink-0">+{{ template.target_lemo }}<LemoIcon /></span>
                    </button>
                </div>
            </div>

            <!-- Saved plan (article routine or smart goal) -->
            <div v-if="!goalCreated && hasRoutineDraft" class="v3-card overflow-hidden">
                <div class="v3-pastel v3-lilac px-5 py-4">
                    <p class="v3-eyebrow m-0">{{ savedPlanEyebrow }}</p>
                    <h3 class="v3-h3 mt-1">{{ savedPlanTitle }}</h3>
                </div>

                <div v-for="goal in routineDraft.goals" :key="goal.title" class="v3-li justify-between">
                    <span class="v3-small min-w-0">{{ goal.title }}</span>
                    <span class="v3-amt shrink-0">+{{ goal.target_lemo }}<LemoIcon /></span>
                </div>

                <form class="v3-li-top flex flex-col gap-4 p-5" @submit.prevent="createGoal">
                    <div class="v3-field">
                        <label for="onboarding-plan-child">{{ t('newGoal.childLabel') }}</label>
                        <select id="onboarding-plan-child" v-model="form.child_id" class="v3-input" required>
                            <option value="" disabled>{{ t('newGoal.childPlaceholder') }}</option>
                            <option v-for="child in children" :key="child.id" :value="child.id">
                                {{ child.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.child_id" class="v3-field-error m-0">{{ form.errors.child_id }}</p>
                    </div>

                    <button
                        type="submit"
                        class="v3-btn v3-btn-ink v3-btn-wrap w-full min-h-[56px]"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? '...' : savedPlanButton }}
                    </button>
                    <p v-if="localError" class="v3-field-error m-0 text-center">{{ localError }}</p>
                </form>
            </div>

            <!-- Goal form -->
            <div v-if="!goalCreated && !hasRoutineDraft" class="flex flex-col gap-4">
                <h3 class="v3-h3">{{ t('onboarding.createGoal.formTitle') }}</h3>

                <form @submit.prevent="createGoal" class="flex flex-col gap-4" novalidate>
                    <div class="v3-field">
                        <label for="onboarding-goal-child">{{ t('newGoal.childLabel') }} *</label>
                        <select id="onboarding-goal-child" v-model="form.child_id" class="v3-input" required>
                            <option value="" disabled>{{ t('newGoal.childPlaceholder') }}</option>
                            <option v-for="child in children" :key="child.id" :value="child.id">
                                {{ child.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.child_id" class="v3-field-error m-0">{{ form.errors.child_id }}</p>
                    </div>

                    <div class="v3-field">
                        <label for="onboarding-goal-title">{{ t('newGoal.titleLabel') }} *</label>
                        <input
                            id="onboarding-goal-title"
                            v-model="form.title"
                            type="text"
                            class="v3-input"
                            :placeholder="t('newGoal.titlePlaceholder')"
                            required
                        />
                        <p v-if="form.errors.title" class="v3-field-error m-0">{{ form.errors.title }}</p>
                    </div>

                    <div class="v3-field">
                        <label for="onboarding-goal-lemo">{{ t('newGoal.lemoLabel') }} *</label>
                        <input
                            id="onboarding-goal-lemo"
                            v-model.number="form.target_lemo"
                            type="number"
                            min="1"
                            class="v3-input v3-num"
                            required
                        />
                        <p class="v3-field-hint m-0">{{ t('newGoal.minLemoHint') }}</p>
                        <p v-if="form.errors.target_lemo" class="v3-field-error m-0">{{ form.errors.target_lemo }}</p>
                    </div>

                    <div class="v3-field">
                        <label for="onboarding-goal-desc">{{ t('newGoal.descriptionLabel') }}</label>
                        <textarea
                            id="onboarding-goal-desc"
                            v-model="form.description"
                            rows="2"
                            class="v3-input"
                            :placeholder="t('newGoal.descriptionPlaceholder')"
                        />
                    </div>

                    <button
                        type="submit"
                        class="v3-btn v3-btn-ink w-full min-h-[56px]"
                        :class="{ 'cursor-wait': form.processing }"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? '...' : t('onboarding.createGoal.createButton') }}
                    </button>
                    <p v-if="localError" class="v3-field-error m-0 text-center">
                        {{ localError }}
                    </p>
                </form>
            </div>
        </template>

        <!-- Actions -->
        <div class="flex flex-col gap-2">
            <button
                v-if="goalCreated"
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
