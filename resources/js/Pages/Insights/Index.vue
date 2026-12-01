<script setup>
import { computed, watch } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { kidPastelMap } from '@/utils/pixelArt'
import { usePersistentDismiss } from '@/composables/usePersistentDismiss'
import { usePromptCooldown } from '@/composables/usePromptCooldown'
import { usePremiumState } from '@/composables/usePremiumState'
import { trackEvent } from '@/utils/analytics'

const { t } = useI18n()
const { dismissed: insightsLockDismissed, dismiss: dismissInsightsLock } = usePersistentDismiss('insights_lock')
const { allowedToShow: insightsLockAllowed, evaluatePromptDisplay: evaluateInsightsLockPrompt } = usePromptCooldown('insights_lock')
const { effectiveIsPremium } = usePremiumState()

const props = defineProps({
    isPremium: { type: Boolean, default: false },
    insights: {
        type: Object,
        default: () => ({
            summary: {},
            kids: [],
            trend: [],
            trend_children: [],
            stagnant_goals: [],
        }),
    },
})

const summary = computed(() => props.insights?.summary ?? {})
const kids = computed(() => props.insights?.kids ?? [])
const trend = computed(() => props.insights?.trend ?? [])
const trendChildren = computed(() => props.insights?.trend_children ?? [])
const stagnantGoals = computed(() => props.insights?.stagnant_goals ?? [])
const isPremium = computed(() => effectiveIsPremium.value || props.isPremium)
const insightsLockEligible = computed(() => !isPremium.value && !insightsLockDismissed.value)
const showInsightsLockPrompt = computed(() => insightsLockEligible.value && insightsLockAllowed.value)
const rewardRedemptionRate = computed(() => clampPercent(summary.value.reward_redemption_rate ?? 0))
const completed7dDelta = computed(() => Number(summary.value.completed_7d_delta ?? 0))

const maxTrend = computed(() => {
    const counts = trend.value.map((item) => item.total ?? item.count ?? 0)
    return Math.max(1, ...counts)
})

// v3 look: a kid's colour in the chart is their own pastel, by place in the family.
const PASTEL_HEX = {
    lemon: '#FFE58F', mint: '#BFEBD2', sky: '#C4DCFF', berry: '#FFCCD9', peach: '#FFD5B8', lilac: '#DCD2FF',
}
const kidTones = computed(() => kidPastelMap([...kids.value, ...trendChildren.value]))

function toneFor(id) {
    return kidTones.value.get(Number(id || 0)) || 'lemon'
}

function clampPercent(value) {
    return Math.min(100, Math.max(0, Number(value || 0)))
}

function formatNumber(value) {
    return Number(value ?? 0).toLocaleString()
}

function formatDelta(value) {
    const numeric = Number(value ?? 0)
    return numeric > 0 ? `+${numeric}` : String(numeric)
}

// Mint went well, peach needs a look, lemon needs the parent.
function deltaTone(value) {
    const numeric = Number(value ?? 0)
    if (numeric > 0) return 'v3-pastel v3-mint'
    if (numeric < 0) return 'v3-pastel v3-peach'
    return 'v3-pill-card'
}

function streakStatusTone(status) {
    if (status === 'safe') return 'v3-pastel v3-mint'
    if (status === 'risk') return 'v3-pastel v3-peach'
    return 'v3-pill-card'
}

function attentionTone(level) {
    if (level === 'high') return 'v3-pastel v3-lemon'
    if (level === 'medium') return 'v3-pastel v3-peach'
    return 'v3-pastel v3-mint'
}

function colorFor(id) {
    return PASTEL_HEX[toneFor(id)]
}

function trendTotal(item) {
    return item?.total ?? item?.count ?? 0
}

function trendHeight(item) {
    const total = trendTotal(item)
    if (!total) return '6%'
    return `${Math.max(12, Math.round((total / maxTrend.value) * 100))}%`
}

function segmentHeight(count, total) {
    if (!total) return 0
    return Math.round((count / total) * 100)
}

function handleKidActionClick(kid) {
    trackEvent('insight_kid_cta_clicked', {
        child_id: kid.id,
        attention_level: kid.attention_level ?? null,
        action_type: kid.recommended_action?.type ?? null,
    })
}

watch(insightsLockEligible, (eligible) => {
    evaluateInsightsLockPrompt(eligible)
}, { immediate: true })
</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('insights.headTitle')" />

        <div class="v3 v3-page">
            <V3PageHeader :title="t('insights.headTitle')">
                <template #actions>
                    <span class="v3-pill v3-pastel v3-lilac"><PixelIcon name="star" :size="10" />{{ t('dashboard.premium.badge') }}</span>
                </template>
            </V3PageHeader>

            <section v-if="showInsightsLockPrompt" class="v3-block v3-pastel v3-lemon flex flex-col items-start gap-3">
                <div class="flex w-full items-start justify-between gap-3">
                    <div class="flex max-w-2xl flex-col items-start gap-2">
                        <span class="v3-pill v3-pill-card">{{ t('dashboard.premium.badge') }}</span>
                        <h2 class="v3-h3 mt-1">{{ t('insights.lockedTitle') }}</h2>
                        <p class="m-0 text-[15px] font-medium">{{ t('insights.lockedBody') }}</p>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-round shrink-0"
                        :aria-label="t('dashboard.premium.dismiss')"
                        :title="t('dashboard.premium.dismiss')"
                        @click="dismissInsightsLock"
                    >
                        <PixelIcon name="close" :size="14" />
                    </button>
                </div>
                <Link href="/premium?entry=insights_lock" class="v3-btn v3-btn-ink">
                    {{ t('insights.lockedCta') }}
                </Link>
            </section>

            <div class="relative">
                <div
                    :class="!isPremium ? 'pointer-events-none select-none opacity-55' : ''"
                    class="flex flex-col gap-6"
                    :aria-hidden="!isPremium ? 'true' : undefined"
                >
                    <!-- The numbers -->
                    <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div class="v3-card kpi">
                            <div class="v3-muted v3-small">{{ t('insights.cards.completed7dTitle') }}</div>
                            <div class="flex items-end justify-between gap-3">
                                <div class="v3-num kpi-number">{{ formatNumber(summary.completed_7d ?? 0) }}</div>
                                <span class="v3-pill v3-num" :class="deltaTone(completed7dDelta)">{{ formatDelta(completed7dDelta) }}</span>
                            </div>
                            <div class="v3-muted text-[13px]">{{ t('insights.cards.vsPrevious7d', { count: summary.previous_completed_7d ?? 0 }) }}</div>
                        </div>

                        <div class="v3-card kpi">
                            <div class="v3-muted v3-small">{{ t('insights.cards.completionRateTitle') }}</div>
                            <div class="v3-num kpi-number">{{ summary.completion_rate ?? 0 }}%</div>
                            <PixelProgress :value="clampPercent(summary.completion_rate ?? 0)" />
                            <div class="v3-muted text-[13px]">{{ t('insights.cards.completionRateHint') }}</div>
                        </div>

                        <div class="v3-card kpi">
                            <div class="v3-muted v3-small">{{ t('insights.cards.avgCompletionTitle') }}</div>
                            <div class="v3-num kpi-number">{{ summary.avg_completion_days ?? 0 }}</div>
                            <div class="v3-muted text-[13px]">{{ t('insights.cards.avgCompletionHint') }}</div>
                            <div class="v3-small">
                                {{ t('insights.cards.completedGoalsTitle') }}: <span class="v3-num">{{ formatNumber(summary.goals_completed ?? 0) }}</span>
                            </div>
                        </div>

                        <div class="v3-card kpi">
                            <div class="v3-muted v3-small">{{ t('insights.cards.rewardBalanceTitle') }}</div>
                            <div class="v3-num kpi-number">{{ formatNumber(summary.reward_balance ?? 0) }}<LemoIcon style="width: 24px; height: 24px" /></div>
                            <PixelProgress :value="rewardRedemptionRate" />
                            <div class="v3-muted text-[13px]">
                                {{ t('insights.cards.earnedRedeemed', { earned: summary.lemo_earned ?? 0, redeemed: summary.lemo_redeemed ?? 0 }) }}
                            </div>
                        </div>
                    </section>

                    <section class="v3-cols">
                        <!-- Week by week, a kid a colour -->
                        <div class="v3-card v3-cols-main p-[18px]" style="gap: 18px">
                            <div>
                                <h2 class="v3-h3">{{ t('insights.sectionTrend') }}</h2>
                                <p class="v3-muted m-0 mt-1.5 text-sm">{{ t('insights.trendSubtitle') }}</p>
                            </div>
                            <div class="flex h-48 items-end gap-1 sm:gap-2">
                                <div
                                    v-for="item in trend"
                                    :key="item.label"
                                    class="relative flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
                                >
                                    <div class="v3-num text-xs font-bold" :class="{ 'v3-muted': !trendTotal(item) }">{{ trendTotal(item) }}</div>
                                    <div class="trend-bar" :class="{ 'trend-bar--empty': !trendTotal(item) }" :style="{ height: trendHeight(item) }">
                                        <div v-if="trendTotal(item)" class="flex h-full flex-col-reverse">
                                            <div
                                                v-for="segment in item.segments || []"
                                                :key="segment.id"
                                                class="w-full"
                                                :style="{
                                                    height: `${segmentHeight(segment.count || 0, trendTotal(item))}%`,
                                                    backgroundColor: colorFor(segment.id),
                                                }"
                                            />
                                        </div>
                                    </div>
                                    <div class="v3-muted max-w-full break-words text-center text-[11px] font-semibold">{{ item.label }}</div>
                                </div>
                            </div>
                            <div v-if="trendChildren.length" class="flex flex-wrap gap-x-4 gap-y-2 text-[13px] font-semibold">
                                <div
                                    v-for="child in trendChildren"
                                    :key="child.id"
                                    class="flex min-w-0 items-center gap-2 break-words"
                                >
                                    <span class="trend-key" :style="{ backgroundColor: colorFor(child.id) }" />
                                    {{ child.name }}
                                </div>
                            </div>
                        </div>

                        <!-- What stands still, on sky (the colour of waiting) -->
                        <aside class="v3-cols-side">
                            <div class="v3-tile v3-pastel v3-sky" style="gap: 12px">
                                <h2 class="v3-h3 flex items-center gap-2.5"><PixelIcon name="wait" :size="20" />{{ t('insights.cards.stagnantGoalsTitle') }}</h2>
                                <p class="m-0 text-[15px] font-medium">{{ t('insights.cards.stagnantGoalsHint', { days: summary.oldest_stagnant_goal_days ?? 0 }) }}</p>

                                <template v-if="stagnantGoals.length">
                                    <div
                                        v-for="goal in stagnantGoals"
                                        :key="goal.id"
                                        class="v3-card flex flex-col gap-1 px-4 py-3"
                                        style="border-radius: 18px"
                                    >
                                        <div class="break-words text-base font-bold leading-tight">{{ goal.title }}</div>
                                        <div class="v3-muted v3-small">{{ t('insights.cards.stagnantGoalAge', { days: goal.age_days }) }}</div>
                                    </div>
                                </template>
                                <p v-else class="v3-small m-0">{{ t('insights.cards.noStagnantGoals') }}</p>
                            </div>
                        </aside>
                    </section>

                    <!-- Kid by kid -->
                    <section class="flex flex-col gap-4">
                        <div>
                            <h2 class="v3-h2">{{ t('insights.sectionKids') }}</h2>
                            <p class="v3-muted m-0 mt-2 text-[15px]">{{ t('insights.kids.sectionHint') }}</p>
                        </div>

                        <p v-if="!kids.length" class="v3-muted m-0 text-[15px]">{{ t('insights.emptyKids') }}</p>
                        <div v-else class="grid gap-4 lg:grid-cols-2">
                            <div
                                v-for="kid in kids"
                                :key="kid.id"
                                class="v3-card flex flex-col gap-3.5 p-[18px]"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <V3Avatar :name="kid.name" :src="kid.avatar_url || ''" :tone="toneFor(kid.id)" :size="36" />
                                        <div class="min-w-0">
                                            <div class="v3-h3 break-words">{{ kid.name }}</div>
                                            <div class="v3-muted v3-small mt-0.5">{{ t('insights.kids.rate') }}: <span class="v3-num">{{ kid.completion_rate }}%</span></div>
                                        </div>
                                    </div>
                                    <span class="v3-pill" :class="attentionTone(kid.attention_level || 'good')">
                                        {{ t(`insights.kids.attention.${kid.attention_level || 'good'}`) }}
                                    </span>
                                </div>

                                <PixelProgress :value="clampPercent(kid.completion_rate ?? 0)" />

                                <div class="flex flex-wrap gap-2">
                                    <span class="v3-pill kid-stat">{{ t('insights.kids.completed30d') }}: <span class="v3-num">{{ kid.completed_30d }}</span></span>
                                    <span class="v3-pill kid-stat">{{ t('insights.kids.activeGoals') }}: <span class="v3-num">{{ kid.active_goals ?? 0 }}</span></span>
                                    <span class="v3-pill kid-stat">{{ t('insights.kids.stagnantGoals') }}: <span class="v3-num">{{ kid.stagnant_goals ?? 0 }}</span></span>
                                    <span class="v3-pill kid-stat">{{ t('insights.kids.streak') }}: <span class="v3-num">{{ kid.current_streak }}</span></span>
                                    <span class="v3-pill" :class="streakStatusTone(kid.streak_status)">
                                        {{ t(`insights.kids.status.${kid.streak_status}`) }}
                                    </span>
                                </div>

                                <Link
                                    v-if="kid.recommended_action?.href"
                                    :href="kid.recommended_action.href"
                                    class="v3-btn v3-btn-ink v3-btn-wrap self-start"
                                    @click="handleKidActionClick(kid)"
                                >
                                    {{ t(kid.recommended_action.label_key) }}
                                </Link>
                            </div>
                        </div>
                    </section>
                </div>

                <div v-if="!isPremium" class="v3-card v3-popover absolute inset-x-4 top-6 z-10 flex max-w-xl flex-col items-start gap-2.5 p-6">
                    <span class="v3-pill v3-pastel v3-lemon uppercase">{{ t('insights.badgePremium') }}</span>
                    <h2 class="v3-h3 mt-1">{{ t('insights.lockedTitle') }}</h2>
                    <p class="v3-muted m-0 text-[15px]">{{ t('insights.lockedBody') }}</p>
                    <Link href="/premium?entry=insights_preview" class="v3-btn v3-btn-ink mt-1">
                        {{ t('insights.lockedCta') }}
                    </Link>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.kpi { display: flex; flex-direction: column; gap: 10px; padding: 18px; border-radius: 24px; }
.kpi-number {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 40px;
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.04em;
}

/* A week's bar: the kids' pastels stacked, with an ink edge so pale colours read on a card. */
.trend-bar {
    width: 100%;
    overflow: hidden;
    border-radius: 6px;
    border: 1.5px solid rgb(var(--v3-text));
    box-sizing: border-box;
}
.trend-bar--empty { border-color: rgb(var(--v3-text) / 0.16); background-color: rgb(var(--v3-text) / 0.08); }
.trend-key { flex: none; width: 12px; height: 12px; border-radius: 3px; border: 1.5px solid rgb(var(--v3-text)); box-sizing: border-box; }

.kid-stat { background-color: rgb(var(--v3-text) / 0.06); }
</style>
