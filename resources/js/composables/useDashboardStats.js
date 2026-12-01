import { ref, computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { pushIosWidgetData, resolveStreakEndsAt } from '@/utils/pushIosWidgetData'

const DASHBOARD_STATS_CACHE_PREFIX = 'hml_dashboard_stats_v1:'
const DASHBOARD_CACHE_MAX_AGE_MS = 1000 * 60 * 60 * 24

function getDashboardCacheKey(userId) {
    if (!userId) return null
    return `${DASHBOARD_STATS_CACHE_PREFIX}${userId}`
}

function readDashboardCache(userId) {
    const key = getDashboardCacheKey(userId)
    if (!key || typeof window === 'undefined') return null
    try {
        const raw = window.localStorage.getItem(key)
        const parsed = raw ? JSON.parse(raw) : null
        if (!parsed || typeof parsed !== 'object') return null

        const updatedAt = Number(parsed.updatedAt ?? parsed.updated_at ?? 0)
        if (Number.isFinite(updatedAt) && updatedAt > 0 && Date.now() - updatedAt > DASHBOARD_CACHE_MAX_AGE_MS) {
            window.localStorage.removeItem(key)
            return null
        }

        return parsed
    } catch {
        return null
    }
}

function writeDashboardCache(userId, value) {
    const key = getDashboardCacheKey(userId)
    if (!key || typeof window === 'undefined') return
    try {
        window.localStorage.setItem(key, JSON.stringify(value))
    } catch {}
}

export function useDashboardStats() {
    const page = usePage()

    const currentUser = computed(() => page.props?.auth?.user ?? page.props?.user ?? null)
    const role = computed(() => (currentUser.value?.role ?? '').toLowerCase())
    const isParent = computed(() => role.value === 'parent' || role.value === 'adult')
    const isKid = computed(() => role.value === 'kid')

    const loading = ref(true)
    const usingCachedData = ref(false)
    const isOffline = ref(false)
    const stats = ref({
        familyBalance: 0,
        goalsOpen: null,
        goalsDoneThisWeek: null,
        goalsDoneToday: null,
        goalsDoneTotal: null,
        todayGoals: [],
        todayRewardProgress: null,
        todayRewardProgresses: [],
        firstWinReady: false,
        kidsCount: 0,
        adultsCount: 0,
        pendingApprovals: null,
        pendingGoalPreview: null,
        pendingGoalPreviews: [],
        pendingRedemptions: null,
        pendingAwardApprovals: null,
        pendingRedemptionPreview: null,
        pendingAwardApprovalPreview: null,
        pendingAwardApprovalPreviews: [],
        approvedAwards: null,
        awardsRedeemed: null,
        savingGoal: null,
        globalWeeklyRank: null,
        starterPacks: [],
        nextBestAction: null,
        weeklyInsight: null,
        premiumUpsell: null,
        productMoment: null,
        currentStreak: null,
        longestStreak: null,
        streakCompletedToday: false,
        freezeMinStreak: 5,
        freezeLimit: 1,
        freezeUsedThisWeek: 0,
        freezeRemainingThisWeek: 1,
        freezeUnlocked: false,
        weeklyStreak: null,
        badges: [],
        achievementBadges: [],
        achievementProgress: {},
    })

    let statusPollerId = null
    let isFetchingStreak = false
    let pendingStreakUserId = null
    let streakEndsAt = null
    let onOnline = null
    let onOffline = null

    function persistStatsCache() {
        const userId = currentUser.value?.id
        if (!userId) return

        writeDashboardCache(userId, {
            stats: {
                ...stats.value,
                premiumUpsell: null,
                productMoment: null,
            },
            streakEndsAt: streakEndsAt ? new Date(streakEndsAt).toISOString() : null,
            updatedAt: Date.now(),
        })
    }

    function hydrateCachedStats() {
        if (page.props?.dashboardSummary) return false
        const userId = currentUser.value?.id
        const cached = readDashboardCache(userId)
        if (!cached?.stats || typeof cached.stats !== 'object') {
            return false
        }

        stats.value = {
            ...stats.value,
            ...cached.stats,
            premiumUpsell: null,
            productMoment: null,
        }
        streakEndsAt = resolveStreakEndsAt(cached?.streakEndsAt ?? null)
        usingCachedData.value = true
        syncIosWidgetData()
        return true
    }

    function refreshOfflineState() {
        if (typeof navigator === 'undefined') return
        isOffline.value = !navigator.onLine
    }

    function syncIosWidgetData() {
        pushIosWidgetData({
            streakCount: stats.value.currentStreak,
            streakEndsAt,
            lemoCount: stats.value.familyBalance,
            goalsCount: stats.value.goalsOpen,
            completedToday: Boolean(stats.value.goalsDoneToday),
        })
    }

    function readFamilyBalance() {
        try {
            const raw = page.props?.balance
            if (typeof raw === 'function') {
                const v = raw()
                stats.value.familyBalance = Number(v) || 0
            } else if (typeof raw === 'number') {
                stats.value.familyBalance = raw
            } else {
                const v = parseInt(raw ?? '0', 10)
                stats.value.familyBalance = Number.isFinite(v) ? v : 0
            }
        } catch {
            stats.value.familyBalance = 0
        }

        persistStatsCache()
        syncIosWidgetData()
    }

    function onLemoUpdated(e) {
        const v = Number(e?.detail)
        if (Number.isFinite(v)) {
            stats.value.familyBalance = v
            if (stats.value.savingGoal) {
                const price = Math.max(0, Number(stats.value.savingGoal.price_lemo ?? 0) || 0)
                stats.value.savingGoal = {
                    ...stats.value.savingGoal,
                    balance: Math.max(0, v),
                    remaining_lemo: Math.max(0, price - Math.max(0, v)),
                    progress: price > 0 ? Math.max(0, Math.min(100, Math.round((Math.max(0, v) / price) * 100))) : 100,
                    can_redeem: price > 0 && Math.max(0, v) >= price,
                }
            }
        }
        persistStatsCache()
        syncIosWidgetData()
    }

    async function fetchGoalsSummary() {
        try {
            const { data } = await axios.get('/goals/list-web', { withCredentials: true })
            const items = Array.isArray(data) ? data : (data?.goals ?? data?.data ?? [])

            const open = items.filter(g => (g?.status ?? '').toLowerCase() === 'active').length
            const pendingItems = items.filter(g => (g?.status ?? '').toLowerCase() === 'pending')
            const awaiting = pendingItems.length

            const weekAgo = new Date()
            weekAgo.setDate(weekAgo.getDate() - 7)

            const doneThisWeek = items.filter(g => {
                const d = g?.completed_at ? new Date(g.completed_at) : null
                return d && d >= weekAgo
            }).length

            const todayStart = new Date()
            todayStart.setHours(0, 0, 0, 0)
            const doneToday = items.filter(g => {
                const d = g?.completed_at ? new Date(g.completed_at) : null
                return d && d >= todayStart
            }).length

            stats.value.goalsOpen = open
            stats.value.pendingApprovals = awaiting
            if (isParent.value) {
                const previews = pendingItems.map((preview) => ({
                        id: Number(preview.id) || null,
                        title: String(preview.title ?? ''),
                        child_name: String(preview?.child?.name ?? preview?.child_name ?? ''),
                        target_lemo: Number(preview?.target_lemo ?? 0) || 0,
                    }))
                stats.value.pendingGoalPreview = previews[0] ?? null
                stats.value.pendingGoalPreviews = previews
            } else {
                stats.value.pendingGoalPreview = null
                stats.value.pendingGoalPreviews = []
            }
            stats.value.goalsDoneThisWeek = doneThisWeek
            stats.value.goalsDoneToday = doneToday
            stats.value.goalsDoneTotal = items.filter(g => (g?.status ?? '').toLowerCase() === 'completed').length
            usingCachedData.value = false
            persistStatsCache()
            syncIosWidgetData()
        } catch (_) {
            if (isOffline.value) {
                hydrateCachedStats()
            }
        }
    }

    async function fetchStreakData() {
        if (!isKid.value) {
            stats.value.currentStreak = 0
            stats.value.longestStreak = 0
            stats.value.streakCompletedToday = false
            stats.value.freezeMinStreak = 5
            stats.value.freezeLimit = 1
            stats.value.freezeUsedThisWeek = 0
            stats.value.freezeRemainingThisWeek = 1
            stats.value.freezeUnlocked = false
            stats.value.weeklyStreak = null
            stats.value.badges = []
            streakEndsAt = null
            syncIosWidgetData()
            return
        }

        const userId = currentUser.value?.id

        if (isFetchingStreak) {
            pendingStreakUserId = userId
            return
        }

        isFetchingStreak = true

        try {
            const { data } = await axios.get(`/streaks-web?_=${Date.now()}&uid=${userId}`, {
                withCredentials: true,
                headers: {
                    Accept: 'application/json',
                    'Cache-Control': 'no-cache',
                    Pragma: 'no-cache',
                },
            })

            if (currentUser.value?.id === userId) {
                stats.value.currentStreak = data?.current_streak || 0
                stats.value.longestStreak = data?.longest_streak || 0
                stats.value.streakCompletedToday = Boolean(data?.completed_today)
                stats.value.freezeMinStreak = Number(data?.freeze_min_streak ?? 5) || 5
                stats.value.freezeLimit = Number(data?.freeze_limit ?? 1) || 1
                stats.value.freezeUsedThisWeek = Number(
                    data?.freeze_used_this_week
                    ?? data?.freeze_used_this_month
                    ?? 0,
                ) || 0
                stats.value.freezeRemainingThisWeek = Number(
                    data?.freeze_remaining_this_week
                    ?? data?.freeze_remaining_this_month
                    ?? 0,
                ) || 0
                stats.value.freezeUnlocked = Boolean(data?.freeze_unlocked)
                stats.value.weeklyStreak = data?.weekly_streak ?? null
                stats.value.badges = data?.badges || []
                const rawEndsAt =
                    data?.streak_ends_at
                    ?? data?.streakEndsAt
                    ?? data?.streak_reset_at
                    ?? data?.next_reset_at
                    ?? data?.next_reset_ts
                streakEndsAt = resolveStreakEndsAt(rawEndsAt)
                usingCachedData.value = false
                persistStatsCache()
                syncIosWidgetData()
            }
        } catch (_) {
            if (isOffline.value) {
                hydrateCachedStats()
            }
            syncIosWidgetData()
        } finally {
            isFetchingStreak = false

            if (pendingStreakUserId !== null && pendingStreakUserId !== userId) {
                pendingStreakUserId = null
                fetchStreakData()
            }
        }
    }

    async function fetchAchievementBadges() {
        if (!isKid.value) {
            stats.value.achievementBadges = []
            stats.value.achievementProgress = {}
            return
        }

        try {
            const { data } = await axios.get('/badges/all-web', {
                withCredentials: true,
                headers: { Accept: 'application/json' },
            })

            stats.value.achievementBadges = data?.achievement_badges || []
            stats.value.achievementProgress = data?.progress || {}
            usingCachedData.value = false
            persistStatsCache()
        } catch (_) {
            if (isOffline.value) {
                hydrateCachedStats()
            }
        }
    }

    async function fetchAwardsSummary() {
    if (!isParent.value) {
        stats.value.approvedAwards = 0
        stats.value.pendingAwardApprovals = 0
        stats.value.pendingRedemptionPreview = null
        stats.value.pendingAwardApprovalPreview = null
        stats.value.pendingAwardApprovalPreviews = []
        return
        }

        try {
            const [redemptionsRes, awardsRes, suggestionsRes] = await Promise.all([
                axios.get('/awards/redemptions-family-web', {
                    withCredentials: true,
                    headers: { Accept: 'application/json' },
                }),
                axios.get('/awards/list-web', {
                    withCredentials: true,
                    headers: { Accept: 'application/json' },
                }),
                axios.get('/awards/suggestions-family-web', {
                    withCredentials: true,
                    headers: { Accept: 'application/json' },
                }),
            ])

            const awardsData = awardsRes?.data
            const awardsList = Array.isArray(awardsData)
                ? awardsData
                : (awardsData?.awards ?? awardsData?.data ?? [])
            stats.value.approvedAwards = Array.isArray(awardsList) ? awardsList.length : 0

            const { data } = redemptionsRes || {}
            const list =
                (Array.isArray(data) && data) ||
                data?.redemptions ||
                data?.props?.redemptions ||
                data?.data ||
                []
            const redemptionsList = Array.isArray(list) ? list : []

            const norm = (s) => String(s || '').trim().toLowerCase()

            const pendingItems = redemptionsList.filter(r => {
                const s = norm(r?.status)
                return s.includes('pending') || s.includes('await') || s.includes('waiting')
            })

            stats.value.pendingRedemptions = pendingItems.length
            stats.value.awardsRedeemed = redemptionsList.filter(r => {
                const status = norm(r?.status)
                return status === 'approved' || status === 'delivered'
            }).length
            const suggestionsData = suggestionsRes?.data
            const suggestionsList = Array.isArray(suggestionsData)
                ? suggestionsData
                : (suggestionsData?.suggestions ?? suggestionsData?.data ?? [])
            const pendingSuggestions = Array.isArray(suggestionsList) ? suggestionsList : []
            stats.value.pendingAwardApprovals = pendingItems.length + pendingSuggestions.length

            const redemptionPreviews = pendingItems.map((item) => ({
                id: Number(item?.id) || null,
                title: String(item?.award?.title ?? item?.award_title ?? ''),
                child_name: String(item?.child?.name ?? ''),
                price_lemo: Number(item?.award?.price_lemo ?? item?.award_price_lemo ?? 0) || 0,
                kind: 'redemption',
            }))
            const suggestionPreviews = pendingSuggestions.map((item) => ({
                id: Number(item?.id) || null,
                title: String(item?.title ?? ''),
                child_name: String(item?.child?.name ?? ''),
                price_lemo: Number(item?.price_lemo ?? 0) || 0,
                kind: 'suggestion',
            }))
            const awardApprovalPreviews = [...suggestionPreviews, ...redemptionPreviews]

            stats.value.pendingRedemptionPreview = redemptionPreviews[0] ?? null
            stats.value.pendingAwardApprovalPreview = awardApprovalPreviews[0] ?? null
            stats.value.pendingAwardApprovalPreviews = awardApprovalPreviews
            usingCachedData.value = false
            persistStatsCache()
        } catch (_) {
            if (isOffline.value) {
                hydrateCachedStats()
            }
        }
    }

    function applyGoalsSummary(summary) {
        stats.value.goalsOpen = Number(summary?.open ?? 0)
        stats.value.pendingApprovals = Number(summary?.pending ?? 0)
        if (Number(summary?.pending ?? 0) <= 0) {
            stats.value.pendingGoalPreview = null
            stats.value.pendingGoalPreviews = []
        }
        stats.value.goalsDoneThisWeek = Number(summary?.done_this_week ?? 0)
        stats.value.goalsDoneToday = Number(summary?.done_today ?? 0)
        stats.value.goalsDoneTotal = Number(summary?.completed_total ?? 0)
    }

    function applyAwardsSummary(summary) {
        if (!isParent.value) {
            stats.value.approvedAwards = 0
            stats.value.pendingRedemptions = 0
            stats.value.pendingAwardApprovals = 0
            stats.value.pendingRedemptionPreview = null
            stats.value.pendingAwardApprovalPreview = null
            stats.value.pendingAwardApprovalPreviews = []
            stats.value.awardsRedeemed = 0
            return
        }

        stats.value.approvedAwards = Number(summary?.approved_count ?? 0)
        stats.value.pendingRedemptions = Number(summary?.pending_redemptions ?? 0)
        stats.value.pendingAwardApprovals =
            Number(summary?.pending_redemptions ?? 0) + Number(summary?.pending_suggestions ?? 0)
        stats.value.awardsRedeemed = Number(summary?.redeemed_count ?? 0)
        if (stats.value.pendingRedemptions <= 0) {
            stats.value.pendingRedemptionPreview = null
        }
        if (Number(stats.value.pendingAwardApprovals ?? 0) <= 0) {
            stats.value.pendingAwardApprovalPreview = null
            stats.value.pendingAwardApprovalPreviews = []
        }
    }

    function applyNextBestAction(action) {
        stats.value.nextBestAction = action && typeof action === 'object' ? action : null
    }

    function applyStarterPacks(packs) {
        stats.value.starterPacks = Array.isArray(packs) ? packs : []
    }

    function applyWeeklyInsight(insight) {
        stats.value.weeklyInsight = insight && typeof insight === 'object' ? insight : null
    }

    function applyPremiumUpsell(upsell) {
        stats.value.premiumUpsell = upsell && typeof upsell === 'object'
            ? upsell
            : { eligible: false }
    }

    function applyProductMoment(moment) {
        stats.value.productMoment = moment && typeof moment === 'object' ? moment : null
    }

    function applyGlobalWeeklyRank(rank) {
        stats.value.globalWeeklyRank = rank && typeof rank === 'object' ? rank : null
    }

    function applyTodaySummary(today) {
        stats.value.todayGoals = Array.isArray(today?.goals) ? today.goals : []
        stats.value.goalsDoneToday = Number(today?.completed_today ?? stats.value.goalsDoneToday ?? 0)
        stats.value.goalsDoneTotal = Number(today?.completed_total ?? stats.value.goalsDoneTotal ?? 0)
        stats.value.todayRewardProgress = today?.reward_progress && typeof today.reward_progress === 'object'
            ? today.reward_progress
            : null
        stats.value.todayRewardProgresses = Array.isArray(today?.reward_progresses)
            ? today.reward_progresses
            : (stats.value.todayRewardProgress ? [stats.value.todayRewardProgress] : [])
        stats.value.firstWinReady = Boolean(today?.first_win_ready)
    }

    function applyDashboardSummary(data) {
        const goalsSummary = data?.goals ?? {}
        const awardsSummary = data?.awards ?? {}
        applyGoalsSummary(goalsSummary)
        applyAwardsSummary(awardsSummary)
        const previews = data?.pending_previews ?? {}
        stats.value.pendingGoalPreviews = Array.isArray(previews.goals) ? previews.goals : []
        stats.value.pendingGoalPreview = stats.value.pendingGoalPreviews[0] ?? null
        stats.value.pendingAwardApprovalPreviews = Array.isArray(previews.awards) ? previews.awards : []
        stats.value.pendingAwardApprovalPreview = stats.value.pendingAwardApprovalPreviews[0] ?? null
        stats.value.pendingRedemptionPreview = stats.value.pendingAwardApprovalPreviews.find(item => item.kind === 'redemption') ?? null

        applyStarterPacks(data?.starter_packs ?? [])
        applyNextBestAction(data?.next_best_action ?? null)
        applyWeeklyInsight(data?.weekly_insight ?? null)
        applyPremiumUpsell(data?.premium_upsell ?? null)
        applyProductMoment(data?.product_moment ?? null)
        applyGlobalWeeklyRank(data?.global_weekly_rank ?? null)
        applyTodaySummary(data?.today ?? null)
        stats.value.savingGoal = data?.saving_goal ?? null
    }

    async function fetchDashboardSummary({ forceFullRefresh = false } = {}) {
        try {
            const { data } = await axios.get('/dashboard/summary', {
                withCredentials: true,
                headers: { Accept: 'application/json' },
                params: forceFullRefresh ? { fresh: 1 } : undefined,
            })

            applyDashboardSummary(data)
            usingCachedData.value = false
            persistStatsCache()
            syncIosWidgetData()
        } catch (_) {
            applyStarterPacks([])
            applyNextBestAction(null)
            applyWeeklyInsight(null)
            applyPremiumUpsell(null)
            applyProductMoment(null)
            applyGlobalWeeklyRank(null)
            if (isParent.value) {
                await Promise.allSettled([fetchGoalsSummary(), fetchAwardsSummary()])
            } else {
                await fetchGoalsSummary()
            }
        }
    }

    let pollingRefresh = null
    let pollInFlight = false
    async function poll() {
        if (document.hidden || navigator.onLine === false || pollInFlight) return
        pollInFlight = true
        try {
            await Promise.allSettled([
                fetchDashboardSummary(),
                ...(typeof pollingRefresh === 'function' ? [pollingRefresh()] : []),
            ])
        } finally {
            pollInFlight = false
        }
    }

    function startPolling(additionalRefresh = null) {
        if (!isParent.value) return
        stopPolling()
        pollingRefresh = additionalRefresh
        statusPollerId = setInterval(poll, 30000)
        document.addEventListener('visibilitychange', poll)
        window.addEventListener('online', poll)
    }

    function stopPolling() {
        clearInterval(statusPollerId)
        statusPollerId = null
        document.removeEventListener('visibilitychange', poll)
        window.removeEventListener('online', poll)
        pollingRefresh = null
    }

    function setupBalanceListener() {
        window.addEventListener('lemo:updated', onLemoUpdated)
    }

    function cleanupBalanceListener() {
        window.removeEventListener('lemo:updated', onLemoUpdated)
    }

    function setupNetworkStatus() {
        refreshOfflineState()
        onOnline = () => {
            isOffline.value = false
        }
        onOffline = () => {
            isOffline.value = true
            hydrateCachedStats()
        }

        if (typeof window !== 'undefined') {
            window.addEventListener('online', onOnline)
            window.addEventListener('offline', onOffline)
        }
    }

    function cleanupNetworkStatus() {
        if (typeof window !== 'undefined') {
            window.removeEventListener('online', onOnline)
            window.removeEventListener('offline', onOffline)
        }
    }

    if (page.props?.dashboardSummary) applyDashboardSummary(page.props.dashboardSummary)

    return {
        loading,
        usingCachedData,
        isOffline,
        stats,
        currentUser,
        isParent,
        isKid,
        hydrateCachedStats,
        readFamilyBalance,
        fetchGoalsSummary,
        fetchDashboardSummary,
        fetchStreakData,
        fetchAchievementBadges,
        fetchAwardsSummary,
        startPolling,
        stopPolling,
        setupBalanceListener,
        cleanupBalanceListener,
        setupNetworkStatus,
        cleanupNetworkStatus,
        syncIosWidgetData,
    }
}
