<script setup>
// The last step: the parent and the child tick the first goal off together,
// here on the parent's screen, or leave it for the child to do later.
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    completionSummary: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['complete'])
const busy = ref(false)

const childName = computed(() => props.completionSummary?.child_name || t('onboarding.completion.childFallback'))
const goalTitle = computed(() => props.completionSummary?.goal_title || t('onboarding.completion.goalFallback'))
const awardTitle = computed(() => props.completionSummary?.award_title || t('onboarding.completion.awardFallback'))
const goalLemo = computed(() => Number(props.completionSummary?.goal_target_lemo || 0))
const awardPrice = computed(() => Number(props.completionSummary?.award_price_lemo || 0))
const done = computed(() => props.completionSummary?.goal_status === 'completed')
const canMarkNow = computed(() => props.completionSummary?.goal_status === 'active')
const lemoLeft = computed(() => Math.max(0, awardPrice.value - goalLemo.value))
const progressPercent = computed(() => (awardPrice.value > 0
    ? Math.min(100, Math.round((goalLemo.value / awardPrice.value) * 100))
    : 0))
const progressLabel = computed(() => t('onboarding.firstWin.progress', {
    have: Math.min(goalLemo.value, awardPrice.value),
    price: awardPrice.value,
}))

function markDone() {
    if (busy.value) return

    busy.value = true
    trackEvent('onboarding_first_win', { choice: 'now', goal_lemo: goalLemo.value })
    router.post('/onboarding/first-win', {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false
        },
    })
}

function leaveForLater() {
    trackEvent('onboarding_first_win', { choice: 'later' })
    emit('complete')
}
</script>

<template>
    <!-- After the goal is ticked off: the first Lemo and how far the reward is -->
    <div v-if="done" class="flex flex-col gap-6" data-testid="first-win-done">
        <div class="flex flex-col items-center gap-4 text-center">
            <LedDisplay show="check" :size="120" />
            <h1 class="v3-h1">{{ t('onboarding.firstWin.doneTitle', { name: childName, count: goalLemo }) }}</h1>
            <p class="v3-muted m-0 text-lg">
                {{ lemoLeft > 0
                    ? t('onboarding.firstWin.doneLeft', { left: lemoLeft, title: awardTitle })
                    : t('onboarding.firstWin.doneEnough', { title: awardTitle }) }}
            </p>
        </div>

        <div v-if="awardPrice" class="v3-card overflow-hidden">
            <div class="v3-li">
                <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <p class="v3-label m-0 truncate">{{ awardTitle }}</p>
                    <PixelProgress :value="progressPercent" :label="progressLabel" class="mt-2 w-full" />
                </div>
                <span class="v3-amt shrink-0">{{ Math.min(goalLemo, awardPrice) }} / {{ awardPrice }}<LemoIcon /></span>
            </div>
            <div class="v3-li v3-pastel v3-lemon">
                <p class="v3-small m-0">{{ t('onboarding.firstWin.nextHint', { name: childName }) }}</p>
            </div>
        </div>

        <button type="button" class="v3-btn v3-btn-ink v3-btn-wrap w-full min-h-[56px]" @click="emit('complete')">
            {{ t('onboarding.firstWin.continue') }}
        </button>
    </div>

    <!-- Before: one goal, one reward, and the choice of now or later -->
    <div v-else class="flex flex-col gap-6" data-testid="first-win-ask">
        <div class="flex flex-col items-center gap-4 text-center">
            <span class="v3-pill v3-pastel v3-mint">{{ t('onboarding.firstWin.badge') }}</span>
            <h1 class="v3-h1">{{ t('onboarding.firstWin.title') }}</h1>
            <p class="v3-muted m-0 text-lg">{{ t('onboarding.firstWin.subtitle', { name: childName }) }}</p>
        </div>

        <div class="v3-card overflow-hidden">
            <div class="v3-li">
                <!-- The first kid of a family is mint. -->
                <V3Avatar :name="childName" tone="mint" :size="44" />
                <div class="min-w-0 flex-1">
                    <p class="v3-small v3-muted m-0">{{ t('onboarding.firstWin.goalLabel', { name: childName }) }}</p>
                    <p class="v3-label m-0 truncate">{{ goalTitle }}</p>
                </div>
                <span v-if="goalLemo" class="v3-amt shrink-0">+{{ goalLemo }}<LemoIcon /></span>
            </div>
            <div class="v3-li">
                <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <p class="v3-small v3-muted m-0">{{ t('onboarding.firstWin.awardLabel') }}</p>
                    <p class="v3-label m-0 truncate">{{ awardTitle }}</p>
                </div>
                <span v-if="awardPrice" class="v3-amt shrink-0">{{ awardPrice }}<LemoIcon /></span>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <button
                v-if="canMarkNow"
                type="button"
                class="v3-btn v3-btn-ink v3-btn-wrap w-full min-h-[56px]"
                :disabled="busy"
                data-testid="first-win-now"
                @click="markDone"
            >
                {{ busy ? '...' : t('onboarding.firstWin.doneNow') }}
            </button>

            <button
                type="button"
                class="v3-btn v3-btn-wrap w-full min-h-[56px]"
                :class="canMarkNow ? 'v3-btn-line' : 'v3-btn-ink'"
                data-testid="first-win-later"
                @click="leaveForLater"
            >
                {{ canMarkNow ? t('onboarding.firstWin.later', { name: childName }) : t('onboarding.firstWin.continue') }}
            </button>
        </div>
    </div>
</template>
