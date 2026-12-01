<script setup>
// The week in one card: how much of what was tracked got done, the two ways
// into the goals, and for the kid the next good step.
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const { t } = useI18n()

const props = defineProps({
    stats: { type: Object, required: true },
    loading: { type: Boolean, default: false },
    isKid: { type: Boolean, default: false },
    goalsActiveHref: { type: String, required: true },
    goalsCompletedHref: { type: String, required: true },
    awardsActiveHref: { type: String, required: true },
})

function toNumber(value, fallback = 0) {
    const normalized = typeof value === 'string' ? Number(value) : value
    return Number.isFinite(normalized) ? normalized : fallback
}

function go(href) {
    const target = typeof href === 'string'
        ? href
        : (href && typeof href === 'object' && typeof href.value === 'string' ? href.value : '')

    if (!target) return

    router.visit(target, {
        preserveScroll: false,
        preserveState: false,
    })
}

const openGoals = computed(() => toNumber(props.stats?.goalsOpen))
const doneThisWeek = computed(() => toNumber(props.stats?.goalsDoneThisWeek))
const pendingRedemptions = computed(() => toNumber(props.stats?.pendingRedemptions))
const kidHasPendingReward = computed(() => props.isKid && pendingRedemptions.value > 0)

const weeklyTracked = computed(() => openGoals.value + doneThisWeek.value)
const weekProgress = computed(() => {
    if (weeklyTracked.value <= 0) return 0
    return Math.min(100, Math.round((doneThisWeek.value / weeklyTracked.value) * 100))
})

const weekPulseSubtitle = computed(() => {
    if (weeklyTracked.value <= 0) {
        return t('stats.weekPulseNoData')
    }

    return t('stats.weekPulseSubtitle', {
        done: doneThisWeek.value,
        total: weeklyTracked.value,
    })
})

const kidWeekCtaLead = computed(() => {
    if (kidHasPendingReward.value) {
        return t('stats.kid.rewardPendingLead', {
            count: pendingRedemptions.value,
        })
    }

    if (openGoals.value > 0) {
        return t('stats.kid.weekCtaLeadActive')
    }

    return t('stats.kid.weekCtaLeadEmpty')
})
const kidWeekCtaTitleKey = computed(() => (
    kidHasPendingReward.value ? 'stats.kid.rewardPendingTitle' : 'stats.kid.weekCtaTitle'
))
const kidWeekPrimaryHref = computed(() => (
    kidHasPendingReward.value ? props.awardsActiveHref : props.goalsActiveHref
))
const kidWeekSecondaryHref = computed(() => (
    kidHasPendingReward.value ? props.goalsActiveHref : props.awardsActiveHref
))
const kidWeekPrimaryLabelKey = computed(() => (
    kidHasPendingReward.value ? 'stats.kid.rewardPendingPrimaryCta' : 'stats.kid.weekPrimaryCta'
))
const kidWeekSecondaryLabelKey = computed(() => (
    kidHasPendingReward.value ? 'stats.kid.rewardPendingSecondaryCta' : 'stats.kid.weekSecondaryCta'
))
</script>

<template>
    <section class="v3-card flex flex-col gap-4 p-[18px]" :aria-label="t('stats.weekPulseTitle')">
        <div v-if="loading" class="flex flex-col gap-3" aria-hidden="true">
            <div class="v3-skel h-4 w-36" />
            <div class="v3-skel h-3 w-60 max-w-full" />
            <div class="v3-skel h-3 w-full" />
        </div>

        <template v-else>
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h3 class="v3-h3">{{ t('stats.weekPulseTitle') }}</h3>
                    <p class="v3-muted m-0 mt-1.5 text-[15px]">{{ weekPulseSubtitle }}</p>
                </div>
                <div class="shrink-0 text-right">
                    <div class="v3-num v3-big" style="font-size: 40px">{{ weekProgress }}%</div>
                    <div class="v3-muted v3-small mt-1">{{ t('stats.progress') }}</div>
                </div>
            </div>

            <PixelProgress :value="weekProgress" large />

            <div class="flex flex-wrap gap-2">
                <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="go(goalsCompletedHref)">
                    {{ t('stats.doneThisWeek') }}: {{ doneThisWeek }}
                </button>
                <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="go(goalsActiveHref)">
                    {{ t('stats.openGoals') }}: {{ openGoals }}
                </button>
            </div>

            <div v-if="isKid" class="flex flex-col gap-3 border-t pt-4" style="border-color: rgb(var(--v3-line))">
                <div>
                    <div class="v3-label">{{ t(kidWeekCtaTitleKey) }}</div>
                    <p class="v3-muted m-0 mt-1 text-[15px]">{{ kidWeekCtaLead }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="v3-btn v3-btn-ink v3-btn-wrap" @click="go(kidWeekPrimaryHref)">
                        {{ t(kidWeekPrimaryLabelKey) }}
                    </button>
                    <button type="button" class="v3-btn v3-btn-line v3-btn-wrap" @click="go(kidWeekSecondaryHref)">
                        {{ t(kidWeekSecondaryLabelKey) }}
                    </button>
                </div>
            </div>
        </template>
    </section>
</template>
