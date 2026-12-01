<script setup>
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { r } from '@/utils/dashboardRoutes'
import { useKidTone } from '@/composables/useKidTones'
import StatusPopover from '@/Components/StatusPopover.vue'
import WeeklyRankBadge from '@/Components/WeeklyRankBadge.vue'
import WeeklyStreakBadges from '@/Components/WeeklyStreakBadges.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import StreakFlame from '@/Components/V3/StreakFlame.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t } = useI18n()
const kidTone = useKidTone()

function freezeLimit(streak) {
    return Math.max(1, Math.min(Number(streak?.freeze_limit ?? 1), 2))
}

function freezeRemaining(streak) {
    return Math.max(0, Number(
        streak?.freeze_remaining_this_week
        ?? streak?.freeze_remaining_this_month
        ?? 0,
    ))
}

function streakTooltipTodayKey(streak) {
    return streak?.completed_today ? 'family.streakTooltipTodayActive' : 'family.streakTooltipTodayPending'
}

function savingGoalProgress(goal) {
    return Math.max(0, Math.min(100, Number(goal?.progress ?? 0) || 0))
}

defineProps({
    kids: {
        type: Array,
        default: () => [],
    },
    adults: {
        type: Array,
        default: () => [],
    },
    familyStreaks: {
        type: Object,
        default: () => ({}),
    },
    loading: {
        type: Boolean,
        default: false,
    },
    isParent: {
        type: Boolean,
        default: false,
    },
})
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex items-baseline justify-between gap-3">
            <h2 class="v3-h2">{{ t('family.title') }}</h2>
            <Link v-if="isParent" :href="r('family.index')" class="v3-link">
                {{ t('family.manageShort') }}<PixelIcon name="next" :size="12" />
            </Link>
        </div>

        <!-- Kids: every kid on their own pastel. -->
        <section class="flex flex-col gap-3" :aria-label="t('family.kids')">
            <h3 class="v3-eyebrow m-0">{{ t('family.kids') }}</h3>

            <div v-if="loading" class="flex flex-col gap-3" aria-hidden="true">
                <div class="v3-skel h-36" style="border-radius: 28px" />
                <div class="v3-skel h-36" style="border-radius: 28px" />
            </div>

            <template v-else-if="kids.length">
                <div
                    v-for="k in kids"
                    :key="k.id"
                    class="v3-tile v3-pastel"
                    :class="`v3-${kidTone(k)}`"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <V3Avatar v-if="k.avatar_url" :name="k.name" :src="k.avatar_url" :tone="kidTone(k)" :size="32" />
                            <span class="v3-h3 min-w-0 break-words">{{ k.name }}</span>
                            <WeeklyRankBadge :ranking="k.global_weekly_rank" size="sm" align="left" look="v3" />
                        </div>

                        <StatusPopover v-if="familyStreaks[k.id]" align="right" look="v3">
                            <template #trigger="{ toggle, isOpen, panelId }">
                                <button
                                    type="button"
                                    :aria-controls="panelId"
                                    :aria-expanded="isOpen"
                                    class="family-chip v3-amt text-[15px]"
                                    @click.stop="toggle"
                                >
                                    <StreakFlame :lit="Boolean(familyStreaks[k.id].completed_today)" :size="18" />
                                    <span class="v3-num">{{ familyStreaks[k.id].current_streak || 0 }}</span>
                                </button>
                            </template>
                            <div class="flex items-center justify-between gap-3">
                                <div class="v3-label">{{ t('family.streakTooltipTitle') }}</div>
                                <StreakFlame :lit="Boolean(familyStreaks[k.id].completed_today)" :size="18" />
                            </div>
                            <div class="v3-muted mt-2 flex flex-col gap-1 text-[13px] leading-snug">
                                <div>{{ t('family.streakTooltipCurrent', { count: familyStreaks[k.id].current_streak || 0 }) }}</div>
                                <div>{{ t('family.streakTooltipLongest', { count: familyStreaks[k.id].longest_streak || 0 }) }}</div>
                                <div>{{ t(streakTooltipTodayKey(familyStreaks[k.id])) }}</div>
                            </div>
                            <WeeklyStreakBadges
                                v-if="familyStreaks[k.id].weekly_streak"
                                :streak="familyStreaks[k.id].weekly_streak"
                                compact
                                class="mt-3 border-t pt-3"
                                style="border-color: rgb(var(--v3-line))"
                            />
                        </StatusPopover>
                    </div>

                    <div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-2">
                        <StatusPopover align="left" look="v3">
                            <template #trigger="{ toggle, isOpen, panelId }">
                                <button
                                    type="button"
                                    :aria-controls="panelId"
                                    :aria-expanded="isOpen"
                                    class="family-chip v3-amt v3-num v3-big"
                                    style="gap: 8px"
                                    @click.stop="toggle"
                                >
                                    {{ Number(k.balance || 0) }}<LemoIcon style="width: 26px; height: 26px" />
                                </button>
                            </template>
                            <div class="flex items-center justify-between gap-3">
                                <div class="v3-label">{{ t('family.lemoTooltipTitle') }}</div>
                                <LemoIcon style="width: 18px; height: 18px" />
                            </div>
                            <p class="v3-muted m-0 mt-2 text-[13px] leading-snug">{{ t('family.lemoTooltip') }}</p>
                            <p class="m-0 mt-2 text-[13px] font-bold">
                                {{ t('family.lemoTooltipBalance', { count: Number(k.balance || 0) }) }}
                            </p>
                        </StatusPopover>

                        <StatusPopover v-if="familyStreaks[k.id]" align="right" look="v3">
                            <template #trigger="{ toggle, isOpen, panelId }">
                                <button
                                    type="button"
                                    :aria-controls="panelId"
                                    :aria-expanded="isOpen"
                                    class="family-chip v3-pill v3-pill-card"
                                    :class="{ 'opacity-60': freezeRemaining(familyStreaks[k.id]) === 0 }"
                                    style="min-height: 32px"
                                    @click.stop="toggle"
                                >
                                    <span>{{ t('family.freezeTooltipTitle') }}</span>
                                    <span class="v3-num">{{ Math.min(freezeRemaining(familyStreaks[k.id]), freezeLimit(familyStreaks[k.id])) }}/{{ freezeLimit(familyStreaks[k.id]) }}</span>
                                    <span v-if="freezeRemaining(familyStreaks[k.id]) === 0" class="hidden sm:inline">
                                        · {{ t('family.freezeInactive') }}
                                    </span>
                                </button>
                            </template>
                            <div class="v3-label">{{ t('family.freezeTooltipTitle') }}</div>
                            <p class="v3-muted m-0 mt-2 text-[13px] leading-snug">{{ t('family.freezeTooltip') }}</p>
                            <p class="m-0 mt-2 text-[13px] font-bold">
                                {{
                                    t('family.freezeTooltipUsage', {
                                        remaining: freezeRemaining(familyStreaks[k.id]),
                                        limit: freezeLimit(familyStreaks[k.id]),
                                    })
                                }}
                            </p>
                        </StatusPopover>
                    </div>

                    <div v-if="k.saving_goal" class="flex flex-col gap-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="v3-small min-w-0 break-words" style="font-weight: 700">
                                {{ t('family.savingFor') }}: {{ k.saving_goal.title }}
                            </span>
                            <span class="v3-small v3-num shrink-0" style="font-weight: 700">
                                {{ savingGoalProgress(k.saving_goal) }}%
                            </span>
                        </div>
                        <PixelProgress :value="savingGoalProgress(k.saving_goal)" />
                        <span class="v3-num text-[13px] font-semibold">
                            {{
                                k.saving_goal.can_redeem
                                    ? t('family.savingReady')
                                    : t('family.savingRemaining', { count: k.saving_goal.remaining_lemo })
                            }}
                        </span>
                    </div>
                </div>
            </template>

            <div v-else class="v3-card flex flex-col items-start gap-2 p-[18px]">
                <p class="v3-h3 m-0">{{ t('family.empty.kidsDashboardTitle') }}</p>
                <p class="v3-muted m-0 text-[15px]">{{ t('family.empty.kidsDashboardLead') }}</p>
                <Link v-if="isParent" :href="r('family.index')" class="v3-btn v3-btn-ink mt-1">
                    {{ t('family.empty.kidsDashboardCta') }}
                </Link>
            </div>
        </section>

        <!-- Adults -->
        <section class="v3-card flex flex-col overflow-hidden" :aria-label="t('family.adults')">
            <h3 class="v3-h3 px-[18px] pb-3 pt-4">{{ t('family.adults') }}</h3>

            <div v-if="loading" class="flex flex-col gap-2 px-[18px] pb-4" aria-hidden="true">
                <div class="v3-skel h-9" />
                <div class="v3-skel h-9" />
            </div>

            <template v-else-if="adults.length">
                <div v-for="a in adults" :key="a.id" class="v3-li v3-li-top">
                    <V3Avatar :name="a.name" :src="a.avatar_url || ''" tone="lemon" :size="32" />
                    <span class="min-w-0 flex-1 break-words text-base font-semibold leading-tight">{{ a.name }}</span>
                    <span class="v3-pill" :class="a.is_primary ? 'v3-pastel v3-lemon' : 'v3-pill-card'">
                        {{ a.is_primary ? t('label.primary') : (a.role_in_family || t('label.other')) }}
                    </span>
                </div>
            </template>

            <p v-else class="v3-muted m-0 px-[18px] pb-4 text-[15px]">
                {{ t('family.empty.adults') }}
            </p>
        </section>
    </div>
</template>

<style scoped>
.family-chip {
    min-height: 44px;
    padding: 0;
    border: 0;
    background: transparent;
    font-family: inherit;
    color: inherit;
    cursor: pointer;
}
.family-chip.v3-pill { padding: 4px 10px; min-height: 32px; border: 1px solid rgb(var(--v3-line)); background-color: rgb(var(--v3-card)); color: rgb(var(--v3t-text)); }
.family-chip.v3-big { font-family: var(--v3-font-display); }
</style>
