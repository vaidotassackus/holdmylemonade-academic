<script setup>
import { ref, computed } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import HistoryStats from '@/Pages/Goals/Partials/HistoryStats.vue'

const { t } = useI18n()
const page = usePage()

const props = defineProps({
    goalsByMonth: { type: Array, default: () => [] },
    pagination: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
    monthlyTrend: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    freezeDates: { type: Array, default: () => [] },
    calendarCompletions: { type: Array, default: () => [] },
})

const fromDate = ref(props.filters?.from || '')
const toDate = ref(props.filters?.to || '')

const currentMonth = ref(new Date())

const hasGoals = computed(() => {
    return props.goalsByMonth.some(month => month.goals && month.goals.length > 0)
})

const locale = computed(() => page.props.locale || 'en')

const completedByDay = computed(() => {
    const map = new Map()
    for (const entry of props.calendarCompletions || []) {
        if (!entry?.date) continue
        map.set(entry.date, Number(entry.count || 0))
    }
    return map
})

const freezeByDay = computed(() => {
    const set = new Set()
    for (const date of props.freezeDates || []) {
        if (typeof date === 'string' && date.length >= 10) {
            set.add(date.slice(0, 10))
        }
    }
    return set
})

const monthLabel = computed(() => {
    return new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric' })
        .format(currentMonth.value)
})

const weekdayLabels = computed(() => {
    const formatter = new Intl.DateTimeFormat(locale.value, { weekday: 'short' })

    return Array.from({ length: 7 }, (_, index) => formatter
        .format(new Date(2024, 0, index + 1))
        .replace('.', ''))
})

const currentPage = computed(() => Number(props.pagination?.current_page || 1))
const lastPage = computed(() => Number(props.pagination?.last_page || 1))
const hasPagination = computed(() => lastPage.value > 1)
const paginationFrom = computed(() => Number(props.pagination?.from || 0))
const paginationTo = computed(() => Number(props.pagination?.to || 0))
const paginationTotal = computed(() => Number(props.pagination?.total || 0))

const visiblePages = computed(() => {
    const total = lastPage.value
    const current = currentPage.value
    const start = Math.max(1, current - 2)
    const end = Math.min(total, start + 4)
    const adjustedStart = Math.max(1, end - 4)
    const pages = []

    for (let pageNumber = adjustedStart; pageNumber <= end; pageNumber += 1) {
        pages.push(pageNumber)
    }

    return pages
})

const calendarDays = computed(() => {
    const year = currentMonth.value.getFullYear()
    const month = currentMonth.value.getMonth()
    const first = new Date(year, month, 1)
    const last = new Date(year, month + 1, 0)
    const daysInMonth = last.getDate()
    const startOffset = (first.getDay() + 6) % 7 // Monday start
    const cells = []

    for (let i = 0; i < startOffset; i++) {
        cells.push({ date: null, key: `empty-${i}` })
    }

    for (let day = 1; day <= daysInMonth; day++) {
        const d = new Date(year, month, day)
        const key = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`
        const today = new Date()
        today.setHours(0, 0, 0, 0)
        d.setHours(0, 0, 0, 0)
        const isFuture = d.getTime() > today.getTime()
        cells.push({
            date: d,
            key,
            count: completedByDay.value.get(key) || 0,
            isFuture,
            isToday: d.getTime() === today.getTime(),
            isFrozen: freezeByDay.value.has(key),
        })
    }

    const remainder = cells.length % 7
    if (remainder) {
        const toAdd = 7 - remainder
        for (let i = 0; i < toAdd; i++) {
            cells.push({ date: null, key: `tail-${i}` })
        }
    }

    return cells
})

const monthCompletedDays = computed(() => calendarDays.value
    .filter(cell => cell.date && cell.count > 0)
    .length)

const monthTotalDays = computed(() => calendarDays.value
    .filter(cell => cell.date)
    .length)

function calendarDayStatusKey(cell) {
    if (cell.isFrozen) return 'history.calendar.dayFrozen'
    if (cell.count > 0) return 'history.calendar.dayComplete'
    if (cell.isToday) return 'history.calendar.dayToday'
    if (cell.isFuture) return 'history.calendar.dayUpcoming'

    return 'history.calendar.dayMissed'
}

// v3 look: a done day is mint, a day the freeze saved is peach (the streak's
// colour), today waits in sky, the rest are dim squares.
function calendarDayClasses(cell) {
    if (cell.isFrozen) return 'day--frozen'
    if (cell.count > 0) return 'day--done'
    if (cell.isToday) return 'day--today'
    if (cell.isFuture) return 'day--future'
    return 'day--missed'
}

function prevMonth() {
    const d = new Date(currentMonth.value)
    d.setDate(1)
    d.setMonth(d.getMonth() - 1)
    currentMonth.value = d
}

function nextMonth() {
    const d = new Date(currentMonth.value)
    d.setDate(1)
    d.setMonth(d.getMonth() + 1)
    currentMonth.value = d
}

function applyFilters() {
    const params = {}
    if (fromDate.value) params.from = fromDate.value
    if (toDate.value) params.to = toDate.value

    router.get('/goals/history', params, {
        preserveState: true,
        preserveScroll: true,
    })
}

function clearFilters() {
    fromDate.value = ''
    toDate.value = ''
    router.get('/goals/history', {}, {
        preserveState: true,
        preserveScroll: true,
    })
}

function pageParams(pageNumber) {
    const params = {}
    if (fromDate.value) params.from = fromDate.value
    if (toDate.value) params.to = toDate.value
    if (pageNumber > 1) params.page = pageNumber

    return params
}

function goToPage(pageNumber) {
    const targetPage = Number(pageNumber)
    if (targetPage < 1 || targetPage > lastPage.value || targetPage === currentPage.value) {
        return
    }

    router.get('/goals/history', pageParams(targetPage), {
        preserveState: true,
        preserveScroll: true,
    })
}

function formatDate(value) {
    if (!value) return ''

    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''

    return new Intl.DateTimeFormat(locale.value, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date)
}

function formatMonthLabel(month, fallback) {
    if (!month || !/^\d{4}-\d{2}$/.test(month)) return fallback

    const [year, monthNumber] = month.split('-').map(Number)
    return new Intl.DateTimeFormat(locale.value, {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, monthNumber - 1, 1))
}
</script>

<template>
    <Head :title="t('history.headTitle')" />

    <AppLayout look="v3">
        <div class="v3 v3-page">
            <V3PageHeader :eyebrow="t('history.kicker')" :title="t('history.title')" />

            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                <!-- Numbers and the months -->
                <div class="min-w-0">
                    <HistoryStats :stats="stats" :monthly-trend="monthlyTrend" />
                </div>

                <!-- The month, day by day -->
                <section class="v3-card flex min-w-0 flex-col gap-4 p-[18px]">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="v3-h3">{{ t('history.calendar.title') }}</h2>
                            <div class="v3-muted v3-small mt-1">
                                {{ t('history.calendar.completedDays', { count: monthCompletedDays }) }}
                            </div>
                        </div>
                        <div class="flex min-w-0 w-full items-center justify-between gap-2 sm:w-auto sm:flex-1 sm:justify-end">
                            <button
                                type="button"
                                class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                                :aria-label="t('history.calendar.previousMonth')"
                                @click="prevMonth"
                            >
                                <PixelIcon name="back" :size="14" />
                            </button>
                            <div class="min-w-0 flex-1 text-center sm:flex-none">
                                <div class="text-[15px] font-bold">{{ monthLabel }}</div>
                                <div class="v3-muted v3-num text-xs font-semibold">
                                    {{ t('history.calendar.monthProgress', { completed: monthCompletedDays, total: monthTotalDays }) }}
                                </div>
                            </div>
                            <button
                                type="button"
                                class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                                :aria-label="t('history.calendar.nextMonth')"
                                @click="nextMonth"
                            >
                                <PixelIcon name="next" :size="14" />
                            </button>
                        </div>
                    </div>

                    <div class="v3-muted grid grid-cols-7 gap-1.5 text-[10px] font-bold uppercase">
                        <div v-for="day in weekdayLabels" :key="day" class="truncate text-center">{{ day }}</div>
                    </div>

                    <div class="grid grid-cols-7 justify-items-center gap-x-1.5 gap-y-2.5">
                        <template v-for="cell in calendarDays" :key="cell.key">
                            <div
                                v-if="cell.date"
                                class="flex min-w-0 w-full flex-col items-center gap-1"
                                :title="t(calendarDayStatusKey(cell), { day: cell.date.getDate(), count: cell.count })"
                            >
                                <span class="v3-num text-[10px] font-bold" :class="{ 'v3-muted': !cell.isToday }">
                                    {{ cell.date.getDate() }}
                                </span>
                                <span
                                    class="day"
                                    :class="calendarDayClasses(cell)"
                                    role="img"
                                    :aria-label="t(calendarDayStatusKey(cell), { day: cell.date.getDate(), count: cell.count })"
                                >
                                    <PixelIcon v-if="cell.isFrozen" name="lock" :size="12" />
                                    <span v-else-if="cell.count > 0" class="v3-num" aria-hidden="true">{{ cell.count }}</span>
                                </span>
                            </div>
                            <div v-else class="h-12 min-w-0 w-full max-w-8 sm:max-w-9" />
                        </template>
                    </div>

                    <div class="v3-muted flex flex-wrap items-center gap-x-4 gap-y-2 border-t pt-3 text-xs font-semibold" style="border-color: rgb(var(--v3-line))">
                        <span class="inline-flex items-center gap-1.5"><span class="day day--legend day--done" />{{ t('history.calendar.completed') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="day day--legend day--today" />{{ t('history.calendar.today') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="day day--legend day--frozen" />{{ t('history.calendar.freezeDay') }}</span>
                    </div>
                </section>
            </div>

            <!-- Date filters -->
            <section class="v3-card flex flex-wrap items-end gap-4 p-[18px]">
                <div class="v3-field" style="flex: 1 1 140px">
                    <label for="history-from">{{ t('history.filters.from') }}</label>
                    <input id="history-from" v-model="fromDate" type="date" class="v3-input">
                </div>
                <div class="v3-field" style="flex: 1 1 140px">
                    <label for="history-to">{{ t('history.filters.to') }}</label>
                    <input id="history-to" v-model="toDate" type="date" class="v3-input">
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="v3-btn v3-btn-ink" style="min-height: 48px" @click="applyFilters">
                        {{ t('history.filters.apply') }}
                    </button>
                    <button
                        v-if="fromDate || toDate"
                        type="button"
                        class="v3-btn v3-btn-line"
                        style="min-height: 48px"
                        @click="clearFilters"
                    >
                        {{ t('history.filters.clear') }}
                    </button>
                </div>
            </section>

            <!-- The goals, month by month -->
            <template v-if="hasGoals">
                <section
                    v-for="monthGroup in goalsByMonth"
                    :key="monthGroup.month || monthGroup.label"
                    class="flex flex-col gap-4"
                >
                    <div class="month-head">
                        <h2 class="v3-h2 flex flex-wrap items-baseline gap-x-3">
                            {{ formatMonthLabel(monthGroup.month, monthGroup.label) }}
                            <span class="v3-muted v3-num text-base font-semibold" style="letter-spacing: 0">
                                {{ t('goals.count', { count: monthGroup.goals?.length || 0 }) }}
                            </span>
                        </h2>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <article
                            v-for="goal in monthGroup.goals"
                            :key="goal.id"
                            class="v3-card flex min-h-[150px] flex-col justify-between gap-4 p-4"
                            style="border-radius: 24px"
                        >
                            <div class="flex min-w-0 flex-col gap-3">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="v3-pill v3-pastel v3-mint">
                                        <PixelIcon name="check" :size="10" />{{ t('history.list.completedBadge') }}
                                    </span>
                                    <span class="v3-muted v3-num shrink-0 text-xs font-semibold">{{ formatDate(goal.completed_at) }}</span>
                                </div>
                                <div>
                                    <h3 class="m-0 line-clamp-2 text-[17px] font-bold leading-snug">{{ goal.title }}</h3>
                                    <p v-if="goal.description" class="v3-muted m-0 mt-1 line-clamp-2 text-sm">{{ goal.description }}</p>
                                </div>
                            </div>

                            <div class="flex items-center justify-between border-t pt-3" style="border-color: rgb(var(--v3-line))">
                                <span class="v3-muted text-xs font-semibold">{{ t('history.card.earned') }}</span>
                                <span class="v3-amt">+{{ goal.target_lemo }}<LemoIcon /></span>
                            </div>
                        </article>
                    </div>
                </section>

                <div v-if="paginationTotal" class="v3-card flex flex-col items-center justify-between gap-3 p-4 sm:flex-row" style="border-radius: 24px">
                    <p class="v3-muted v3-small m-0">
                        {{ t('history.pagination.showing', { from: paginationFrom, to: paginationTo, total: paginationTotal }) }}
                    </p>
                    <div v-if="hasPagination" class="flex flex-wrap items-center justify-center gap-1.5">
                        <button
                            type="button"
                            class="v3-btn v3-btn-soft v3-btn-sm"
                            :disabled="currentPage <= 1"
                            @click="goToPage(currentPage - 1)"
                        >
                            {{ t('history.pagination.previous') }}
                        </button>
                        <button
                            v-for="pageNumber in visiblePages"
                            :key="pageNumber"
                            type="button"
                            class="v3-btn v3-btn-sm v3-num"
                            :class="pageNumber === currentPage ? 'v3-btn-ink' : 'v3-btn-soft'"
                            :aria-current="pageNumber === currentPage ? 'page' : undefined"
                            @click="goToPage(pageNumber)"
                        >
                            {{ pageNumber }}
                        </button>
                        <button
                            type="button"
                            class="v3-btn v3-btn-soft v3-btn-sm"
                            :disabled="currentPage >= lastPage"
                            @click="goToPage(currentPage + 1)"
                        >
                            {{ t('history.pagination.next') }}
                        </button>
                    </div>
                </div>
            </template>

            <EmptyState
                v-else
                look="v3"
                icon="crown"
                tone="lilac"
                :title="t('history.empty.title')"
                :description="t('history.empty.lead')"
            />
        </div>
    </AppLayout>
</template>

<style scoped>
.day {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    aspect-ratio: 1;
    width: 100%;
    max-width: 2.25rem;
    border-radius: 9px;
    box-sizing: border-box;
    font-size: 12px;
    font-weight: 800;
    color: #151515;
}
.day--done { background-color: #BFEBD2; }
.day--frozen { background-color: #FFD5B8; }
.day--today { background-color: #C4DCFF; border: 2px solid #151515; }
.day--future { border: 1.5px dashed rgb(var(--v3-text) / 0.16); }
.day--missed { background-color: rgb(var(--v3-text) / 0.08); }
.day--legend { width: 16px; max-width: 16px; border-radius: 5px; border-width: 1.5px; }

/* The month's heading stays in view while its goals scroll. */
.month-head {
    position: sticky;
    top: 0;
    z-index: 10;
    padding: 8px 0;
    background-color: rgb(var(--v3-ground));
}
@media (min-width: 1101px) {
    .month-head { top: 76px; }
}
</style>
