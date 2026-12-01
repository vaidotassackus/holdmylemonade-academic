<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const { t } = useI18n()

const props = defineProps({
    stats: {
        type: Object,
        required: true,
    },
    monthlyTrend: {
        type: Array,
        default: () => [],
    },
})

const maxTrendCount = computed(() => {
    const counts = props.monthlyTrend.map(m => m.count)
    return Math.max(...counts, 1)
})

const goalsToNextMilestone = computed(() => {
    if (!props.stats.next_milestone) return 0
    return props.stats.next_milestone - props.stats.total_completed
})
</script>

<template>
    <div class="flex flex-col gap-4">
        <!-- The numbers, as small cards -->
        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,8rem),1fr))] gap-3">
            <div class="v3-card stat-card">
                <div class="v3-num stat-number">{{ stats.total_completed }}</div>
                <div class="v3-muted v3-small">{{ t('history.stats.totalCompleted') }}</div>
            </div>

            <div class="v3-card stat-card">
                <div class="v3-num stat-number">{{ stats.total_lemo_earned }}<LemoIcon style="width: 22px; height: 22px" /></div>
                <div class="v3-muted v3-small">{{ t('history.stats.totalLemo') }}</div>
            </div>

            <div class="v3-card stat-card">
                <div class="v3-num stat-number"><PixelIcon name="flame" :size="22" />{{ stats.current_streak }}</div>
                <div class="v3-muted v3-small">{{ t('history.stats.currentStreak') }}</div>
            </div>

            <div class="v3-card stat-card">
                <div class="v3-num stat-number"><PixelIcon name="star" :size="22" />{{ stats.longest_streak }}</div>
                <div class="v3-muted v3-small">{{ t('history.stats.longestStreak') }}</div>
            </div>
        </div>

        <!-- The next milestone, on lilac (the colour of badges) -->
        <div v-if="stats.next_milestone" class="v3-tile v3-pastel v3-lilac">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h3 class="v3-h3">{{ t('history.stats.nextMilestone') }}: <span class="v3-num">{{ stats.next_milestone }}</span></h3>
                <span class="v3-small v3-num" style="font-weight: 700">{{ t('history.stats.goalsToGo', { count: goalsToNextMilestone }) }}</span>
            </div>
            <PixelProgress :value="Math.min(Number(stats.milestone_progress) || 0, 100)" large />
        </div>

        <!-- Month by month -->
        <div class="v3-card flex flex-col gap-4 p-[18px]">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h3 class="v3-h3">{{ t('history.trend.title') }}</h3>
                <span class="v3-muted v3-small">{{ t('history.trend.subtitle') }}</span>
            </div>

            <div class="flex h-36 items-end justify-between gap-2">
                <div
                    v-for="month in monthlyTrend"
                    :key="month.month"
                    class="flex min-w-0 flex-1 flex-col items-center gap-1.5"
                >
                    <span class="v3-num text-xs font-bold" :class="{ 'v3-muted': !month.count }">{{ month.count }}</span>
                    <div class="flex h-24 w-full items-end justify-center">
                        <div
                            class="trend-bar"
                            :class="{ 'trend-bar--empty': !month.count }"
                            :style="{
                                height: `${Math.max((month.count / maxTrendCount) * 100, month.count > 0 ? 10 : 4)}%`,
                                minHeight: month.count > 0 ? '12px' : '4px'
                            }"
                        />
                    </div>
                    <div class="v3-muted max-w-full break-words text-center text-xs font-semibold">{{ month.label }}</div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.stat-card { display: flex; flex-direction: column; gap: 6px; padding: 16px; border-radius: 24px; }
.stat-number {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 32px;
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.03em;
}
.trend-bar { width: 100%; max-width: 40px; border-radius: 4px; background-color: rgb(var(--v3-text)); }
.trend-bar--empty { background-color: rgb(var(--v3-text) / 0.16); }
</style>
