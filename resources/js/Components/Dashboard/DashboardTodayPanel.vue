<script setup>
import { computed, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { fireConfetti } from '@/utils/useConfetti'
import { triggerLightHaptic } from '@/utils/useHaptics'
import { refreshLemo } from '@/utils/refreshLemo'
import { toast } from '@/utils/toast'
import { trackEvent } from '@/utils/analytics'
import { celebrateDailyMomentum } from '@/utils/dailyMomentum'
import { useKidTone } from '@/composables/useKidTones'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PastelGoalRow from '@/Components/V3/PastelGoalRow.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t, locale } = useI18n()

const props = defineProps({
    stats: {
        type: Object,
        required: true,
    },
    isParent: {
        type: Boolean,
        default: false,
    },
    goalsHref: {
        type: String,
        required: true,
    },
    awardsHref: {
        type: String,
        required: true,
    },
})

const emit = defineEmits(['refresh', 'completed'])
const kidTone = useKidTone()

const completingId = ref(null)
const locallyCompletedIds = ref(new Set())

// Goals done during this visit stay on the page as ticked rows.
const doneRows = ref([])

// A goal row takes one of the pastels that carry no state of their own.
// Sky (waiting) and mint (done) are kept for what they mean.
const ROW_TONES = ['lemon', 'lilac', 'peach', 'berry']

function rowTone(goal) {
    return ROW_TONES[Math.abs(Number(goal?.id || 0)) % ROW_TONES.length]
}

const goals = computed(() => {
    const items = Array.isArray(props.stats?.todayGoals) ? props.stats.todayGoals : []
    return items.filter(goal => !locallyCompletedIds.value.has(Number(goal?.id)))
})
const completedToday = computed(() =>
    Math.max(0, Number(props.stats?.goalsDoneToday ?? 0)) + locallyCompletedIds.value.size
)
const activeCount = computed(() =>
    Math.max(goals.value.length, Number(props.stats?.goalsOpen ?? goals.value.length) - locallyCompletedIds.value.size)
)
const trackedToday = computed(() => activeCount.value + completedToday.value)
const progress = computed(() => {
    if (trackedToday.value <= 0) return 0
    return Math.min(100, Math.round((completedToday.value / trackedToday.value) * 100))
})
const visibleGoals = computed(() => goals.value)
const hiddenGoalsCount = computed(() => Math.max(0, activeCount.value - visibleGoals.value.length))
const rewards = computed(() => {
    const items = Array.isArray(props.stats?.todayRewardProgresses)
        ? props.stats.todayRewardProgresses.filter(item => item && typeof item === 'object')
        : []

    if (items.length > 0) return items

    const fallback = props.stats?.todayRewardProgress
    return fallback && typeof fallback === 'object' ? [fallback] : []
})
const firstWinReady = computed(() =>
    Boolean(props.stats?.firstWinReady)
    && Number(props.stats?.goalsDoneTotal ?? 0) === 0
    && locallyCompletedIds.value.size === 0
)
const selectedRewards = computed(() => rewards.value.filter(reward => Boolean(reward?.is_saving_goal)))
const displayedRewards = computed(() => {
    if (!props.isParent) return rewards.value.slice(0, 1)
    if (selectedRewards.value.length > 0) return selectedRewards.value

    return firstWinReady.value ? rewards.value.slice(0, 1) : []
})
const rewardSectionTitle = computed(() => {
    const isSelected = displayedRewards.value.every(reward => Boolean(reward?.is_saving_goal))
    if (!isSelected) return t('dashboard.today.suggestedReward')

    return t(props.isParent ? 'dashboard.today.nextRewards' : 'dashboard.today.nextReward')
})
const showPanel = computed(() =>
    goals.value.length > 0
    || completedToday.value > 0
    || displayedRewards.value.length > 0
)

function deadlineLabel(goal) {
    if (goal?.is_overdue) return t('dashboard.today.overdue')
    if (goal?.is_due_today) return t('dashboard.today.dueToday')
    if (!goal?.deadline_at) return ''

    try {
        return new Intl.DateTimeFormat(locale.value === 'lt' ? 'lt-LT' : locale.value === 'de' ? 'de-DE' : 'en-US', {
            month: 'short',
            day: 'numeric',
        }).format(new Date(`${goal.deadline_at}T12:00:00`))
    } catch {
        return goal.deadline_at
    }
}

async function completeGoal(goal) {
    const goalId = Number(goal?.id || 0)
    if (!goalId || completingId.value) return

    completingId.value = goalId

    try {
        await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
        const { data } = await axios.post(`/goals/${goalId}/complete-web`, {}, { withCredentials: true })

        locallyCompletedIds.value = new Set([...locallyCompletedIds.value, goalId])
        doneRows.value = [...doneRows.value, goal]
        emit('completed', { lemo: Number(goal?.target_lemo ?? 0) || 0 })
        triggerLightHaptic()
        const dailyMomentumReached = celebrateDailyMomentum(data?.daily_momentum, {
            isParent: props.isParent,
            t,
        })
        if (!dailyMomentumReached) {
            fireConfetti()
        }
        await refreshLemo()
        window.dispatchEvent(new CustomEvent('streak:updated'))

        trackEvent('goal_complete', {
            source: 'dashboard_today',
            target_lemo: Number(goal?.target_lemo ?? 0) || null,
            first_family_completion: Boolean(data?.is_first_family_completion),
        })

        if (data?.is_first_family_completion) {
            trackEvent('first_family_win', {
                source: 'dashboard_today',
                target_lemo: Number(goal?.target_lemo ?? 0) || null,
            })
            toast(t('dashboard.today.firstWinComplete'))
        } else {
            toast(t('goals.toast.completed'))
        }

        emit('refresh')
    } catch (error) {
        toast(error?.response?.data?.message || t('goals.toast.completeFailed'), 'error')
    } finally {
        completingId.value = null
    }
}

// Once the server's numbers include a goal done here, stop counting it twice.
watch(() => props.stats?.todayGoals, (list) => {
    if (locallyCompletedIds.value.size === 0) return
    const stillOpen = new Set((Array.isArray(list) ? list : []).map(goal => Number(goal?.id)))
    const pending = [...locallyCompletedIds.value].filter(id => stillOpen.has(id))
    if (pending.length !== locallyCompletedIds.value.size) {
        locallyCompletedIds.value = new Set(pending)
    }
})

// The parents' view: one card a kid.
const goalsByChild = computed(() => {
    const groups = new Map()
    const add = (goal, done) => {
        const key = Number(goal?.child_id || 0) || String(goal?.child_name || '')
        if (!groups.has(key)) {
            groups.set(key, {
                key,
                child: { id: goal?.child_id, name: goal?.child_name || t('dashboard.familyStart.childFallback') },
                avatar: goal?.child_avatar_url || '',
                rows: [],
                open: 0,
            })
        }
        const group = groups.get(key)
        group.rows.push({ goal, done })
        if (!done) group.open += 1
    }

    visibleGoals.value.forEach(goal => add(goal, false))
    doneRows.value.forEach(goal => add(goal, true))
    // In the family's order, so a card does not jump when a goal gets done.
    return [...groups.values()].sort((left, right) =>
        (Number(left.child.id) || Infinity) - (Number(right.child.id) || Infinity))
})

const kidRewardShown = computed(() => {
    // The kid's saving goal has its own tile next to the goals.
    if (props.isParent) return displayedRewards.value
    return displayedRewards.value.filter(reward => !(props.stats?.savingGoal && reward?.is_saving_goal))
})
</script>



<template>
    <div v-if="showPanel" class="flex flex-col gap-6">
        <section
            v-if="goals.length > 0 || completedToday > 0"
            class="flex flex-col gap-4"
            :aria-label="t('dashboard.today.eyebrow')"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2">
                    <h2 class="v3-h2">
                        {{ firstWinReady ? t('dashboard.today.firstWinTitle') : t('dashboard.today.eyebrow') }}
                    </h2>
                    <span v-if="firstWinReady" class="v3-pill v3-pastel v3-lemon">
                        {{ t('dashboard.today.firstWinEyebrow') }}
                    </span>
                </div>
                <span
                    class="v3-muted v3-num shrink-0 whitespace-nowrap text-base font-semibold"
                    :title="t('dashboard.today.progress')"
                >
                    <span class="sr-only">{{ t('dashboard.today.progress') }}: {{ t('dashboard.today.lead', { completed: completedToday, active: activeCount }) }}</span>
                    <span aria-hidden="true">{{ t('dashboard.v3.countOf', { done: completedToday, total: trackedToday }) }}</span>
                </span>
            </div>

            <p v-if="firstWinReady" class="v3-muted m-0 text-base">
                {{ t('dashboard.today.firstWinLead') }}
            </p>

            <!-- The kid: every goal is a pastel row, and the row is the button. -->
            <div v-if="!isParent && (visibleGoals.length > 0 || doneRows.length > 0)" class="flex flex-col gap-2.5">
                <PastelGoalRow
                    v-for="goal in visibleGoals"
                    :key="goal.id"
                    :title="goal.title"
                    :lemo="goal.target_lemo"
                    :tone="rowTone(goal)"
                    :busy="completingId === Number(goal.id)"
                    :label="`${completingId === Number(goal.id) ? t('dashboard.today.completing') : t('dashboard.today.complete')}: ${goal.title}`"
                    :data-child-id="goal.child_id"
                    @press="completeGoal(goal)"
                >
                    <template v-if="deadlineLabel(goal)">{{ deadlineLabel(goal) }}</template>
                </PastelGoalRow>
                <PastelGoalRow
                    v-for="goal in doneRows"
                    :key="`done-${goal.id}`"
                    :title="goal.title"
                    :lemo="goal.target_lemo"
                    tone="mint"
                    done
                />
            </div>

            <!-- The parents: a card a kid, a tick a goal. -->
            <div v-else-if="isParent && goalsByChild.length > 0" class="flex flex-wrap items-start gap-4">
                <div
                    v-for="group in goalsByChild"
                    :key="group.key"
                    class="v3-card flex min-w-0 flex-col gap-1.5 p-[18px]"
                    style="flex: 1 1 280px"
                    :data-child-id="group.child.id"
                >
                    <div class="flex items-center gap-2.5">
                        <V3Avatar :name="group.child.name" :src="group.avatar" :tone="kidTone(group.child)" :size="36" />
                        <h3 class="v3-h3 min-w-0 flex-1 break-words">{{ group.child.name }}</h3>
                        <span class="v3-muted v3-num shrink-0 text-[15px] font-semibold">
                            {{ t('dashboard.today.childGoals', { count: group.open }, group.open) }}
                        </span>
                    </div>
                    <div class="flex flex-col">
                        <button
                            v-for="row in group.rows"
                            :key="`${row.done ? 'done' : 'open'}-${row.goal.id}`"
                            type="button"
                            class="today-tick"
                            :class="{ 'today-tick--busy': completingId === Number(row.goal.id) }"
                            :disabled="row.done || completingId === Number(row.goal.id)"
                            :aria-label="row.done
                                ? undefined
                                : (completingId === Number(row.goal.id) ? t('dashboard.today.completing') : t('dashboard.today.complete'))"
                            :aria-describedby="row.done ? undefined : `today-goal-${row.goal.id}`"
                            @click="completeGoal(row.goal)"
                        >
                            <PastelCheckbox :state="row.done ? 'on' : ''" size="sm" />
                            <span :id="`today-goal-${row.goal.id}`" class="min-w-0 flex-1 break-words text-base font-semibold leading-tight" :class="{ 'opacity-60': row.done }">
                                {{ row.goal.title }}
                            </span>
                            <span
                                v-if="!row.done && deadlineLabel(row.goal)"
                                class="shrink-0 text-[13px] font-semibold"
                                :class="row.goal.is_overdue ? 'today-overdue' : 'v3-muted'"
                            >
                                {{ deadlineLabel(row.goal) }}
                            </span>
                            <span class="v3-amt v3-num shrink-0 text-[15px]">+{{ row.goal.target_lemo }}<LemoIcon /></span>
                        </button>
                    </div>
                </div>
            </div>

            <div
                v-else-if="completedToday > 0"
                class="v3-tile v3-pastel v3-mint"
                style="flex-direction: row; align-items: center; gap: 14px"
            >
                <PastelCheckbox state="on" size="lg" />
                <div class="min-w-0">
                    <div class="v3-h3">{{ t('dashboard.today.allDoneTitle') }}</div>
                    <p class="v3-small m-0 mt-1">{{ t('dashboard.today.allDoneLead', { count: completedToday }) }}</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-x-4">
                <span class="v3-muted v3-small">
                    {{ hiddenGoalsCount > 0 ? t('dashboard.today.moreGoals', { count: hiddenGoalsCount }, hiddenGoalsCount) : '' }}
                </span>
                <Link :href="goalsHref" class="v3-link">
                    {{ t('dashboard.today.openGoals') }}<PixelIcon name="next" :size="12" />
                </Link>
            </div>
        </section>

        <section v-if="kidRewardShown.length > 0" class="v3-card flex flex-col overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-x-4 px-[18px] pt-3">
                <h3 class="v3-h3">{{ rewardSectionTitle }}</h3>
                <Link :href="awardsHref" class="v3-link">
                    {{ t('dashboard.today.openRewards') }}<PixelIcon name="next" :size="12" />
                </Link>
            </div>

            <div
                v-for="reward in kidRewardShown"
                :key="`${reward.child_id}-${reward.award_id}`"
                class="v3-li v3-li-top"
                :data-reward-child-id="reward.child_id"
            >
                <V3Avatar
                    v-if="reward.child_name"
                    :name="reward.child_name"
                    :src="reward.child_avatar_url || ''"
                    :tone="kidTone({ id: reward.child_id, name: reward.child_name })"
                    :size="36"
                />
                <span v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl v3-pastel v3-berry">
                    <PixelIcon name="gift" :size="18" />
                </span>
                <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="min-w-0 break-words text-base font-semibold leading-tight">
                            <template v-if="reward.child_name && isParent">{{ reward.child_name }}: </template>{{ reward.award_title }}
                        </span>
                        <span class="v3-muted v3-num shrink-0 text-[13px] font-semibold">
                            {{ t('dashboard.today.rewardProgress', { balance: reward.balance, price: reward.price_lemo }) }}
                        </span>
                    </div>
                    <PixelProgress :value="Number(reward.progress) || 0" />
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.today-tick {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    min-height: 44px;
    padding: 6px 0;
    border: 0;
    background: transparent;
    font-family: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}
.today-tick:disabled { cursor: default; }
.today-tick--busy { opacity: 0.6; }
.today-overdue { color: #C2331F; }
:global(html.dark .today-overdue) { color: #FF9F6E; }
</style>
