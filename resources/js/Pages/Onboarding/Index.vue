<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import { readArticleRoutineDraft } from '@/utils/articleRoutineDraft'
import OnboardingLayout from './Components/OnboardingLayout.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import { provideKidTones } from '@/composables/useKidTones'
import WelcomeStep from './Steps/WelcomeStep.vue'
import AddChildStep from './Steps/AddChildStep.vue'
import CreateGoalStep from './Steps/CreateGoalStep.vue'
import CreateAwardStep from './Steps/CreateAwardStep.vue'
import FirstWinStep from './Steps/FirstWinStep.vue'

const { t } = useI18n()

const props = defineProps({
    currentStep: { type: Number, default: 0 },
    children: { type: Array, default: () => [] },
    goalTemplates: { type: Array, default: () => [] },
    awardTemplates: { type: Array, default: () => [] },
    roleInFamily: { type: String, default: 'other' },
    isGoogleUser: { type: Boolean, default: false },
    justRegistered: { type: String, default: null }, // 'email' or 'google' or null
    wasReferred: { type: Boolean, default: false },
    completionSummary: { type: Object, default: () => ({}) },
    starterPacks: { type: Array, default: () => [] },
})

const page = usePage()
const step = ref(props.currentStep)
const savedPlanDraft = ref(readArticleRoutineDraft())
const journeySource = computed(() => savedPlanDraft.value?.source || 'direct')

// Reactively update children from page props (after adding a child)
const children = computed(() => page.props.children ?? props.children)
// Each kid's pastel comes from their place among the family's kids; the
// onboarding list is fresher than the shared props right after adding one.
provideKidTones(children)
const viewedSteps = ref(new Set())
const stepNames = {
    0: 'welcome',
    1: 'add_child',
    2: 'create_goal',
    3: 'create_award',
    4: 'first_win',
}

// Total steps in the wizard
const totalSteps = 5

// Step component mapping
const stepComponents = {
    0: WelcomeStep,
    1: AddChildStep,
    2: CreateGoalStep,
    3: CreateAwardStep,
    4: FirstWinStep,
}

const currentStepComponent = computed(() => stepComponents[step.value] || WelcomeStep)

// Update step on server
function updateStepOnServer(newStep) {
    router.post('/onboarding/step', { step: newStep }, {
        preserveScroll: true,
        preserveState: true,
    })
}

// Navigation handlers
function goToStep(newStep) {
    if (newStep >= 0 && newStep < totalSteps) {
        step.value = newStep
        updateStepOnServer(newStep)
    }
}

function nextStep() {
    goToStep(step.value + 1)
}

function prevStep() {
    goToStep(step.value - 1)
}

function skipOnboarding() {
    trackEvent('onboarding_skipped', {
        step_number: step.value + 1,
        step_name: stepNames[step.value] || 'unknown',
    })
    trackEvent('tutorial_complete', { skipped: true })
    router.post('/onboarding/skip')
}

function completeOnboarding() {
    trackEvent('tutorial_complete', {
        skipped: false,
        step_number: step.value + 1,
        step_name: stepNames[step.value] || 'unknown',
    })
    router.post('/onboarding/complete')
}

function trackStepView(stepNumber) {
    const stepName = stepNames[stepNumber] || 'unknown'
    const seenKey = `${stepNumber}:${stepName}`

    if (viewedSteps.value.has(seenKey)) {
        return
    }

    trackEvent('onboarding_step_viewed', {
        step_number: stepNumber + 1,
        step_name: stepName,
        children_count: children.value.length,
    })

    viewedSteps.value.add(seenKey)
}

onMounted(() => {
    if (props.justRegistered) {
        trackEvent('sign_up', {
            method: props.justRegistered,
            referred: props.wasReferred,
            journey_source: journeySource.value,
            has_saved_plan: Boolean(savedPlanDraft.value),
        })
        if (props.wasReferred) {
            trackEvent('referral_accepted', {
                source: 'registration',
            })
        }
        trackEvent('tutorial_begin')
    } else if (props.currentStep === 0) {
        trackEvent('tutorial_begin')
    }

    trackStepView(step.value)
})

watch(() => props.currentStep, (nextStep) => {
    if (step.value !== nextStep) {
        step.value = nextStep
    }
})

watch(step, (nextStep) => {
    trackStepView(nextStep)
})

// Step-specific props
const stepProps = computed(() => {
    switch (step.value) {
        case 0:
            return { roleInFamily: props.roleInFamily, isGoogleUser: props.isGoogleUser }
        case 1:
            return { children: children.value, journeySource: journeySource.value }
        case 2:
            return {
                children: children.value,
                goalTemplates: props.goalTemplates,
                journeySource: journeySource.value,
            }
        case 3:
            return { awardTemplates: props.awardTemplates, journeySource: journeySource.value }
        case 4:
            return { completionSummary: props.completionSummary }
        default:
            return {}
    }
})
</script>

<template>
    <OnboardingLayout :title="t('onboarding.title')">
        <div class="v3 v3-ground onboarding-v3">
            <div class="mx-auto flex w-full max-w-[560px] flex-col gap-6">
                <!-- Progress: one segment a step -->
                <div class="flex items-center justify-center gap-3">
                    <PixelProgress :on="step + 1" :total="totalSteps" class="w-28" />
                    <span class="v3-num v3-muted text-sm font-bold">{{ step + 1 }} / {{ totalSteps }}</span>
                </div>

                <!-- Step content with transition -->
                <Transition
                    name="fade-slide"
                    mode="out-in"
                >
                    <component
                        :is="currentStepComponent"
                        :key="step"
                        v-bind="stepProps"
                        @next="nextStep"
                        @back="prevStep"
                        @skip="skipOnboarding"
                        @complete="completeOnboarding"
                    />
                </Transition>
            </div>
        </div>
    </OnboardingLayout>
</template>

<style scoped>
/* The layout gives the ground; this only spaces the column. */
.onboarding-v3 { padding: 8px 0 24px; }

.fade-slide-enter-active,
.fade-slide-leave-active {
    transition: all 0.3s ease;
}

.fade-slide-enter-from {
    opacity: 0;
    transform: translateX(20px);
}

.fade-slide-leave-to {
    opacity: 0;
    transform: translateX(-20px);
}
</style>
