<script setup>
// The kid's streak on peach: the flame says whether today is done, the week
// is seven squares, and the bar counts the way to the next badge.
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import WeeklyStreakBadges from '@/Components/WeeklyStreakBadges.vue'
import StreakFlame from '@/Components/V3/StreakFlame.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const { t } = useI18n()

const props = defineProps({
    stats: { type: Object, required: true },
    loading: { type: Boolean, default: false },
    goalsActiveHref: { type: String, required: true },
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

const streakMilestones = [7, 14, 30, 50, 100, 365, 500, 1000]
const currentStreak = computed(() => Math.max(0, toNumber(props.stats?.currentStreak)))
const longestStreak = computed(() => Math.max(currentStreak.value, toNumber(props.stats?.longestStreak)))
const streakCompletedToday = computed(() => Boolean(props.stats?.streakCompletedToday || toNumber(props.stats?.goalsDoneToday) > 0))

const nextStreakMilestone = computed(() => streakMilestones.find((milestone) => milestone > currentStreak.value) ?? null)

const previousStreakMilestone = computed(() => {
    let prev = 0
    for (const milestone of streakMilestones) {
        if (milestone <= currentStreak.value) {
            prev = milestone
            continue
        }
        break
    }
    return prev
})

const toNextMilestone = computed(() => {
    if (!nextStreakMilestone.value) return 0
    return Math.max(0, nextStreakMilestone.value - currentStreak.value)
})

const streakProgress = computed(() => {
    if (!nextStreakMilestone.value) return 100

    const start = previousStreakMilestone.value
    const end = nextStreakMilestone.value
    const span = Math.max(1, end - start)
    const progress = ((currentStreak.value - start) / span) * 100

    return Math.max(0, Math.min(100, Math.round(progress)))
})

const kidStreakLead = computed(() => {
    if (!nextStreakMilestone.value) {
        return t('stats.kid.streakLeadUnlocked')
    }

    if (streakCompletedToday.value) {
        return t('stats.kid.streakSafeLeadNext', {
            count: toNextMilestone.value,
        })
    }

    return t('stats.kid.streakRiskLeadNext', {
        count: toNextMilestone.value,
    })
})
</script>

<template>
    <section class="v3-tile v3-pastel v3-peach" style="gap: 14px" :aria-label="t('stats.currentStreak')">
        <div v-if="loading" class="flex flex-col gap-3" aria-hidden="true">
            <div class="v3-skel h-4 w-28" />
            <div class="v3-skel h-12 w-20" />
        </div>

        <template v-else>
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="v3-label flex items-center gap-1.5">
                        <StreakFlame :lit="streakCompletedToday" :size="18" />{{ t('stats.currentStreak') }}
                    </div>
                    <div class="v3-num v3-big mt-2">{{ currentStreak }}</div>
                    <div class="v3-small mt-1.5">{{ t('stats.longestStreak') }}: {{ longestStreak }}</div>
                </div>
                <div class="shrink-0 text-right">
                    <div class="v3-small">{{ t('stats.nextBadge') }}</div>
                    <div v-if="nextStreakMilestone" class="v3-num mt-1 text-2xl font-extrabold leading-none">
                        {{ nextStreakMilestone }}
                    </div>
                </div>
            </div>

            <WeeklyStreakBadges :streak="stats.weeklyStreak" />

            <div class="flex flex-col gap-1.5">
                <PixelProgress :value="streakProgress" />
                <span class="v3-small">
                    {{ nextStreakMilestone ? t('stats.toNextBadge', { count: toNextMilestone }) : t('stats.allBadgesUnlocked') }}
                </span>
            </div>

            <div class="flex flex-col gap-2 border-t pt-3.5" style="border-color: rgb(21 21 21 / 0.16)">
                <div class="v3-label">
                    {{ streakCompletedToday ? t('stats.kid.streakSafeTitle') : t('stats.kid.streakRiskTitle') }}
                </div>
                <p class="v3-small m-0" style="font-weight: 500">{{ kidStreakLead }}</p>
                <button
                    v-if="!streakCompletedToday"
                    type="button"
                    class="v3-btn v3-btn-ink v3-btn-wrap self-start"
                    @click="go(goalsActiveHref)"
                >
                    {{ t('stats.kid.streakRiskCta') }}
                </button>
            </div>
        </template>
    </section>
</template>
