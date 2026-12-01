<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    streak: {
        type: Object,
        default: null,
    },
    compact: {
        type: Boolean,
        default: false,
    },
})

const { t, locale } = useI18n()

const localeCode = computed(() => ({
    lt: 'lt-LT',
    en: 'en-US',
    de: 'de-DE',
}[String(locale.value).split('-')[0]] ?? locale.value ?? 'en-US'))

const days = computed(() => Array.isArray(props.streak?.days) ? props.streak.days : [])
const currentStreak = computed(() => Math.max(0, Number(props.streak?.current_streak ?? 0)))
const completedDays = computed(() => Math.max(0, Number(props.streak?.completed_days ?? 0)))
const totalDays = computed(() => Math.max(1, Number(props.streak?.total_days ?? 7)))

function weekday(date) {
    if (!date) return ''

    return new Intl.DateTimeFormat(localeCode.value, { weekday: 'short' })
        .format(new Date(`${date}T12:00:00`))
        .replace('.', '')
}

function dayStatusKey(day) {
    if (day.completed) return 'stats.weeklyStreakDayComplete'
    if (day.is_today) return 'stats.weeklyStreakDayToday'
    if (day.is_future) return 'stats.weeklyStreakDayUpcoming'
    return 'stats.weeklyStreakDayMissed'
}

// v3 look: the week is seven squares. A done day is filled, today waits with
// an outline, the rest are dim.
function dayClass(day) {
    if (day.completed) return 'week-day--done'
    if (day.is_today) return 'week-day--today'
    return ''
}
</script>

<template>
    <div v-if="days.length" class="flex flex-col gap-2">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="v3-label">{{ t('stats.weeklyStreakTitle') }}</div>
                <div class="v3-small">{{ t('stats.weeklyStreakCount', { count: currentStreak }) }}</div>
            </div>
            <span class="v3-small v3-num shrink-0">
                {{ t('stats.weeklyStreakProgress', { completed: completedDays, total: totalDays }) }}
            </span>
        </div>

        <div class="grid grid-cols-7" :class="compact ? 'gap-1' : 'gap-1.5'">
            <div
                v-for="day in days"
                :key="day.date"
                class="flex min-w-0 flex-col items-center gap-1"
                :title="t(dayStatusKey(day), { day: weekday(day.date) })"
            >
                <span
                    class="week-day"
                    :class="[dayClass(day), { 'week-day--compact': compact }]"
                    role="img"
                    :aria-label="t(dayStatusKey(day), { day: weekday(day.date) })"
                />
                <span class="truncate text-[10px] font-bold uppercase leading-none" aria-hidden="true">
                    {{ weekday(day.date) }}
                </span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.week-day {
    width: 22px;
    height: 22px;
    border-radius: 5px;
    box-sizing: border-box;
    background-color: rgb(var(--v3-text) / 0.16);
}
.week-day--compact { width: 18px; height: 18px; border-radius: 4px; }
.week-day--done { background-color: rgb(var(--v3-text)); }
.week-day--today { background-color: transparent; border: 2px solid rgb(var(--v3-text)); }
</style>
