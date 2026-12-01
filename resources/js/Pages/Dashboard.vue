<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import { Head, Link, usePage, router } from '@inertiajs/vue3'
import { computed, onMounted, onBeforeUnmount, watch, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { playGoalCompleteSound } from '@/utils/useSounds'
import { r, withTab } from '@/utils/dashboardRoutes'

// Composables
import { useDashboardStats } from '@/composables/useDashboardStats'
import { useDashboardFamily } from '@/composables/useDashboardFamily'
import { useDashboardReminders } from '@/composables/useDashboardReminders'
import { useDashboardActivity } from '@/composables/useDashboardActivity'

// Components
import DashboardReminders from '@/Components/Dashboard/DashboardReminders.vue'
import DashboardWeekPulse from '@/Components/Dashboard/DashboardWeekPulse.vue'
import DashboardKidStreak from '@/Components/Dashboard/DashboardKidStreak.vue'
import DashboardKidSaving from '@/Components/Dashboard/DashboardKidSaving.vue'
import DashboardKidBadges from '@/Components/Dashboard/DashboardKidBadges.vue'
import DashboardActivityFeed from '@/Components/Dashboard/DashboardActivityFeed.vue'
import DashboardFamilyPanel from '@/Components/Dashboard/DashboardFamilyPanel.vue'
import DashboardReferralBanner from '@/Components/Dashboard/DashboardReferralBanner.vue'
import DashboardProductMoment from '@/Components/Dashboard/DashboardProductMoment.vue'
import DashboardTodayPanel from '@/Components/Dashboard/DashboardTodayPanel.vue'
import DashboardFamilyStartContinuation from '@/Components/Dashboard/DashboardFamilyStartContinuation.vue'
import StarterPackCard from '@/Components/StarterPackCard.vue'
import WeeklyRankBadge from '@/Components/WeeklyRankBadge.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { provideKidTones } from '@/composables/useKidTones'
import KidUpdatesModal from '@/Components/KidUpdatesModal.vue'
import RejectionReasonModal from '@/Components/RejectionReasonModal.vue'
import { usePremiumState } from '@/composables/usePremiumState'
import { usePersistentDismiss } from '@/composables/usePersistentDismiss'
import { usePromptCooldown } from '@/composables/usePromptCooldown'
import { trackEvent } from '@/utils/analytics'
import { toast } from '@/utils/toast'

const DASHBOARD_GUIDANCE_COOLDOWN_MS = 1000 * 60 * 60 * 12

const { t, locale } = useI18n()
const page = usePage()

// Use composables
const {
    loading,
    isOffline,
    stats,
    currentUser,
    isParent,
    isKid,
    hydrateCachedStats,
    readFamilyBalance,
    fetchDashboardSummary,
    fetchStreakData,
    fetchAchievementBadges,
    startPolling,
    stopPolling,
    setupBalanceListener,
    cleanupBalanceListener,
    setupNetworkStatus,
    cleanupNetworkStatus,
    syncIosWidgetData,
} = useDashboardStats()

const { kids, adults, familyStreaks, fetchFamily, fetchFamilyStreaks } = useDashboardFamily()
const { reminders, buildReminders } = useDashboardReminders()
const { activities, fetchActivityFeed } = useDashboardActivity()
const { effectiveIsPremium } = usePremiumState()
const { dismissed: premiumIdeasDismissed, dismiss: dismissDashboardPremiumUpsells } = usePersistentDismiss('dashboard_active_family_premium')

// v3 look: every kid has a pastel of their own, by place in the family.
const kidTone = provideKidTones(kids)
const myTone = computed(() => (isKid.value ? kidTone(currentUser.value) : 'lemon'))

// "Friday, November 13": the weekday first in every language. Lithuanian
// would otherwise put the month first and add "d." after the day.
const todayLabel = computed(() => {
    const language = String(locale.value).split('-')[0]
    const code = { lt: 'lt-LT', en: 'en-US', de: 'de-DE' }[language] ?? 'en-US'
    const now = new Date()
    try {
        if (language !== 'lt') {
            return new Intl.DateTimeFormat(code, { weekday: 'long', month: 'long', day: 'numeric' }).format(now)
        }

        const weekday = new Intl.DateTimeFormat(code, { weekday: 'long' }).format(now)
        const parts = new Intl.DateTimeFormat(code, { month: 'long', day: 'numeric' }).formatToParts(now)
        const month = parts.find((part) => part.type === 'month')?.value ?? ''
        const day = parts.find((part) => part.type === 'day')?.value ?? ''
        return `${weekday}, ${month} ${day}`.trim()
    } catch {
        return ''
    }
})

// The kid's display shows Lemo; a goal done shows "+N" for a moment.
const ledShow = ref('lemo')
let ledTimer = null

function onGoalCompleted({ lemo } = {}) {
    if (!isKid.value || !(Number(lemo) > 0)) return
    clearTimeout(ledTimer)
    ledShow.value = `+${Number(lemo)}`
    ledTimer = setTimeout(() => {
        ledShow.value = 'lemo'
    }, 1800)
}

const kidLead = computed(() => {
    const parts = []
    const open = Number(stats.value?.goalsOpen ?? NaN)
    const done = Number(stats.value?.goalsDoneToday ?? NaN)
    if (Number.isFinite(open) && Number.isFinite(done)) {
        parts.push(t('dashboard.today.lead', { completed: done, active: open }))
    }

    const saving = stats.value?.savingGoal
    if (saving) {
        parts.push(saving.can_redeem
            ? t('stats.kid.savingReady')
            : t('stats.kid.savingRemaining', { count: saving.remaining_lemo }))
    }
    return parts.join(' ')
})

// Computed values
const family = computed(() => page.props?.auth?.family ?? null)
const familyStartContinuation = computed(() => page.props?.familyStartContinuation ?? null)
const hasFamilyStartContinuation = computed(() => Boolean(familyStartContinuation.value))
const userName = computed(() => currentUser.value?.name ?? 'Sveikas(-a)')
const dashboardGlobalWeeklyRank = computed(() => stats.value?.globalWeeklyRank ?? currentUser.value?.global_weekly_rank ?? null)
const isPremium = computed(() => effectiveIsPremium.value)
const hasStructuralDashboardReminder = computed(() =>
    reminders.value.some((reminder) => ['reminders.noKids', 'reminders.noPrimary'].includes(reminder?.key))
)

const goalsActiveHref = computed(() => withTab(isParent.value ? r('goals.parent') : r('goals.kid'), 'active'))
const goalsCompletedHref = computed(() => withTab(isParent.value ? r('goals.parent') : r('goals.kid'), 'completed'))
const awardsActiveHref = computed(() => isParent.value
    ? withTab(r('awards.parent'), 'active')
    : r('awards.index')
)
const goalsPendingHref = computed(() => {
    let href = withTab(r('goals.parent'), 'pending')
    const goalId = Number(stats.value?.pendingGoalPreview?.id || 0)
    if (goalId > 0) {
        const joiner = href.includes('?') ? '&' : '?'
        href = `${href}${joiner}goal=${goalId}`
    }
    return href
})
const awardsPendingHref = computed(() => withTab(r('awards.parent'), 'pending'))
const awardsSuggestedHref = computed(() => withTab(r('awards.parent'), 'suggestions'))
const pendingGoalPreview = computed(() => stats.value?.pendingGoalPreview ?? null)
const pendingGoalPreviews = computed(() => {
    const previews = Array.isArray(stats.value?.pendingGoalPreviews)
        ? stats.value.pendingGoalPreviews
        : []

    return previews.map((preview) => {
        let href = goalsPendingHref.value
        const previewId = Number(preview?.id || 0)

        if (previewId > 0) {
            const joiner = href.includes('?') ? '&' : '?'
            href = `${href}${joiner}goal=${previewId}`
        }

        return {
            ...preview,
            href,
        }
    })
})
const pendingRedemptionPreview = computed(() => stats.value?.pendingRedemptionPreview ?? null)
const pendingAwardApprovalPreview = computed(() => stats.value?.pendingAwardApprovalPreview ?? null)
const pendingAwardApprovalPreviews = computed(() => {
    const previews = Array.isArray(stats.value?.pendingAwardApprovalPreviews)
        ? stats.value.pendingAwardApprovalPreviews
        : []

    return previews.map((preview) => {
        const isSuggestion = preview?.kind === 'suggestion'
        let href = isSuggestion ? awardsSuggestedHref.value : awardsPendingHref.value
        const previewId = Number(preview?.id || 0)

        if (previewId > 0) {
            const joiner = href.includes('?') ? '&' : '?'
            href = `${href}${joiner}${isSuggestion ? 'suggestion' : 'redemption'}=${previewId}`
        }

        return {
            ...preview,
            href,
        }
    })
})
const hasDashboardApprovalCards = computed(() => pendingGoalPreviews.value.length > 0 || pendingAwardApprovalPreviews.value.length > 0)
const quickApprovalBusy = ref({
    goalId: null,
    awardId: null,
    awardRejectId: null,
})
const quickApprovalMessage = ref({
    goal: '',
    goalId: null,
    award: '',
    awardId: null,
})
const rejectionTarget = ref(null)
const praisingGoalId = ref(null)
const kidUpdatesOpen = ref(false)
const kidUpdateEvents = ref([])

const KID_UPDATE_TYPES = new Set([
    'goal_approved',
    'goal_praised',
    'award_approved',
    'award_delivered',
    'award_rejected',
    'award_suggestion_approved',
    'award_suggestion_rejected',
])
const KID_UPDATE_MAX_AGE_MS = 1000 * 60 * 60 * 24 * 14

function kidUpdateStorageKey(event) {
    const userId = Number(currentUser.value?.id || 0)
    const eventId = event?.id || `${event?.type || 'event'}:${event?.timestamp || ''}`
    return `hml_seen_kid_update:${userId}:${eventId}`
}

function isKidUpdateForCurrentUser(event) {
    if (!KID_UPDATE_TYPES.has(String(event?.type || ''))) return false

    const userId = Number(currentUser.value?.id || 0)
    if (!userId) return false

    if (['goal_approved', 'goal_praised'].includes(event.type)) {
        return Number(event?.data?.kid_id || 0) === userId
    }

    return Number(event?.user?.id || 0) === userId
}

function hasSeenKidUpdate(event) {
    try {
        return window.localStorage.getItem(kidUpdateStorageKey(event)) === '1'
    } catch {
        return false
    }
}

function evaluateKidUpdates() {
    if (!isKid.value || typeof window === 'undefined' || kidUpdatesOpen.value) return

    const cutoff = Date.now() - KID_UPDATE_MAX_AGE_MS
    const unseen = activities.value.filter((event) => {
        const occurredAt = new Date(event?.timestamp || 0).getTime()
        return isKidUpdateForCurrentUser(event)
            && Number.isFinite(occurredAt)
            && occurredAt >= cutoff
            && !hasSeenKidUpdate(event)
    })

    if (!unseen.length) return

    kidUpdateEvents.value = unseen
    kidUpdatesOpen.value = true
}

function markKidUpdatesSeen() {
    for (const event of kidUpdateEvents.value) {
        try {
            window.localStorage.setItem(kidUpdateStorageKey(event), '1')
        } catch {}
    }
}

function closeKidUpdates() {
    markKidUpdatesSeen()
    kidUpdatesOpen.value = false
    kidUpdateEvents.value = []
}

function navigateKidUpdate(href) {
    markKidUpdatesSeen()
    kidUpdatesOpen.value = false
    kidUpdateEvents.value = []
    go(href)
}

const referralLink = computed(() => {
    if (!family.value?.referral_code) return ''
    return `${page.props?.baseUrl ?? ''}/register?ref=${family.value.referral_code}`
})
const referralMilestoneReached = computed(() => {
    if (Number(stats.value?.awardsRedeemed ?? 0) > 0) return true

    return Object.values(familyStreaks.value ?? {}).some(
        streak => Number(streak?.current_streak ?? 0) >= 7,
    )
})

const dashboardPremiumUpsells = computed(() => {
    if (!isParent.value || isPremium.value) return []

    return [
        {
            key: 'automation',
            title: t('dashboard.premium.automationTitle'),
            body: t('dashboard.premium.automationBody'),
            href: '/premium?entry=dashboard_active_family&feature=scheduled_goals',
            cta: t('dashboard.premium.automationCta'),
        },
        {
            key: 'motivation',
            title: t('dashboard.premium.motivationTitle'),
            body: t('dashboard.premium.motivationBody'),
            href: '/premium?entry=dashboard_active_family&feature=motivation',
            cta: t('dashboard.premium.motivationCta'),
        },
        {
            key: 'insights',
            title: t('dashboard.premium.insightsTitle'),
            body: t('dashboard.premium.insightsBody'),
            href: '/premium?entry=dashboard_active_family&feature=insights',
            cta: t('dashboard.premium.insightsCta'),
        },
    ]
})
const premiumUpsellDisplayedThisVisit = ref(false)
const dashboardPremiumUpsellsEligible = computed(() => {
    const pendingWork = Number(stats.value?.pendingApprovals ?? 0) + Number(stats.value?.pendingAwardApprovals ?? 0)
    return (Boolean(stats.value?.premiumUpsell?.eligible) || premiumUpsellDisplayedThisVisit.value)
        && dashboardPremiumUpsells.value.length > 0
        && !premiumIdeasDismissed.value
        && pendingWork === 0
})
const dashboardStarterPacks = computed(() => {
    if (!isParent.value) return []

    return Array.isArray(stats.value?.starterPacks)
        ? stats.value.starterPacks
        : []
})
const dashboardWeeklyInsight = computed(() => {
    const insight = stats.value?.weeklyInsight
    if (!isParent.value || !insight?.type || !insight?.href) return null

    const cta = t(`dashboard.weeklyInsight.cta.${insight.cta_type || 'create_easy_goal'}`)

    if (insight.type === 'approval_bottleneck') {
        return {
            ...insight,
            badge: t('dashboard.weeklyInsight.badge'),
            status: t('dashboard.weeklyInsight.status.attention'),
            title: t('dashboard.weeklyInsight.approvalBottleneckTitle'),
            body: t('dashboard.weeklyInsight.approvalBottleneckBody', {
                count: insight.pending_total || 0,
            }),
            why: t('dashboard.weeklyInsight.approvalBottleneckWhy'),
            cta,
        }
    }

    if (insight.type === 'reward_gap') {
        return {
            ...insight,
            badge: t('dashboard.weeklyInsight.badge'),
            status: t('dashboard.weeklyInsight.status.rewardGap'),
            title: t('dashboard.weeklyInsight.rewardGapTitle'),
            body: t('dashboard.weeklyInsight.rewardGapBody', {
                goals: insight.goals_completed || 0,
                rewards: insight.rewards_redeemed || 0,
            }),
            why: t('dashboard.weeklyInsight.rewardGapWhy'),
            cta,
        }
    }

    if (insight.type === 'low_momentum') {
        return {
            ...insight,
            badge: t('dashboard.weeklyInsight.badge'),
            status: t('dashboard.weeklyInsight.status.reset'),
            title: t('dashboard.weeklyInsight.lowMomentumTitle'),
            body: t('dashboard.weeklyInsight.lowMomentumBody'),
            why: t('dashboard.weeklyInsight.lowMomentumWhy'),
            cta,
        }
    }

    if (insight.type === 'first_win_ready') {
        return {
            ...insight,
            badge: t('dashboard.weeklyInsight.badge'),
            status: t('dashboard.weeklyInsight.status.momentum'),
            title: t('dashboard.weeklyInsight.firstWinReadyTitle'),
            body: t('dashboard.weeklyInsight.firstWinReadyBody', {
                goals: insight.goals_completed || 0,
            }),
            why: t('dashboard.weeklyInsight.firstWinReadyWhy'),
            cta,
        }
    }

    return null
})
const dashboardNextBestAction = computed(() => {
    const action = stats.value?.nextBestAction
    if (!action?.type || !action?.href) return null

    if (!isParent.value) return null

    if (action.type === 'create_easy_goal') {
        return {
            ...action,
            badge: t('dashboard.nextAction.badge'),
            status: t('dashboard.nextAction.status.firstWinReached'),
            title: t('dashboard.nextAction.title'),
            body: action.reason === 'low_active_goals_after_first_win'
                ? t('dashboard.nextAction.createEasyGoalWhy')
                : t('dashboard.nextAction.createEasyGoalBody'),
            cta: t('dashboard.nextAction.createEasyGoalCta'),
        }
    }

    if (action.type === 'create_small_reward') {
        return {
            ...action,
            badge: t('dashboard.nextAction.badge'),
            status: t('dashboard.nextAction.status.momentumBuilding'),
            title: t('dashboard.nextAction.title'),
            body: action.reason === 'low_reward_variety_after_first_win'
                ? t('dashboard.nextAction.createSmallRewardWhy')
                : t('dashboard.nextAction.createSmallRewardBody'),
            cta: t('dashboard.nextAction.createSmallRewardCta'),
        }
    }

    return null
})
const dashboardWeeklyInsightCooldownKey = computed(() => {
    const insight = dashboardWeeklyInsight.value
    return insight?.type ? `dashboard_weekly_insight:${insight.type}` : 'dashboard_weekly_insight:none'
})
const { allowedToShow: dashboardWeeklyInsightPromptAllowed, evaluatePromptDisplay: evaluateDashboardWeeklyInsightPrompt } = usePromptCooldown(
    dashboardWeeklyInsightCooldownKey,
    DASHBOARD_GUIDANCE_COOLDOWN_MS,
)
const showDashboardWeeklyInsight = computed(() => {
    if (!dashboardWeeklyInsight.value || !dashboardWeeklyInsightPromptAllowed.value) {
        return false
    }

    if (hasStructuralDashboardReminder.value) {
        return false
    }

    if (dashboardWeeklyInsight.value.type === 'approval_bottleneck' && hasDashboardApprovalCards.value) {
        return false
    }

    return true
})

const dashboardNextBestActionCooldownKey = computed(() => {
    const action = dashboardNextBestAction.value
    return action?.type ? `dashboard_next_best_action:${action.type}` : 'dashboard_next_best_action:none'
})
const { allowedToShow: dashboardNextBestActionPromptAllowed, evaluatePromptDisplay: evaluateDashboardNextBestActionPrompt } = usePromptCooldown(
    dashboardNextBestActionCooldownKey,
    DASHBOARD_GUIDANCE_COOLDOWN_MS,
)
const dashboardNextBestActionEligible = computed(() => Boolean(dashboardNextBestAction.value) && !showDashboardWeeklyInsight.value)
const showDashboardNextBestAction = computed(() => {
    if (!dashboardNextBestActionEligible.value) {
        return false
    }

    if (hasStructuralDashboardReminder.value) {
        return false
    }

    return dashboardNextBestActionPromptAllowed.value
})
const showDashboardStarterPacks = computed(() =>
    dashboardStarterPacks.value.length > 0
    && !hasStructuralDashboardReminder.value
    && !hasDashboardApprovalCards.value
    && !showDashboardWeeklyInsight.value
    && !showDashboardNextBestAction.value
)
const displayedProductMoment = ref(null)
const productMomentDismissed = ref(false)
const dashboardProductMoment = computed(() => {
    const freshMoment = stats.value?.productMoment
    return freshMoment && typeof freshMoment === 'object'
        ? freshMoment
        : displayedProductMoment.value
})
const showDashboardProductMoment = computed(() =>
    Boolean(dashboardProductMoment.value)
    && !productMomentDismissed.value
    && !hasStructuralDashboardReminder.value
    && !hasDashboardApprovalCards.value
    && !showDashboardWeeklyInsight.value
    && !showDashboardNextBestAction.value
    && !showDashboardStarterPacks.value
)
const showDashboardPremiumUpsells = computed(() => {
    if (!dashboardPremiumUpsellsEligible.value) {
        return false
    }

    return !hasStructuralDashboardReminder.value
        && !showDashboardWeeklyInsight.value
        && !showDashboardNextBestAction.value
        && !showDashboardStarterPacks.value
        && !showDashboardProductMoment.value
})
const premiumUpsellViewTracked = ref(false)
const productMomentViewTracked = ref(false)

function dismissDashboardProductMoment() {
    const moment = dashboardProductMoment.value
    productMomentDismissed.value = true
    trackEvent('product_moment_dismissed', {
        type: moment?.type,
        subject: moment?.subject_key,
    })
}

function trackDashboardProductMomentClick() {
    const moment = dashboardProductMoment.value
    trackEvent('product_moment_clicked', {
        type: moment?.type,
        subject: moment?.subject_key,
    })
}

function dismissDashboardPremiumPrompt() {
    trackEvent('premium_upsell_dismissed', { entry: 'dashboard_active_family' })
    dismissDashboardPremiumUpsells()
}

function trackPremiumUpsellClick(feature = 'overview') {
    trackEvent('premium_upsell_clicked', {
        entry: 'dashboard_active_family',
        feature,
    })
}

// Update counts from family data
function updateCounts() {
    stats.value.kidsCount = kids.value.length
    stats.value.adultsCount = adults.value.length
}

// Sound alert tracking
const lastPendingTotal = ref(null)

watch([() => stats.value.pendingApprovals, () => stats.value.pendingAwardApprovals], () => {
    if (!loading.value) {
        buildReminders({
            stats: stats.value,
            kids: kids.value,
            adults: adults.value,
            isParent: isParent.value,
            isKid: isKid.value,
        })
    }

    if (!isParent.value || loading.value) return
    const total = (stats.value.pendingApprovals || 0) + (stats.value.pendingAwardApprovals || 0)
    if (lastPendingTotal.value === null) {
        lastPendingTotal.value = total
        return
    }
    if (total > lastPendingTotal.value) {
        playGoalCompleteSound()
    }
    lastPendingTotal.value = total
})

watch(showDashboardPremiumUpsells, (visible) => {
    if (!visible || premiumUpsellViewTracked.value) return
    premiumUpsellViewTracked.value = true
    premiumUpsellDisplayedThisVisit.value = true
    trackEvent('premium_upsell_viewed', { entry: 'dashboard_active_family' })
    axios.post('/dashboard/premium-offer/shown').catch(() => {})
}, { immediate: true })

watch(showDashboardProductMoment, (visible) => {
    const moment = dashboardProductMoment.value
    if (!visible || !moment || productMomentViewTracked.value) return

    displayedProductMoment.value = moment
    productMomentViewTracked.value = true
    trackEvent('product_moment_viewed', {
        type: moment.type,
        subject: moment.subject_key,
    })
    axios.post('/dashboard/product-moments/shown', {
        type: moment.type,
        subject_key: moment.subject_key,
    }).catch(() => {})
}, { immediate: true })

watch(dashboardWeeklyInsight, (insight) => {
    evaluateDashboardWeeklyInsightPrompt(Boolean(insight))
}, { immediate: true })

watch(dashboardNextBestActionEligible, (eligible) => {
    if (isKid.value) {
        return
    }

    evaluateDashboardNextBestActionPrompt(eligible)
}, { immediate: true })

watch(
    [() => activities.value, () => currentUser.value?.id],
    evaluateKidUpdates,
    { deep: true },
)

// The kid's balance stands on this page now (it used to be in the header), so
// it follows the shared balance prop that a goal done reloads.
watch(() => page.props?.balance, () => readFamilyBalance())

// Navigation handler
function go(href) {
    if (href) router.visit(href)
}

async function ensureCsrf() {
    try {
        await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
    } catch {}
}

function resolveApiErrorMessage(error, fallback) {
    const message = error?.response?.data?.message
    return typeof message === 'string' && message ? message : fallback
}

async function refreshTodayData() {
    const requests = [
        fetchDashboardSummary({ forceFullRefresh: true }),
        fetchFamilyStreaks(),
        // The kids' tiles show their Lemo, which a goal done has just changed.
        fetchFamily(),
    ]

    if (isKid.value) {
        requests.push(fetchStreakData())
    }

    await Promise.all(requests)
}

async function approveNextGoal(previewPayload) {
    const preview = previewPayload && typeof previewPayload === 'object'
        ? previewPayload
        : pendingGoalPreview.value
    const goalId = Number(preview?.id || 0)

    if (!goalId || quickApprovalBusy.value.goalId) {
        return
    }

    quickApprovalBusy.value.goalId = goalId
    quickApprovalMessage.value.goal = ''
    quickApprovalMessage.value.goalId = goalId

    try {
        await ensureCsrf()
        await axios.post(`/goals/${goalId}/approve-web`, {}, { withCredentials: true })
        quickApprovalMessage.value.goal = t('dashboard.quickApprovals.goalApproved', 'Goal approved.')
        await Promise.all([
            fetchDashboardSummary({ forceFullRefresh: true }),
            fetchActivityFeed(),
        ])
    } catch (error) {
        quickApprovalMessage.value.goal = resolveApiErrorMessage(
            error,
            t('dashboard.quickApprovals.goalApproveError', 'Could not approve goal.'),
        )
    } finally {
        quickApprovalBusy.value.goalId = null
    }
}

async function approveNextAward(previewPayload) {
    const preview = previewPayload && typeof previewPayload === 'object'
        ? previewPayload
        : pendingAwardApprovalPreview.value
    const previewId = Number(preview?.id || 0)

    if (!previewId || quickApprovalBusy.value.awardId || quickApprovalBusy.value.awardRejectId) {
        return
    }

    quickApprovalBusy.value.awardId = previewId
    quickApprovalMessage.value.award = ''
    quickApprovalMessage.value.awardId = previewId

    try {
        await ensureCsrf()
        if (preview?.kind === 'suggestion') {
            await axios.post(`/awards/suggestions/${previewId}/approve-web`, {}, { withCredentials: true })
            quickApprovalMessage.value.award = t('dashboard.quickApprovals.suggestionApproved', 'Suggestion approved.')
        } else {
            await axios.post(`/awards/redemptions/${previewId}/approve-web`, {}, { withCredentials: true })
            quickApprovalMessage.value.award = t('dashboard.quickApprovals.awardApproved', 'Award approved.')
        }
        await Promise.all([
            fetchDashboardSummary({ forceFullRefresh: true }),
            fetchActivityFeed(),
        ])
    } catch (error) {
        quickApprovalMessage.value.award = resolveApiErrorMessage(
            error,
            preview?.kind === 'suggestion'
                ? t('dashboard.quickApprovals.suggestionApproveError', 'Could not approve suggestion.')
                : t('dashboard.quickApprovals.awardApproveError', 'Could not approve award.'),
        )
    } finally {
        quickApprovalBusy.value.awardId = null
    }
}

function rejectNextAward(previewPayload) {
    const preview = previewPayload && typeof previewPayload === 'object'
        ? previewPayload
        : pendingAwardApprovalPreview.value

    if (!preview?.id) return
    rejectionTarget.value = preview
}

function closeRejectionModal() {
    if (quickApprovalBusy.value.awardRejectId) return
    rejectionTarget.value = null
}

async function confirmRejectNextAward(reasonPayload) {
    const previewPayload = rejectionTarget.value
    const preview = previewPayload && typeof previewPayload === 'object'
        ? previewPayload
        : pendingAwardApprovalPreview.value
    const previewId = Number(preview?.id || 0)

    if (!previewId || quickApprovalBusy.value.awardId || quickApprovalBusy.value.awardRejectId) {
        return
    }

    quickApprovalBusy.value.awardRejectId = previewId
    quickApprovalMessage.value.award = ''
    quickApprovalMessage.value.awardId = previewId

    try {
        await ensureCsrf()
        if (preview?.kind === 'suggestion') {
            await axios.post(`/awards/suggestions/${previewId}/reject-web`, reasonPayload, { withCredentials: true })
            quickApprovalMessage.value.award = t('dashboard.quickApprovals.suggestionRejected', 'Suggestion rejected.')
        } else {
            await axios.post(`/awards/redemptions/${previewId}/reject-web`, reasonPayload, { withCredentials: true })
            quickApprovalMessage.value.award = t('dashboard.quickApprovals.awardRejected', 'Award rejected.')
        }
        rejectionTarget.value = null
        await Promise.all([
            fetchDashboardSummary({ forceFullRefresh: true }),
            fetchActivityFeed(),
        ])
    } catch (error) {
        quickApprovalMessage.value.award = resolveApiErrorMessage(
            error,
            preview?.kind === 'suggestion'
                ? t('dashboard.quickApprovals.suggestionRejectError', 'Could not reject suggestion.')
                : t('dashboard.quickApprovals.awardRejectError', 'Could not reject award.'),
        )
    } finally {
        quickApprovalBusy.value.awardRejectId = null
    }
}

async function praiseGoal(activity) {
    const goalId = Number(activity?.data?.goal_id || 0)
    if (!goalId || praisingGoalId.value) return false

    praisingGoalId.value = goalId

    try {
        await ensureCsrf()
        await axios.post(`/goals/${goalId}/praise-web`, {}, { withCredentials: true })
        activity.data.praised_by_viewer = true
        toast(t('activity.praised'))
        await fetchActivityFeed()
        return true
    } catch (error) {
        toast(resolveApiErrorMessage(error, t('activity.praiseError')), 'error')
        return false
    } finally {
        praisingGoalId.value = null
    }
}

async function praiseDashboardProductMoment() {
    const moment = dashboardProductMoment.value
    const praised = await praiseGoal({
        data: {
            goal_id: moment?.goal_id,
            praised_by_viewer: false,
        },
    })

    if (praised) {
        trackDashboardProductMomentClick()
        productMomentDismissed.value = true
    }
}

const installingStarterPackId = ref(null)

function installStarterPack(packId) {
    if (!packId || installingStarterPackId.value) {
        return
    }

    installingStarterPackId.value = packId

    router.post(`/starter-packs/${packId}/install`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            trackEvent('starter_pack_installed', {
                source: 'dashboard',
                pack: packId,
            })
            router.visit(`${window.location.pathname}${window.location.search}`, {
                replace: true,
                preserveScroll: true,
                preserveState: false,
            })
        },
        onFinish: () => {
            installingStarterPackId.value = null
        },
    })
}

// GA4 login event
const justLoggedIn = computed(() => page.props?.justLoggedIn)

// Lifecycle
onMounted(async () => {
    if (justLoggedIn.value) {
        trackEvent('login', {
            method: justLoggedIn.value, // 'email' or 'google'
        }, { serverFallback: false })
    }

    if (hasFamilyStartContinuation.value) {
        loading.value = false
        window.notifyNative?.('dashboard-loaded')
        return
    }

    readFamilyBalance()
    setupBalanceListener()
    setupNetworkStatus()
    const hasCachedStats = hydrateCachedStats()
    if (hasCachedStats) {
        loading.value = false
    }

    // Fetch critical data in parallel
    await Promise.all([
        ...(page.props?.dashboardSummary ? [] : [fetchDashboardSummary()]),
        fetchFamily(),
        fetchStreakData(),
    ])
    syncIosWidgetData()

    updateCounts()

    // Build reminders and show UI immediately
    buildReminders({
        stats: stats.value,
        kids: kids.value,
        adults: adults.value,
        isParent: isParent.value,
        isKid: isKid.value,
    })
    loading.value = false
    window.notifyNative?.('dashboard-loaded')

    // Force WebKit repaint after switch
    requestAnimationFrame(() => {
        const el = document.body
        el.style.webkitTransform = 'translateZ(0)'
        void el.offsetHeight
        el.style.webkitTransform = ''
    })

    // Defer non-critical data
    setTimeout(() => {
        Promise.all([
            fetchFamilyStreaks(),
            fetchActivityFeed(),
            fetchAchievementBadges(),
        ])
    }, 50)

    startPolling(fetchActivityFeed)
})

onBeforeUnmount(() => {
    clearTimeout(ledTimer)
    cleanupBalanceListener()
    cleanupNetworkStatus()
    stopPolling()
})
</script>

<template>
    <Head :title="t('nav.home')" />

    <AppLayout look="v3" :user-tone="myTone">
        <div class="v3 mx-auto flex w-full max-w-[1200px] flex-col gap-8 pb-10 sm:pt-2">
            <DashboardFamilyStartContinuation
                v-if="hasFamilyStartContinuation"
                :continuation="familyStartContinuation"
            />

            <template v-else>
            <div v-if="isOffline" class="v3-card v3-small px-4 py-3" style="border-radius: 18px" role="status">
                {{ t('app.offlineUsingCache', 'You are offline. Showing the latest saved data.') }}
            </div>

            <!-- The kid: the balance on their own pastel, next to the LED display. -->
            <section
                v-if="isKid"
                class="v3-hero v3-pastel flex flex-wrap items-center gap-x-8 gap-y-5"
                :class="`v3-${myTone}`"
                :aria-label="t('dashboard.v3.greeting', { name: userName })"
            >
                <LedDisplay :show="ledShow" size="clamp(112px, 22vw, 168px)" />
                <div class="flex min-w-0 flex-col gap-3" style="flex: 1 1 320px">
                    <span class="v3-eyebrow">{{ todayLabel }}</span>
                    <h1 class="v3-h1 flex flex-wrap items-center gap-x-3 gap-y-2">
                        <span class="min-w-0 break-words">{{ t('dashboard.v3.greeting', { name: userName }) }}</span>
                        <WeeklyRankBadge
                            :ranking="dashboardGlobalWeeklyRank"
                            size="md"
                            align="left"
                            look="v3"
                        />
                    </h1>
                    <p v-if="kidLead" class="m-0 text-[19px] leading-snug" style="max-width: 26em">{{ kidLead }}</p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <span class="v3-num hero-balance">{{ Number(stats.familyBalance || 0) }}</span>
                    <span class="flex items-center gap-1.5 text-lg font-bold"><LemoIcon />Lemo</span>
                </div>
            </section>

            <!-- The parents: calm. A date, a greeting and the one thing they start here. -->
            <div v-else class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex min-w-0 flex-col gap-2.5">
                    <span class="v3-eyebrow">{{ todayLabel }}</span>
                    <h1 class="v3-h1 break-words">{{ t('dashboard.v3.greeting', { name: userName }) }}</h1>
                </div>
                <Link v-if="isParent" href="/family-goals?create=1" class="v3-btn v3-btn-ink">
                    <PixelIcon name="plus" :size="14" />{{ t('goals.parent.newGoal') }}
                </Link>
            </div>

            <section
                v-if="showDashboardStarterPacks"
                class="v3-block v3-pastel v3-lilac flex flex-col gap-4"
            >
                <div class="flex max-w-2xl flex-col items-start gap-2">
                    <span class="v3-pill v3-pill-card">{{ t('starterPacks.sectionTitle') }}</span>
                    <h2 class="v3-h2 mt-1">{{ t('starterPacks.dashboardTitle') }}</h2>
                    <p class="m-0 text-base">{{ t('starterPacks.dashboardLead') }}</p>
                </div>

                <div class="grid gap-3 lg:grid-cols-3">
                    <StarterPackCard
                        v-for="pack in dashboardStarterPacks"
                        :key="pack.id"
                        :pack="pack"
                        tone="v3"
                        :busy="installingStarterPackId === pack.id"
                        @install="installStarterPack"
                    />
                </div>
            </section>

            <section
                v-if="showDashboardPremiumUpsells"
                class="v3-card flex flex-col gap-5"
                style="border-radius: 32px; padding: 24px"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex max-w-2xl flex-col items-start gap-2">
                        <span class="v3-pill v3-pastel v3-lemon">{{ t('dashboard.premium.activeFamilyBadge') }}</span>
                        <h2 class="v3-h2 mt-1">{{ t('dashboard.premium.activeFamilyTitle') }}</h2>
                        <p class="v3-muted m-0 text-base">{{ t('dashboard.premium.activeFamilyLead') }}</p>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-round shrink-0"
                        :aria-label="t('dashboard.premium.dismiss')"
                        :title="t('dashboard.premium.dismiss')"
                        @click="dismissDashboardPremiumPrompt"
                    >
                        <PixelIcon name="close" :size="14" />
                    </button>
                </div>

                <div class="grid gap-3 lg:grid-cols-3">
                    <a
                        v-for="card in dashboardPremiumUpsells"
                        :key="card.key"
                        :href="card.href"
                        class="premium-card"
                        @click="trackPremiumUpsellClick(card.key)"
                    >
                        <span class="v3-label">{{ card.title }}</span>
                        <span class="v3-muted text-[15px]">{{ card.body }}</span>
                        <span class="v3-small mt-auto flex items-center gap-1.5 pt-1" style="font-weight: 700">
                            {{ card.cta }}<PixelIcon name="next" :size="12" />
                        </span>
                    </a>
                </div>

                <a
                    href="/premium?entry=dashboard_active_family"
                    class="v3-btn v3-btn-ink self-start"
                    @click="trackPremiumUpsellClick()"
                >
                    {{ t('dashboard.premium.activeFamilyCta') }}
                </a>
            </section>

            <DashboardProductMoment
                v-if="showDashboardProductMoment"
                :moment="dashboardProductMoment"
                :is-parent="isParent"
                :busy="praisingGoalId === Number(dashboardProductMoment?.goal_id || 0)"
                @dismiss="dismissDashboardProductMoment"
                @praise="praiseDashboardProductMoment"
                @cta="trackDashboardProductMomentClick"
            />

            <div class="dash-cols">
                <!-- Main: what needs doing today. -->
                <div class="dash-main">
                    <DashboardReminders
                        class="dash-first"
                        :is-parent="isParent"
                        :reminders="reminders"
                        :pending-goal-count="Number(stats.pendingApprovals || 0)"
                        :pending-goal-preview="pendingGoalPreview"
                        :pending-goal-previews="pendingGoalPreviews"
                        :pending-award-count="Number(stats.pendingAwardApprovals || 0)"
                        :pending-redemption-count="Number(stats.pendingRedemptions || 0)"
                        :pending-award-preview="pendingAwardApprovalPreview"
                        :pending-award-previews="pendingAwardApprovalPreviews"
                        :goals-pending-href="goalsPendingHref?.value ?? goalsPendingHref"
                        :awards-pending-href="awardsPendingHref?.value ?? awardsPendingHref"
                        :awards-suggested-href="awardsSuggestedHref?.value ?? awardsSuggestedHref"
                        :goal-approving-id="quickApprovalBusy.goalId"
                        :award-approving-id="quickApprovalBusy.awardId"
                        :award-rejecting-id="quickApprovalBusy.awardRejectId"
                        :goal-message="quickApprovalMessage.goal"
                        :goal-message-id="quickApprovalMessage.goalId"
                        :award-message="quickApprovalMessage.award"
                        :award-message-id="quickApprovalMessage.awardId"
                        @navigate="go"
                        @approve-goal="approveNextGoal"
                        @approve-award="approveNextAward"
                        @reject-award="rejectNextAward"
                    />

                    <DashboardTodayPanel
                        class="dash-first"
                        :stats="stats"
                        :is-parent="isParent"
                        :goals-href="goalsActiveHref"
                        :awards-href="awardsActiveHref"
                        @refresh="refreshTodayData"
                        @completed="onGoalCompleted"
                    />

                    <section
                        v-if="showDashboardWeeklyInsight"
                        class="v3-block v3-pastel v3-sky flex flex-wrap items-end justify-between gap-4"
                    >
                        <div class="flex min-w-0 flex-col items-start gap-2" style="flex: 1 1 320px">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="v3-pill v3-pill-card">{{ dashboardWeeklyInsight.badge }}</span>
                                <span class="v3-pill guidance-status">{{ dashboardWeeklyInsight.status }}</span>
                            </div>
                            <h2 class="v3-h3 mt-1">{{ dashboardWeeklyInsight.title }}</h2>
                            <p class="m-0 text-[15px]">{{ dashboardWeeklyInsight.body }}</p>
                            <p class="m-0 text-[15px] font-bold">{{ dashboardWeeklyInsight.why }}</p>
                        </div>
                        <a :href="dashboardWeeklyInsight.href" class="v3-btn v3-btn-ink v3-btn-wrap">
                            {{ dashboardWeeklyInsight.cta }}
                        </a>
                    </section>

                    <section
                        v-if="showDashboardNextBestAction"
                        class="v3-block v3-pastel v3-mint flex flex-wrap items-end justify-between gap-4"
                    >
                        <div class="flex min-w-0 flex-col items-start gap-2" style="flex: 1 1 320px">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="v3-pill v3-pill-card">{{ dashboardNextBestAction.badge }}</span>
                                <span class="v3-pill guidance-status">{{ dashboardNextBestAction.status }}</span>
                            </div>
                            <h2 class="v3-h3 mt-1">{{ dashboardNextBestAction.title }}</h2>
                            <p class="m-0 text-[15px]">{{ dashboardNextBestAction.body }}</p>
                        </div>
                        <a :href="dashboardNextBestAction.href" class="v3-btn v3-btn-ink v3-btn-wrap">
                            {{ dashboardNextBestAction.cta }}
                        </a>
                    </section>

                    <DashboardWeekPulse
                        :loading="loading"
                        :stats="stats"
                        :is-kid="isKid"
                        :goals-active-href="goalsActiveHref?.value ?? goalsActiveHref"
                        :goals-completed-href="goalsCompletedHref?.value ?? goalsCompletedHref"
                        :awards-active-href="awardsActiveHref?.value ?? awardsActiveHref"
                    />

                    <DashboardKidBadges v-if="isKid" :loading="loading" :stats="stats" />
                </div>

                <!-- Aside: the people, and what they have been up to. -->
                <aside class="dash-aside">
                    <template v-if="isKid">
                        <DashboardKidStreak
                            class="dash-second"
                            :loading="loading"
                            :stats="stats"
                            :goals-active-href="goalsActiveHref?.value ?? goalsActiveHref"
                        />
                        <DashboardKidSaving
                            v-if="!loading && stats.savingGoal"
                            class="dash-second"
                            :saving-goal="stats.savingGoal"
                            :awards-active-href="awardsActiveHref?.value ?? awardsActiveHref"
                        />
                    </template>

                    <DashboardFamilyPanel
                        :kids="kids"
                        :adults="adults"
                        :family-streaks="familyStreaks"
                        :loading="loading"
                        :is-parent="isParent"
                    />

                    <DashboardActivityFeed
                        v-if="!hasStructuralDashboardReminder || activities.length > 0"
                        :activities="activities"
                        :loading="loading"
                        :has-kids="kids.length > 0"
                        :praising-goal-id="praisingGoalId"
                        @praise="praiseGoal"
                    />

                    <DashboardReferralBanner
                        v-if="isParent && referralMilestoneReached"
                        :referral-link="referralLink"
                        :referral-code="family?.referral_code ?? ''"
                        source="dashboard_referral"
                        look="v3"
                    />
                </aside>
            </div>
            </template>
        </div>

        <RejectionReasonModal
            :show="Boolean(rejectionTarget)"
            :subject-title="rejectionTarget?.title || rejectionTarget?.award_title || ''"
            :busy="Boolean(quickApprovalBusy.awardRejectId)"
            @close="closeRejectionModal"
            @confirm="confirmRejectNextAward"
        />

        <KidUpdatesModal
            :show="kidUpdatesOpen"
            :events="kidUpdateEvents"
            @close="closeKidUpdates"
            @navigate="navigateKidUpdate"
        />
    </AppLayout>
</template>

<style scoped>
/* Two columns that fold into one. */
.dash-cols {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 24px;
}

.dash-main {
    display: flex;
    flex-direction: column;
    gap: 32px;
    min-width: 0;
    flex: 999 1 560px;
}

.dash-aside {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
    flex: 1 1 320px;
}

/* In one column the kid's streak and saving goal come right after today's
   goals, as on the phone, not after everything else. */
@media (max-width: 935px) {
    .dash-cols {
        flex-direction: column;
        flex-wrap: nowrap;
        align-items: stretch;
    }

    .dash-main,
    .dash-aside { display: contents; }

    .dash-main > *,
    .dash-aside > * { order: 3; }

    .dash-main > .dash-first { order: 1; }
    .dash-aside > .dash-second { order: 2; }
}

.hero-balance {
    font-size: clamp(64px, 12vw, 96px);
    line-height: 0.86;
    font-weight: 800;
    letter-spacing: -0.05em;
}

.premium-card {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
    padding: 16px;
    border-radius: 20px;
    background-color: rgb(var(--v3-text) / 0.05);
    color: inherit;
    text-decoration: none;
}

.guidance-status { border: 1.5px solid #151515; }
</style>
