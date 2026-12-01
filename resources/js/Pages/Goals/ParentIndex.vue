<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'
import { fireConfetti } from '@/utils/useConfetti'
import GoalCardParent from '@/Pages/Goals/Partials/GoalCardParent.vue'
import NewGoalModal from '@/Pages/Goals/Partials/NewGoalModal.vue'
import GoalTemplateModal from '@/Pages/Goals/Partials/GoalTemplateModal.vue'
import GoalSuggestionBrowserModal from '@/Pages/Goals/Partials/GoalSuggestionBrowserModal.vue'
import EmptyState from '@/Components/EmptyState.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import StarterPackCard from '@/Components/StarterPackCard.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import StreakFlame from '@/Components/V3/StreakFlame.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import V3Segmented from '@/Components/V3/V3Segmented.vue'
import { providePageKidTones } from '@/composables/useKidTones'
import { useGoalSuggestionCatalog } from '@/composables/useGoalSuggestionCatalog'
import { usePersistentDismiss } from '@/composables/usePersistentDismiss'
import { usePromptCooldown } from '@/composables/usePromptCooldown'
import { usePremiumState } from '@/composables/usePremiumState'
import { useInsightState } from '@/composables/useInsightState'
import { trackEvent } from '@/utils/analytics'
import { celebrateDailyMomentum } from '@/utils/dailyMomentum'
import { toast } from '@/utils/toast'

const { t }   = useI18n()
const page    = usePage()
const kidTone = providePageKidTones()
const { effectiveIsPremium } = usePremiumState()
const { markInsightActedOn } = useInsightState()
const { dismissed: goalsPremiumPromptDismissed, dismiss: dismissGoalsPremiumPrompt } = usePersistentDismiss('goals_premium_prompt')
const { dismissed: scheduledGoalsLockDismissed, dismiss: dismissScheduledGoalsLock } = usePersistentDismiss('goals_scheduled_goals_lock')
const { dismissed: streakBonusLockDismissed, dismiss: dismissStreakBonusLock } = usePersistentDismiss('goals_streak_bonus_lock')
const { allowedToShow: goalsPremiumPromptAllowed, evaluatePromptDisplay: evaluateGoalsPremiumPrompt } = usePromptCooldown('goals_premium_prompt')
const { allowedToShow: scheduledGoalsLockAllowed, evaluatePromptDisplay: evaluateScheduledGoalsLock } = usePromptCooldown('goals_scheduled_goals_lock')
const { allowedToShow: streakBonusLockAllowed, evaluatePromptDisplay: evaluateStreakBonusLock } = usePromptCooldown('goals_streak_bonus_lock')

/* ---------------- Server props -> state ---------------- */
const goals = ref([])
const kids  = ref(Array.isArray(page.props?.kids)  ? page.props.kids  : [])

// šablonai: ateina iš serverio arba bus perkraunami per API
const goalTemplates = ref(Array.isArray(page.props?.goalTemplates) ? page.props.goalTemplates : [])
const GOAL_TEMPLATES_PAGE_SIZE = 10
const goalTemplatePage = ref(1)
const goalTemplateTotalPages = computed(() => Math.max(1, Math.ceil(goalTemplates.value.length / GOAL_TEMPLATES_PAGE_SIZE)))
const goalTemplateRangeStart = computed(() => goalTemplates.value.length ? ((goalTemplatePage.value - 1) * GOAL_TEMPLATES_PAGE_SIZE) + 1 : 0)
const goalTemplateRangeEnd = computed(() => Math.min(goalTemplatePage.value * GOAL_TEMPLATES_PAGE_SIZE, goalTemplates.value.length))
const paginatedGoalTemplates = computed(() => {
    const start = (goalTemplatePage.value - 1) * GOAL_TEMPLATES_PAGE_SIZE

    return goalTemplates.value.slice(start, start + GOAL_TEMPLATES_PAGE_SIZE)
})
const starterPacks = computed(() => Array.isArray(page.props?.starterPacks) ? page.props.starterPacks : [])

// Scheduled goals for premium families
const scheduledGoals = ref(Array.isArray(page.props?.scheduledGoals) ? page.props.scheduledGoals : [])
const isPremium = computed(() => effectiveIsPremium.value)
const family = computed(() => page.props?.auth?.family ?? null)
const streakConfig = computed(() => ({
    enabled: family.value?.streak_bonus_enabled ?? false,
    type: family.value?.streak_bonus_type ?? 'percent',
    value: family.value?.streak_bonus_value ?? 10,
    milestone: family.value?.streak_bonus_milestone ?? 7,
}))

/* ---------------- Actions state ---------------- */
const approvingId  = ref(null)
const completingId = ref(null)
const reopeningId  = ref(null)
const praisingId   = ref(null)
const q            = ref('')
const loadingGoals = ref(true)
const installingStarterPackId = ref(null)

/* ---------------- Multi-select state ---------------- */
const selectMode  = ref(false)
const selectedIds = ref(new Set())

const activeTab = ref('active')
const tabs = [
    { key: 'pending',   labelKey: 'goals.tabs.pending' },
    { key: 'active',    labelKey: 'goals.tabs.active' },
    { key: 'completed', labelKey: 'goals.tabs.history' },
    { key: 'all',       labelKey: 'goals.tabs.all' }
]
const tabKeys = new Set(tabs.map(t => t.key))
const selectedKidId = ref('all')

function installStarterPack(packId) {
    if (!packId || installingStarterPackId.value) return

    installingStarterPackId.value = packId
    router.post(`/starter-packs/${packId}/install`, {}, {
        preserveScroll: true,
        onSuccess: () => {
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

const goalCounts = ref({ pending: 0, active: 0, completed: 0, all: 0 })
const childGoalCounts = ref({})
const completedKidPages = ref({})
const GOALS_PAGE_SIZE = 12
const COMPLETED_CHILD_PAGE_SIZE = 12
const pagination = ref({
    current_page: 1,
    last_page: 1,
    per_page: GOALS_PAGE_SIZE,
    total: 0,
    has_more_pages: false,
})
const loadingMoreGoals = ref(false)
const readyForGoalQueryWatch = ref(false)
let goalListRequestSeq = 0
let searchDebounceTimer = null

const highlightedGoalId = ref(null)
const createQueryKeys = ['create', 'title', 'description', 'lemo', 'target_lemo', 'child_id', 'source', 'source_goal_id', 'insight', 'suggestion', 'insight_id']
const pendingInsightActionId = ref(null)
const isOnboardingFocus = computed(() => {
    try {
        const query = (page.url || '').split('?')[1] || ''
        const params = new URLSearchParams(query)
        return ['1', 'true', 'yes'].includes(String(params.get('onboarding') || '').trim().toLowerCase())
    } catch {
        return false
    }
})
const onboardingFocusedGoalId = computed(() => {
    const params = readPageQuery()
    return parsePositiveInt(params.get('goal'), null)
})
const onboardingFocusedGoal = computed(() =>
    goals.value.find((goal) => Number(goal?.id) === Number(onboardingFocusedGoalId.value)) ?? null
)
const goalsPremiumPromptEligible = computed(() =>
    !isOnboardingFocus.value
    && !isPremium.value
    && !goalsPremiumPromptDismissed.value
    && (Number(goalCounts.value.active || 0) + Number(goalCounts.value.pending || 0) >= 3)
)
const goalsPremiumPromptVisible = computed(() => goalsPremiumPromptEligible.value && goalsPremiumPromptAllowed.value)
const scheduledGoalsLockEligible = computed(() =>
    !isPremium.value
    && !scheduledGoalsLockDismissed.value
    && !goalsPremiumPromptEligible.value
)
const scheduledGoalsLockVisible = computed(() => scheduledGoalsLockEligible.value && scheduledGoalsLockAllowed.value)
const streakBonusLockEligible = computed(() =>
    !isPremium.value
    && !streakBonusLockDismissed.value
    && !goalsPremiumPromptEligible.value
    && !scheduledGoalsLockEligible.value
)
const streakBonusLockVisible = computed(() => streakBonusLockEligible.value && streakBonusLockAllowed.value)

watch(goalsPremiumPromptEligible, (eligible) => {
    evaluateGoalsPremiumPrompt(eligible)
}, { immediate: true })

watch(scheduledGoalsLockEligible, (eligible) => {
    evaluateScheduledGoalsLock(eligible)
}, { immediate: true })

watch(streakBonusLockEligible, (eligible) => {
    evaluateStreakBonusLock(eligible)
}, { immediate: true })

function applyTabFromUrl() {
    try {
        if (isOnboardingFocus.value) {
            activeTab.value = 'active'
        }
        const query = (page.url || '').split('?')[1] || ''
        const params = new URLSearchParams(query)
        const tab = isOnboardingFocus.value ? null : params.get('tab')
        if (tab && tabKeys.has(tab)) {
            activeTab.value = tab
        }
        const goalId = params.get('goal')
        if (goalId) {
            highlightedGoalId.value = parseInt(goalId, 10)
            scrollToGoal(goalId)
        }
    } catch {}
}

function scrollToGoal(goalId) {
    // Wait for DOM to update then scroll
    setTimeout(() => {
        const el = document.querySelector(`[data-goal-id="${goalId}"]`)
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' })
            // Remove highlight after 3 seconds
            setTimeout(() => {
                highlightedGoalId.value = null
            }, 3000)
        }
    }, 300)
}

function parsePositiveInt(rawValue, fallback = null) {
    const parsed = Number.parseInt(String(rawValue ?? ''), 10)
    if (!Number.isFinite(parsed) || parsed <= 0) {
        return fallback
    }
    return parsed
}

function clearCreateQueryParams() {
    if (typeof window === 'undefined') return
    const url = new URL(window.location.href)
    let changed = false

    for (const key of createQueryKeys) {
        if (url.searchParams.has(key)) {
            url.searchParams.delete(key)
            changed = true
        }
    }

    if (!changed) return
    const next = `${url.pathname}${url.search}${url.hash}`
    window.history.replaceState({}, '', next)
}

function jumpToOnboardingGoal() {
    if (onboardingFocusedGoalId.value === null) return
    scrollToGoal(onboardingFocusedGoalId.value)
}

function readPageQuery() {
    try {
        const query = (page.url || '').split('?')[1] || ''
        return new URLSearchParams(query)
    } catch {
        return new URLSearchParams()
    }
}

function applyCreateFromUrl() {
    try {
        const params = readPageQuery()
        const createRaw = String(params.get('create') || '').trim().toLowerCase()
        const shouldOpen = ['1', 'true', 'yes'].includes(createRaw)

        if (!shouldOpen) return

        const title = String(params.get('title') || '').trim()
        const description = String(params.get('description') || '').trim()
        const targetLemoRaw = parsePositiveInt(params.get('lemo') ?? params.get('target_lemo'), 1)
        const targetLemo = Math.min(10000, Math.max(1, Number(targetLemoRaw || 1)))
        const requestedChildId = parsePositiveInt(params.get('child_id'), null)
        const sourceGoalId = parsePositiveInt(params.get('source_goal_id'), null)
        const insightActionId = String(params.get('insight_id') || '').trim()

        const knownKidIds = new Set(
            (Array.isArray(kids.value) ? kids.value : [])
                .map((kid) => parsePositiveInt(kid?.id, null))
                .filter((id) => id !== null)
        )

        let selectedChild = 'all'
        if (requestedChildId !== null && knownKidIds.has(requestedChildId)) {
            selectedChild = requestedChildId
        } else if ((Array.isArray(kids.value) ? kids.value.length : 0) === 1) {
            selectedChild = parsePositiveInt(kids.value[0]?.id, 'all')
        }

        selectedKidForNew.value = selectedChild
        editingGoal.value = {
            title,
            description,
            target_lemo: targetLemo,
            status: 'pending',
            ...(sourceGoalId !== null ? { source_goal_id: sourceGoalId } : {}),
            ...(selectedChild !== 'all' ? { child_id: selectedChild } : {})
        }
        pendingInsightActionId.value = insightActionId || null
        showNewModal.value = true

        clearCreateQueryParams()
    } catch {}
}

function applyInsightSuggestionFromUrl() {
    try {
        const params = readPageQuery()
        const suggestion = String(params.get('suggestion') || '').trim().toLowerCase()
        const hasCreatePrefill = ['create', 'title', 'description', 'lemo', 'target_lemo', 'source_goal_id']
            .some((key) => params.has(key))
        const insightActionId = String(params.get('insight_id') || '').trim()

        if (hasCreatePrefill) return

        if (suggestion !== 'create_easier_goal') return

        const requestedChildId = parsePositiveInt(params.get('child_id'), null)
        const knownKidIds = new Set(
            (Array.isArray(kids.value) ? kids.value : [])
                .map((kid) => parsePositiveInt(kid?.id, null))
                .filter((id) => id !== null)
        )

        let selectedChild = 'all'
        if (requestedChildId !== null && knownKidIds.has(requestedChildId)) {
            selectedChild = requestedChildId
        } else if ((Array.isArray(kids.value) ? kids.value.length : 0) === 1) {
            selectedChild = parsePositiveInt(kids.value[0]?.id, 'all')
        }

        selectedKidForNew.value = selectedChild
        editingGoal.value = {
            title: '',
            description: '',
            target_lemo: 5,
            status: 'pending',
            ...(selectedChild !== 'all' ? { child_id: selectedChild } : {})
        }
        pendingInsightActionId.value = insightActionId || null
        showNewModal.value = true

        if (typeof window !== 'undefined') {
            const url = new URL(window.location.href)
            url.searchParams.delete('insight')
            url.searchParams.delete('suggestion')
            url.searchParams.delete('insight_id')
            const next = `${url.pathname}${url.search}${url.hash}`
            window.history.replaceState({}, '', next)
        }
    } catch {}
}

/* ---------------- Modal (tikslai) ---------------- */
const showNewModal        = ref(false)
const selectedKidForNew   = ref(null)
const editingGoal         = ref(null)

/* ---------------- Modal (šablonai) ---------------- */
const showTemplateModal   = ref(false)
const editingTemplate     = ref(null)
const openTemplateMenuId  = ref(null)

/* ---------------- Suggestion browser + carousel ---------------- */
const showSuggestionBrowser = ref(false)
const { randomSuggestions } = useGoalSuggestionCatalog()
const carouselItems = ref([])
const carouselIndex = ref(0)
const carouselDirection = ref(1) // 1 = forward, -1 = backward
let carouselTimer = null

function initCarousel() {
    carouselItems.value = randomSuggestions(6)
    carouselIndex.value = 0
    carouselDirection.value = 1
    clearInterval(carouselTimer)
    carouselTimer = setInterval(() => {
        carouselDirection.value = 1
        carouselIndex.value = (carouselIndex.value + 1) % carouselItems.value.length
    }, 4000)
}

function onSuggestionSelected(s) {
    editingGoal.value = {
        title:        s.title,
        description:  s.description,
        target_lemo:  s.target_lemo,
        status:       'pending'
    }
    selectedKidForNew.value = kids.value[0]?.id ? kids.value[0].id : 'all'
    showNewModal.value      = true
}

/* ---------------- Modal open helpers (tikslai) ---------------- */
function openCreateForKid(kidId = null) {
    editingGoal.value = null
    const fallbackKidId = kids.value.length === 1 ? kids.value[0]?.id ?? null : null
    const filteredKidId = selectedKidId.value !== 'all' ? selectedKidId.value : null
    selectedKidForNew.value = kidId ?? filteredKidId ?? (fallbackKidId ?? 'all')
    showNewModal.value = true
}

function openEdit(goal) {
    editingGoal.value = { ...goal }
    selectedKidForNew.value = goal.child_id ?? (kids.value[0]?.id ?? null)
    showNewModal.value = true
}

function closeModalParent() {
    showNewModal.value     = false
    selectedKidForNew.value = null
    editingGoal.value      = null
    pendingInsightActionId.value = null
}

async function onSavedParent() {
    const completedInsightActionId = pendingInsightActionId.value
    showNewModal.value      = false
    selectedKidForNew.value = null
    editingGoal.value       = null
    pendingInsightActionId.value = null
    if (completedInsightActionId) {
        trackEvent('insight_acted_on', {
            insight_id: completedInsightActionId,
            action_type: 'create_easier_goal',
        })
        markInsightActedOn(completedInsightActionId).catch(() => {})
    }
    await router.reload({ only: ['balance'] })
    await reloadGoals()
}

/* ---------------- Templates modal helpers ---------------- */
function openCreateTemplate() {
    editingTemplate.value   = null
    showTemplateModal.value = true
}

function openEditTemplate(tpl) {
    editingTemplate.value    = { ...tpl }
    showTemplateModal.value  = true
    openTemplateMenuId.value = null
}

function onTemplateModalClosed() {
    showTemplateModal.value = false
    editingTemplate.value   = null
}

function setGoalTemplatePage(page) {
    goalTemplatePage.value = Math.min(Math.max(1, page), goalTemplateTotalPages.value)
    openTemplateMenuId.value = null
}

function previousGoalTemplatePage() {
    setGoalTemplatePage(goalTemplatePage.value - 1)
}

function nextGoalTemplatePage() {
    setGoalTemplatePage(goalTemplatePage.value + 1)
}

watch(goalTemplateTotalPages, (totalPages) => {
    if (goalTemplatePage.value > totalPages) {
        goalTemplatePage.value = totalPages
    }
})

async function onTemplateSaved() {
    showTemplateModal.value = false
    editingTemplate.value   = null
    await reloadTemplates()
}

/* ---------------- Sidebar: Use template -> prefill goal modal ---------------- */
function useTemplateParent(tpl) {
    editingGoal.value = {
        title:        tpl.title,
        description:  tpl.description,
        target_lemo:  tpl.target_lemo,
        status:       'pending'
    }
    selectedKidForNew.value = kids.value[0]?.id ? kids.value[0].id : 'all'
    showNewModal.value      = true
}

/* ---------------- Templates menu ---------------- */
function toggleTemplateMenu(id) {
    openTemplateMenuId.value = openTemplateMenuId.value === id ? null : id
}
function closeTemplateMenu() {
    openTemplateMenuId.value = null
}

/* ---------------- Scheduled Goals helpers ---------------- */
function getFrequencyLabel(frequency) {
    const map = { daily: t('scheduledGoals.daily', 'Daily'), weekly: t('scheduledGoals.weekly', 'Weekly'), monthly: t('scheduledGoals.monthly', 'Monthly') }
    return map[frequency] || frequency
}

/* ---------------- Counters / Filtering / Grouping ---------------- */
function statusOf(g) { return g?.status ?? 'pending' }

const tabCounts = computed(() => {
    const pending = Number(goalCounts.value.pending || 0)
    const active = Number(goalCounts.value.active || 0)
    const completed = Number(goalCounts.value.completed || 0)
    const all = Number(goalCounts.value.all || pending + active + completed)
    return { pending, active, completed, all }
})

function selectKid(kidId) {
    selectedKidId.value = kidId === 'all' ? 'all' : Number(kidId)
}

function kidGoalCount(kidId) {
    return Number(childGoalCounts.value[String(kidId)] || 0)
}

const familyGoalCount = computed(() =>
    Object.values(childGoalCounts.value).reduce((total, count) => total + Number(count || 0), 0),
)

function goalCountLabel(count) {
    const normalizedCount = Number(count || 0)
    return t('goals.count', normalizedCount, { count: normalizedCount })
}

const filteredGoals = computed(() => {
    const query = q.value.trim().toLowerCase()
    return goals.value.filter(g => {
        const okTab   = activeTab.value === 'all' ? true : statusOf(g) === activeTab.value
        const hay     = `${g.title ?? ''} ${g.description ?? ''} ${(g.child?.name ?? g.child_name ?? '')}`.toLowerCase()
        const okSearch = !query || hay.includes(query)
        return okTab && okSearch
    })
})

const hasMoreGoals = computed(() =>
    activeTab.value !== 'completed' && Boolean(pagination.value.has_more_pages),
)
const shownGoalsCount = computed(() => filteredGoals.value.length)
const totalGoalsCount = computed(() => Number(pagination.value.total || shownGoalsCount.value))

function flattenCompletedKidGoals(groups) {
    return Object.values(groups || {}).flatMap((group) => Array.isArray(group?.goals) ? group.goals : [])
}

const groupedByKid = computed(() => {
    if (activeTab.value === 'completed') {
        return Object.values(completedKidPages.value || {})
            .filter((group) => group && (Number(group.total || 0) > 0 || (group.goals || []).length > 0))
            .sort((a, b) => (a.name || '').localeCompare((b.name || ''), 'lt-LT', { sensitivity: 'base' }))
    }

    const kidAvatarById = new Map(
        kids.value
            .filter((kid) => kid?.id)
            .map((kid) => [Number(kid.id), kid?.avatar_url ?? null]),
    )

    const groups = new Map()
    for (const g of filteredGoals.value) {
        const kidId   = g.child_id ?? 0
        const kidName = g.child?.name ?? g.child_name ?? t('goals.unassignedKid')
        const kidAvatar = g.child?.avatar_url ?? kidAvatarById.get(Number(kidId)) ?? null
        if (!groups.has(kidId)) {
            groups.set(kidId, { id: kidId, name: kidName, avatar_url: kidAvatar, goals: [], total: 0 })
        }
        groups.get(kidId).goals.push(g)
    }
    const focusedGoalId = Number(onboardingFocusedGoalId.value || 0)
    const focusedKidId = Number(onboardingFocusedGoal.value?.child_id || 0)

    return Array.from(groups.values())
        .map((group) => {
            const total = childGoalCounts.value[String(group.id)]
            const groupWithTotal = {
                ...group,
                total: Number.isFinite(Number(total)) ? Number(total) : group.goals.length,
            }

            if (!isOnboardingFocus.value || !focusedGoalId || Number(group.id) !== focusedKidId) {
                return groupWithTotal
            }

            const sortedGoals = [...group.goals].sort((a, b) => {
                if (Number(a?.id) === focusedGoalId && Number(b?.id) !== focusedGoalId) return -1
                if (Number(b?.id) === focusedGoalId && Number(a?.id) !== focusedGoalId) return 1
                return 0
            })

            return { ...groupWithTotal, goals: sortedGoals }
        })
        .sort((a, b) => {
            if (isOnboardingFocus.value && focusedKidId) {
                if (Number(a.id) === focusedKidId && Number(b.id) !== focusedKidId) return -1
                if (Number(b.id) === focusedKidId && Number(a.id) !== focusedKidId) return 1
            }

            return (a.name || '').localeCompare((b.name || ''), 'lt-LT', { sensitivity: 'base' })
        })
})

/* ---------------- v3 look ---------------- */
const headerCounts = computed(() => [
    t('goals.parent.summary.active', tabCounts.value.active, { count: tabCounts.value.active }),
    t('goals.parent.summary.pending', tabCounts.value.pending, { count: tabCounts.value.pending }),
].join(' · '))

const segmentItems = computed(() => tabs.map((tab) => ({
    key: tab.key,
    label: t(tab.labelKey),
    count: tabCounts.value[tab.key],
})))
const activeTabLabel = computed(() => t(tabs.find((tab) => tab.key === activeTab.value)?.labelKey ?? 'goals.tabs.all'))

// Goals that wait for approval go to the lemon "Needs you" block; every other
// goal of the tab stays in the list. Only the goals already loaded for the
// tab are split, so no request is added: on a tab that does not hold the
// waiting goals the block shows the count and the way to them.
const pendingRows = computed(() => groupedByKid.value.flatMap((group) =>
    group.goals
        .filter((goal) => statusOf(goal) === 'pending')
        .map((goal) => ({ goal, group })),
))
const listGroups = computed(() => groupedByKid.value
    .map((group) => ({ ...group, rows: group.goals.filter((goal) => statusOf(goal) !== 'pending') }))
    .filter((group) => group.rows.length || activeTab.value === 'completed'))
const needsCount = computed(() => Math.max(tabCounts.value.pending, pendingRows.value.length))
// The onboarding view has no tabs, so there the block shows only with goals in it.
const showNeeds = computed(() =>
    pendingRows.value.length > 0 || (!isOnboardingFocus.value && tabCounts.value.pending > 0))
// While the waiting goals stay in view a reload does not need placeholders under them.
const showListSkeleton = computed(() =>
    loadingGoals.value && !(activeTab.value === 'pending' && pendingRows.value.length > 0))

function scheduledGoalMeta(sg) {
    return [
        sg.child_name,
        getFrequencyLabel(sg.frequency),
        sg.next_generation_date ? `${t('scheduledGoals.next', 'Next')}: ${sg.next_generation_date}` : '',
    ].filter(Boolean).join(' · ')
}

/* ---------------- CSRF helper ---------------- */
async function ensureCsrf() {
    try { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }) } catch (_) {}
}

function normalizeGoalListResponse(payload) {
    const data = Array.isArray(payload) ? payload : (Array.isArray(payload?.data) ? payload.data : [])
    const counts = (!Array.isArray(payload) && payload?.counts && typeof payload.counts === 'object')
        ? payload.counts
        : null
    const meta = (!Array.isArray(payload) && payload?.meta && typeof payload.meta === 'object')
        ? payload.meta
        : null
    const childCounts = (!Array.isArray(payload) && payload?.child_counts && typeof payload.child_counts === 'object')
        ? payload.child_counts
        : null

    return { data, counts, meta, childCounts }
}

function applyGoalCounts(counts) {
    if (!counts) return
    goalCounts.value = {
        pending: Number(counts.pending || 0),
        active: Number(counts.active || 0),
        completed: Number(counts.completed || 0),
        all: Number(counts.all || 0),
    }
}

function applyChildGoalCounts(counts) {
    if (!counts || typeof counts !== 'object') {
        childGoalCounts.value = {}
        return
    }

    childGoalCounts.value = Object.fromEntries(
        Object.entries(counts).map(([childId, count]) => [String(childId), Number(count || 0)]),
    )
}

function totalForKidGroup(group) {
    const loadedCount = Array.isArray(group?.goals) ? group.goals.length : 0
    const explicitTotal = Number(group?.total)

    return Number.isFinite(explicitTotal) ? explicitTotal : loadedCount
}

function normalizeMeta(meta, defaultPerPage = COMPLETED_CHILD_PAGE_SIZE, defaultTotal = 0) {
    return {
        current_page: Number(meta?.current_page || 1),
        last_page: Number(meta?.last_page || 1),
        per_page: Number(meta?.per_page || defaultPerPage),
        total: Number(meta?.total ?? defaultTotal),
        has_more_pages: Boolean(meta?.has_more_pages),
    }
}

async function loadCompletedGoalsByKid() {
    const requestSeq = ++goalListRequestSeq
    loadingGoals.value = true

    const kidList = kids.value
        .filter((kid) => Number(kid?.id || 0) > 0)
        .filter((kid) => selectedKidId.value === 'all' || Number(kid.id) === Number(selectedKidId.value))
        .map((kid) => ({
            id: Number(kid.id),
            name: kid?.name ?? t('goals.unassignedKid'),
            avatar_url: kid?.avatar_url ?? null,
        }))

    if (!kidList.length) {
        completedKidPages.value = {}
        childGoalCounts.value = {}
        goals.value = []
        pagination.value = {
            current_page: 1,
            last_page: 1,
            per_page: GOALS_PAGE_SIZE,
            total: 0,
            has_more_pages: false,
        }
        loadingGoals.value = false
        return
    }

    try {
        const query = q.value.trim() || undefined
        const results = await Promise.all(
            kidList.map(async (kid) => {
                const { data: payload } = await axios.get('/goals/list-web', {
                    withCredentials: true,
                    headers: { 'Cache-Control': 'no-cache' },
                    params: {
                        paginate: 1,
                        tab: 'completed',
                        child_id: kid.id,
                        q: query,
                        page: 1,
                        per_page: COMPLETED_CHILD_PAGE_SIZE,
                        _ts: Date.now(),
                    },
                })
                const normalized = normalizeGoalListResponse(payload)
                return { kid, ...normalized }
            }),
        )

        if (requestSeq !== goalListRequestSeq) return

        let countsApplied = false
        const nextGroups = {}

        for (const result of results) {
            if (!countsApplied && result.counts) {
                applyGoalCounts(result.counts)
                applyChildGoalCounts(result.childCounts)
                countsApplied = true
            }
            const meta = normalizeMeta(result.meta, COMPLETED_CHILD_PAGE_SIZE, result.data.length)
            nextGroups[result.kid.id] = {
                id: result.kid.id,
                name: result.kid.name,
                avatar_url: result.kid.avatar_url,
                goals: result.data,
                current_page: meta.current_page,
                last_page: meta.last_page,
                per_page: meta.per_page,
                total: meta.total,
                has_more_pages: meta.has_more_pages,
                loadingMore: false,
            }
        }

        completedKidPages.value = nextGroups
        goals.value = flattenCompletedKidGoals(nextGroups)
    } catch (e) {
        if (requestSeq !== goalListRequestSeq) return
        completedKidPages.value = {}
        childGoalCounts.value = {}
        goals.value = []
        pagination.value = {
            current_page: 1,
            last_page: 1,
            per_page: GOALS_PAGE_SIZE,
            total: 0,
            has_more_pages: false,
        }
    } finally {
        if (requestSeq !== goalListRequestSeq) return
        loadingGoals.value = false
    }
}

async function loadMoreCompletedForKid(kidId) {
    const normalizedKidId = Number(kidId || 0)
    const currentGroup = completedKidPages.value[normalizedKidId]
    if (!currentGroup || !currentGroup.has_more_pages || currentGroup.loadingMore) return

    const requestSeq = goalListRequestSeq
    completedKidPages.value = {
        ...completedKidPages.value,
        [normalizedKidId]: { ...currentGroup, loadingMore: true },
    }

    try {
        const nextPage = Number(currentGroup.current_page || 1) + 1
        const { data: payload } = await axios.get('/goals/list-web', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: {
                paginate: 1,
                tab: 'completed',
                child_id: normalizedKidId,
                q: q.value.trim() || undefined,
                page: nextPage,
                per_page: Number(currentGroup.per_page || COMPLETED_CHILD_PAGE_SIZE),
                _ts: Date.now(),
            },
        })

        if (requestSeq !== goalListRequestSeq) return

        const latestGroup = completedKidPages.value[normalizedKidId]
        if (!latestGroup) return

        const { data, meta } = normalizeGoalListResponse(payload)
        const nextMeta = normalizeMeta(meta, Number(latestGroup.per_page || COMPLETED_CHILD_PAGE_SIZE), latestGroup.total)
        const existingIds = new Set((latestGroup.goals || []).map((goal) => goal.id))
        const toAdd = data.filter((goal) => !existingIds.has(goal.id))

        const updatedGroup = {
            ...latestGroup,
            goals: [...latestGroup.goals, ...toAdd],
            current_page: nextMeta.current_page,
            last_page: nextMeta.last_page,
            per_page: nextMeta.per_page,
            total: nextMeta.total,
            has_more_pages: nextMeta.has_more_pages,
            loadingMore: false,
        }

        completedKidPages.value = {
            ...completedKidPages.value,
            [normalizedKidId]: updatedGroup,
        }
        goals.value = flattenCompletedKidGoals(completedKidPages.value)
    } catch (e) {
        if (requestSeq !== goalListRequestSeq) return
        const latestGroup = completedKidPages.value[normalizedKidId]
        if (!latestGroup) return
        completedKidPages.value = {
            ...completedKidPages.value,
            [normalizedKidId]: { ...latestGroup, loadingMore: false },
        }
    }
}

async function loadGoals({ page = 1, append = false } = {}) {
    const requestSeq = ++goalListRequestSeq
    const perPage = GOALS_PAGE_SIZE
    if (append) {
        loadingMoreGoals.value = true
    } else {
        loadingGoals.value = true
    }

    try {
        const { data: payload } = await axios.get('/goals/list-web', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: {
                paginate: 1,
                tab: activeTab.value,
                child_id: selectedKidId.value === 'all' ? undefined : selectedKidId.value,
                q: q.value.trim() || undefined,
                page,
                per_page: perPage,
                _ts: Date.now(),
            },
        })

        if (requestSeq !== goalListRequestSeq) return

        const { data, counts, meta, childCounts } = normalizeGoalListResponse(payload)
        const existingIds = new Set(goals.value.map((goal) => goal.id))
        const toAdd = data.filter((goal) => !existingIds.has(goal.id))
        goals.value = append ? [...goals.value, ...toAdd] : data
        completedKidPages.value = {}
        applyGoalCounts(counts)
        applyChildGoalCounts(childCounts)
        pagination.value = {
            current_page: Number(meta?.current_page || page),
            last_page: Number(meta?.last_page || page),
            per_page: Number(meta?.per_page || perPage),
            total: Number(meta?.total ?? goals.value.length),
            has_more_pages: Boolean(meta?.has_more_pages),
        }
    } catch (e) {
        if (requestSeq !== goalListRequestSeq) return
        if (!append) {
            goals.value = []
            completedKidPages.value = {}
            childGoalCounts.value = {}
            pagination.value = {
                current_page: 1,
                last_page: 1,
                per_page: perPage,
                total: 0,
                has_more_pages: false,
            }
        }
    } finally {
        if (requestSeq !== goalListRequestSeq) return
        loadingGoals.value = false
        loadingMoreGoals.value = false
    }
}

function loadMoreGoals() {
    if (!hasMoreGoals.value || loadingMoreGoals.value) return
    loadGoals({
        page: Number(pagination.value.current_page || 1) + 1,
        append: true,
    })
}

/* ---------------- Actions: goals ---------------- */
async function approve(id) {
    if (!id) return
    approvingId.value = id
    try {
        await ensureCsrf()
        await axios.post(`/goals/${id}/approve-web`, {}, { withCredentials: true })
        const g = goals.value.find(x => x.id === id)
        if (g) {
            g.status      = 'active'
            g.approved_at = new Date().toISOString()
        }
        await router.reload({ only: ['balance'] })
        await reloadGoals()
        toast(t('goals.toast.approved'))
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.approveFailed'), 'error')
    } finally {
        approvingId.value = null
    }
}

async function completeGoal(id) {
    if (!id) return
    completingId.value = id
    try {
        await ensureCsrf()
        const { data } = await axios.post(`/goals/${id}/complete-web`, {}, { withCredentials: true })
        const g = goals.value.find(x => x.id === id)
        if (g) {
            g.status       = 'completed'
            g.completed_at = new Date().toISOString()
        }
        await router.reload({ only: ['balance'] })
        await reloadGoals()
        toast(data?.message ?? t('goals.toast.completed'))
        const dailyMomentumReached = celebrateDailyMomentum(data?.daily_momentum, {
            isParent: true,
            t,
        })

        // Trigger streak update
        window.dispatchEvent(new CustomEvent('streak:updated'))

        // Check if new badges were earned and fire confetti
        const streakBadges = Array.isArray(data?.new_badges?.streak) ? data.new_badges.streak : []
        if (streakBadges.length > 0 && !dailyMomentumReached) {
            setTimeout(() => fireConfetti(), 500)
            streakBadges.forEach(badge => {
                setTimeout(() => {
                    toast(`🎖️ ${t('streak.badge.earned')} ${badge.badge_value} ${t('streak.days')}!`)
                }, 1000)
            })
        }
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.completeFailed'), 'error')
    } finally {
        completingId.value = null
    }
}

async function reopenGoal(id) {
    if (!id) return
    if (!confirm(t('goals.confirmReopen'))) return

    reopeningId.value = id
    try {
        await ensureCsrf()
        const { data } = await axios.post(`/goals/${id}/reopen-web`, {}, { withCredentials: true })
        const g = goals.value.find(x => x.id === id)
        if (g) {
            g.status = data?.goal?.status ?? 'active'
            g.completed_at = null
            g.progress_lemo = data?.goal?.progress_lemo ?? g.progress_lemo
        }
        await router.reload({ only: ['balance'] })
        await reloadGoals()
        toast(t('goals.toast.reopened', { lemo: data?.reversed_lemo ?? 0 }))
        window.dispatchEvent(new CustomEvent('streak:updated'))
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.reopenFailed'), 'error')
    } finally {
        reopeningId.value = null
    }
}

async function praiseGoal(id) {
    if (!id || praisingId.value) return
    praisingId.value = id

    try {
        await ensureCsrf()
        await axios.post(`/goals/${id}/praise-web`, {}, { withCredentials: true })

        const goal = goals.value.find(item => Number(item?.id) === Number(id))
        if (goal) {
            goal.praised_by_viewer = true
        }

        toast(t('activity.praised'))
    } catch (error) {
        toast(error?.response?.data?.message ?? t('activity.praiseError'), 'error')
    } finally {
        praisingId.value = null
    }
}

async function deleteGoal(id) {
    if (!id) return
    if (!confirm(t('goals.confirmDelete'))) return
    try {
        await ensureCsrf()
        await axios.delete(`/goals/${id}/delete-web`, { withCredentials: true })
        goals.value = goals.value.filter(g => g.id !== id)
        await reloadGoals()
        toast(t('goals.toast.deleted'))
    } catch (e1) {
        try {
            await axios.post(`/goals/${id}/delete-web`, { _method: 'DELETE' }, { withCredentials: true })
            goals.value = goals.value.filter(g => g.id !== id)
            await reloadGoals()
            toast(t('goals.toast.deleted'))
        } catch (e2) {
            const msg = e2?.response?.data?.message ?? e1?.response?.data?.message ?? t('goals.toast.deleteFailed')
            toast(msg, 'error')
        }
    }
}

/* ---------------- Multi-select actions ---------------- */
function toggleSelectMode() {
    selectMode.value = !selectMode.value
    if (!selectMode.value) selectedIds.value = new Set()
}

function toggleSelect(id) {
    const next = new Set(selectedIds.value)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    selectedIds.value = next
}

const selectableVisibleIds = computed(() =>
    filteredGoals.value
        .filter(g => (g.status ?? 'pending') !== 'completed')
        .map(g => g.id)
)

const allVisibleSelected = computed(() =>
    selectableVisibleIds.value.length > 0 &&
    selectableVisibleIds.value.every(id => selectedIds.value.has(id))
)

function toggleSelectAll() {
    if (allVisibleSelected.value) {
        selectedIds.value = new Set()
    } else {
        selectedIds.value = new Set(selectableVisibleIds.value)
    }
}

async function bulkDelete() {
    const ids = Array.from(selectedIds.value)
    if (!ids.length) return
    if (!confirm(t('goals.confirmBulkDelete', { count: ids.length }))) return
    try {
        await ensureCsrf()
        await axios.post('/goals/bulk-delete-web', { ids }, { withCredentials: true })
        goals.value = goals.value.filter(g => !selectedIds.value.has(g.id))
        await reloadGoals()
        toast(t('goals.toast.bulkDeleted', { count: ids.length }))
        selectedIds.value = new Set()
        selectMode.value = false
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.deleteFailed'), 'error')
    }
}

/* ---------------- Actions: templates ---------------- */
async function reloadTemplates() {
    try {
        const { data } = await axios.get('/goal-templates', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: { _ts: Date.now() }
        })
        goalTemplates.value = Array.isArray(data) ? data : (data?.data ?? [])
    } catch (e) {
    }
}

async function deleteTemplate(id) {
    if (!id) return
    try {
        await ensureCsrf()
        await axios.delete(`/goal-templates/${id}/delete-web`, { withCredentials: true })
        goalTemplates.value = goalTemplates.value.filter(tpl => tpl.id !== id)
        toast(t('goals.templates.toast.deleted'))
    } catch (e) {
        toast(t('goals.templates.toast.deleted'), 'error')
    }
}

async function confirmDeleteTemplate(tpl) {
    if (!tpl || !tpl.id) return
    if (!confirm(t('goals.templates.confirmDelete'))) return
    await deleteTemplate(tpl.id)
    closeTemplateMenu()
}

/* ---------------- Data reload ---------------- */
async function reloadGoals() {
    if (activeTab.value === 'completed') {
        await loadCompletedGoalsByKid()
        return
    }
    await loadGoals({ page: 1 })
}

/* pirmą kartą užkraunam šablonus */
onMounted(async () => {
    applyTabFromUrl()
    applyCreateFromUrl()
    applyInsightSuggestionFromUrl()
    if (activeTab.value === 'completed') {
        await loadCompletedGoalsByKid()
    } else {
        await loadGoals({ page: 1 })
    }
    await reloadTemplates()
    initCarousel()
    readyForGoalQueryWatch.value = true
})

onUnmounted(() => {
    clearInterval(carouselTimer)
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
        searchDebounceTimer = null
    }
})

watch(activeTab, () => {
    if (!readyForGoalQueryWatch.value) return
    selectedIds.value = new Set()
    selectMode.value = false
    if (activeTab.value === 'completed') {
        loadCompletedGoalsByKid()
        return
    }
    loadGoals({ page: 1 })
})

watch(selectedKidId, () => {
    if (!readyForGoalQueryWatch.value) return
    selectedIds.value = new Set()
    selectMode.value = false
    if (activeTab.value === 'completed') {
        loadCompletedGoalsByKid()
        return
    }
    loadGoals({ page: 1 })
})

watch(q, () => {
    if (!readyForGoalQueryWatch.value) return
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
    }
    searchDebounceTimer = setTimeout(() => {
        selectedIds.value = new Set()
        selectMode.value = false
        if (activeTab.value === 'completed') {
            loadCompletedGoalsByKid()
            return
        }
        loadGoals({ page: 1 })
    }, 250)
})
</script>

<template>
    <Head :title="t('goals.parent.title')" />

    <AppLayout look="v3">
        <div
            class="v3 v3-page hml-content-page"
            :class="{ 'goals-page--bulk': selectMode && selectedIds.size > 0 }"
        >
            <V3PageHeader :eyebrow="headerCounts" :title="t('goals.parent.title')">
                <template #actions>
                    <button type="button" class="v3-btn v3-btn-ink" @click="openCreateForKid()">
                        <PixelIcon name="plus" :size="14" />{{ t('goals.parent.newGoal') }}
                    </button>
                </template>
            </V3PageHeader>

            <!-- Filters: the kid, the state, the search -->
            <div v-if="!isOnboardingFocus" class="flex flex-wrap items-center gap-x-4 gap-y-3">
                <div v-if="kids.length" class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="v3-btn"
                        :class="selectedKidId === 'all' ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="selectedKidId === 'all' ? 'true' : 'false'"
                        @click="selectKid('all')"
                    >
                        <span>{{ t('goals.parent.allFamily') }}</span>
                        <span class="kid-chip-count v3-num">{{ familyGoalCount }}</span>
                    </button>

                    <button
                        v-for="kid in kids"
                        :key="kid.id"
                        type="button"
                        class="v3-btn kid-chip"
                        :class="Number(selectedKidId) === Number(kid.id) ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="Number(selectedKidId) === Number(kid.id) ? 'true' : 'false'"
                        @click="selectKid(kid.id)"
                    >
                        <V3Avatar :name="kid.name" :src="kid.avatar_url || ''" :tone="kidTone(kid)" :size="28" />
                        <span>{{ kid.name }}</span>
                        <span class="kid-chip-count v3-num">{{ kidGoalCount(kid.id) }}</span>
                    </button>
                </div>

                <V3Segmented v-model="activeTab" :items="segmentItems" :label="t('goals.parent.title')" />

                <input
                    v-model="q"
                    type="search"
                    :placeholder="t('goals.search')"
                    :aria-label="t('goals.search')"
                    class="v3-input"
                    style="flex: 1 1 200px; max-width: 320px"
                >
            </div>

            <!-- The first goal after onboarding -->
            <section
                v-if="isOnboardingFocus"
                class="v3-block v3-pastel v3-lemon flex flex-wrap items-end justify-between gap-4"
            >
                <div class="flex max-w-2xl flex-col items-start gap-2">
                    <span class="v3-pill v3-pill-card">{{ t('goals.parent.onboardingFocus.badge') }}</span>
                    <h2 class="v3-h2 mt-1">{{ t('goals.parent.onboardingFocus.title') }}</h2>
                    <p class="m-0 text-base">{{ t('goals.parent.onboardingFocus.body') }}</p>
                    <p v-if="onboardingFocusedGoal?.title" class="v3-card onboarding-goal m-0 break-words">
                        {{ onboardingFocusedGoal.title }}
                    </p>
                </div>
                <button
                    v-if="onboardingFocusedGoalId"
                    type="button"
                    class="v3-btn v3-btn-ink"
                    @click="jumpToOnboardingGoal"
                >
                    {{ t('goals.parent.onboardingFocus.cta') }}
                </button>
            </section>

            <!-- Goals + side column -->
            <div class="v3-cols hml-content-layout">
                <div class="v3-cols-main">
                    <!-- Lemon is whatever needs the parent; the display counts it. -->
                    <section
                        v-if="showNeeds"
                        class="v3-block v3-pastel v3-lemon flex flex-col gap-[18px]"
                        :aria-label="t('dashboard.v3.needsYou')"
                    >
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                            <LedDisplay :show="needsCount" :size="96" />
                            <div class="flex min-w-0 flex-col gap-1.5" style="flex: 1 1 240px">
                                <span class="v3-small" style="font-weight: 700">{{ t('dashboard.v3.needsYou') }}</span>
                                <h2 class="v3-h2">
                                    {{ t('dashboard.v3.needsYouTitle', { count: needsCount }, needsCount) }}
                                </h2>
                            </div>
                            <!-- With nothing but waiting goals in view the list below has no heading to carry this. -->
                            <button
                                v-if="!isOnboardingFocus && pendingRows.length && !listGroups.length"
                                type="button"
                                class="v3-btn v3-btn-sm"
                                :class="selectMode ? 'v3-btn-ink' : 'v3-btn-line'"
                                :aria-pressed="selectMode ? 'true' : 'false'"
                                @click="toggleSelectMode"
                            >
                                {{ selectMode ? t('goals.cancelSelect') : t('goals.select') }}
                            </button>
                        </div>

                        <div v-if="pendingRows.length" class="flex flex-col gap-2">
                            <div
                                v-for="{ goal: g, group } in pendingRows"
                                :key="g.id"
                                :data-goal-id="g.id"
                                class="goal-slot goal-slot--needs"
                                :class="{ 'goal-slot--highlighted': highlightedGoalId === g.id }"
                            >
                                <GoalCardParent
                                    :goal="g"
                                    :approving-id="approvingId"
                                    :completing-id="completingId"
                                    :reopening-id="reopeningId"
                                    :praising-id="praisingId"
                                    :show-child-name="true"
                                    :select-mode="selectMode"
                                    :selected="selectedIds.has(g.id)"
                                    @approve="approve"
                                    @complete="completeGoal"
                                    @reopen="reopenGoal"
                                    @praise="praiseGoal"
                                    @edit="openEdit"
                                    @delete="deleteGoal"
                                    @toggle-select="toggleSelect"
                                >
                                    <template #avatar>
                                        <V3Avatar
                                            :name="group.name || ''"
                                            :src="group.avatar_url || ''"
                                            :tone="kidTone({ id: group.id, name: group.name })"
                                            :size="36"
                                        />
                                    </template>
                                </GoalCardParent>
                            </div>
                        </div>

                        <button
                            v-else-if="activeTab !== 'pending'"
                            type="button"
                            class="v3-btn v3-btn-soft self-start"
                            @click="activeTab = 'pending'"
                        >
                            {{ t('dashboard.quickApprovals.viewGoals') }}<PixelIcon name="next" :size="12" />
                        </button>
                    </section>

                    <div v-if="showListSkeleton" class="flex flex-col gap-2.5" aria-hidden="true">
                        <div v-for="i in 4" :key="i" class="v3-skel" style="height: 64px; border-radius: 20px" />
                    </div>

                    <!-- Empty -->
                    <template v-else-if="!groupedByKid.length">
                        <EmptyState
                            look="v3"
                            icon="check"
                            tone="lemon"
                            :title="goals.length === 0 ? t('goals.empty.firstTitle') : t('goals.empty.title')"
                            :description="goals.length === 0 ? t('goals.empty.firstLead') : t('goals.empty.lead')"
                        >
                            <div v-if="goals.length === 0" class="mt-2 flex max-w-md flex-col gap-2 text-left">
                                <span class="v3-label flex items-center gap-2">
                                    <PixelIcon name="bulb" :size="16" />{{ t('goals.empty.starterTitle') }}
                                </span>
                                <ul class="v3-muted m-0 flex list-disc flex-col gap-1.5 pl-5 text-[15px]">
                                    <li>{{ t('goals.empty.starterHint1') }}</li>
                                    <li>{{ t('goals.empty.starterHint2') }}</li>
                                </ul>
                            </div>

                            <button type="button" class="v3-btn v3-btn-ink mt-2" @click="openCreateForKid()">
                                <PixelIcon name="plus" :size="14" />{{ t('goals.parent.newForKid') }}
                            </button>
                        </EmptyState>

                        <section
                            v-if="goals.length === 0 && starterPacks.length"
                            class="v3-block v3-pastel v3-lilac flex flex-col gap-4"
                        >
                            <div class="flex max-w-2xl flex-col items-start gap-2">
                                <h2 class="v3-h2">{{ t('starterPacks.sectionTitle') }}</h2>
                                <p class="m-0 text-base">{{ t('starterPacks.emptyGoalsLead') }}</p>
                            </div>
                            <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,15rem),1fr))] gap-3">
                                <StarterPackCard
                                    v-for="pack in starterPacks"
                                    :key="pack.id"
                                    :pack="pack"
                                    tone="v3"
                                    :busy="installingStarterPackId === pack.id"
                                    @install="installStarterPack"
                                />
                            </div>
                        </section>
                    </template>

                    <!-- The list of the tab, a kid after a kid -->
                    <div v-else-if="listGroups.length || filteredGoals.length" class="flex flex-col gap-4">
                        <div v-if="listGroups.length" class="flex flex-wrap items-center justify-between gap-3">
                            <h2 class="v3-h2">{{ activeTabLabel }}</h2>
                            <div class="flex items-center gap-3">
                                <span class="v3-muted v3-num text-base font-semibold">{{ tabCounts[activeTab] }}</span>
                                <button
                                    v-if="!isOnboardingFocus"
                                    type="button"
                                    class="v3-btn v3-btn-sm"
                                    :class="selectMode ? 'v3-btn-ink' : 'v3-btn-line'"
                                    :aria-pressed="selectMode ? 'true' : 'false'"
                                    @click="toggleSelectMode"
                                >
                                    {{ selectMode ? t('goals.cancelSelect') : t('goals.select') }}
                                </button>
                            </div>
                        </div>

                        <div v-if="listGroups.length" class="v3-card goal-list">
                            <template v-for="group in listGroups" :key="group.id">
                                <div class="goal-group-head">
                                    <h3 class="v3-eyebrow m-0 min-w-0 break-words">{{ group.name }}</h3>
                                    <span class="v3-muted v3-small shrink-0">{{ goalCountLabel(totalForKidGroup(group)) }}</span>
                                </div>

                                <div
                                    v-for="g in group.rows"
                                    :key="g.id"
                                    :data-goal-id="g.id"
                                    class="goal-slot"
                                    :class="{ 'goal-slot--highlighted': highlightedGoalId === g.id }"
                                >
                                    <GoalCardParent
                                        :goal="g"
                                        :approving-id="approvingId"
                                        :completing-id="completingId"
                                        :reopening-id="reopeningId"
                                        :praising-id="praisingId"
                                        :show-child-name="false"
                                        :select-mode="selectMode"
                                        :selected="selectedIds.has(g.id)"
                                        @approve="approve"
                                        @complete="completeGoal"
                                        @reopen="reopenGoal"
                                        @praise="praiseGoal"
                                        @edit="openEdit"
                                        @delete="deleteGoal"
                                        @toggle-select="toggleSelect"
                                    >
                                        <template #avatar>
                                            <V3Avatar
                                                :name="group.name || ''"
                                                :src="group.avatar_url || ''"
                                                :tone="kidTone({ id: group.id, name: group.name })"
                                                :size="32"
                                            />
                                        </template>
                                    </GoalCardParent>
                                </div>

                                <div
                                    v-if="activeTab === 'completed' && totalForKidGroup(group)"
                                    class="goal-group-foot"
                                >
                                    <span class="v3-muted v3-small">
                                        {{ t('goals.pagination.showing', { shown: group.goals.length, total: totalForKidGroup(group) }) }}
                                    </span>
                                    <button
                                        v-if="group.has_more_pages"
                                        type="button"
                                        class="v3-btn v3-btn-line v3-btn-sm"
                                        :disabled="group.loadingMore"
                                        @click="loadMoreCompletedForKid(group.id)"
                                    >
                                        {{ t('goals.pagination.loadMore') }}
                                    </button>
                                </div>
                            </template>
                        </div>

                        <div
                            v-if="activeTab !== 'completed' && filteredGoals.length"
                            class="flex flex-col items-center gap-3"
                        >
                            <p class="v3-muted v3-small m-0">
                                {{ t('goals.pagination.showingAny', { shown: shownGoalsCount, total: totalGoalsCount }) }}
                            </p>
                            <button
                                v-if="hasMoreGoals"
                                type="button"
                                class="v3-btn v3-btn-line"
                                :disabled="loadingMoreGoals"
                                @click="loadMoreGoals"
                            >
                                {{ t('goals.pagination.loadMoreAny') }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Side: what goes with the goals -->
                <aside v-if="!isOnboardingFocus" class="v3-cols-side hml-context-panels">
                    <!-- Premium: routines for a family that keeps making the same goals -->
                    <section v-if="goalsPremiumPromptVisible" class="v3-card flex flex-col items-start gap-2.5 p-[18px]">
                        <div class="flex w-full items-start justify-between gap-2">
                            <span class="v3-pill v3-pastel v3-lemon">
                                <PixelIcon name="crown" :size="12" />{{ t('dashboard.premium.badge') }}
                            </span>
                            <button
                                type="button"
                                class="v3-btn v3-btn-round side-dismiss"
                                :aria-label="t('dashboard.premium.dismiss')"
                                :title="t('dashboard.premium.dismiss')"
                                @click="dismissGoalsPremiumPrompt"
                            >
                                <PixelIcon name="close" :size="14" />
                            </button>
                        </div>
                        <h3 class="v3-h3">{{ t('goals.parent.premiumPrompt.title') }}</h3>
                        <p class="v3-muted m-0 text-[15px]">{{ t('goals.parent.premiumPrompt.body') }}</p>
                        <a href="/scheduled-goals" class="v3-btn v3-btn-ink v3-btn-wrap mt-1">
                            {{ t('goals.parent.premiumPrompt.cta') }}
                        </a>
                    </section>

                    <section v-if="scheduledGoalsLockVisible" class="v3-card flex flex-col items-start gap-2.5 p-[18px]">
                        <div class="flex w-full items-start justify-between gap-2">
                            <span class="v3-pill v3-pastel v3-lemon">
                                <PixelIcon name="crown" :size="12" />{{ t('dashboard.premium.badge') }}
                            </span>
                            <button
                                type="button"
                                class="v3-btn v3-btn-round side-dismiss"
                                :aria-label="t('dashboard.premium.dismiss')"
                                :title="t('dashboard.premium.dismiss')"
                                @click="dismissScheduledGoalsLock"
                            >
                                <PixelIcon name="close" :size="14" />
                            </button>
                        </div>
                        <h3 class="v3-h3">{{ t('scheduledGoals.premiumSoon.title', 'Premium soon') }}</h3>
                        <p class="v3-muted m-0 text-[15px]">
                            {{ t('scheduledGoals.premiumSoon.body', 'Scheduled goals will be available with premium.') }}
                        </p>
                        <Link href="/premium?entry=goals_scheduled_goals_lock" class="v3-btn v3-btn-line v3-btn-sm mt-1">
                            {{ t('menu.premiumSettings') }}
                        </Link>
                    </section>

                    <!-- Scheduled goals (Premium only) -->
                    <section v-if="isPremium" class="v3-card flex flex-col overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-2 px-[18px] pt-4">
                            <h3 class="v3-h3">{{ t('scheduledGoals.title', 'Scheduled Goals') }}</h3>
                            <span class="v3-pill v3-pastel v3-lemon">
                                <PixelIcon name="crown" :size="12" />{{ t('goals.kid.streakBonus.badgePremium') }}
                            </span>
                        </div>
                        <p class="v3-muted m-0 px-[18px] pb-3 pt-1.5 text-sm">
                            {{ t('scheduledGoals.sidebar.lead', 'Recurring goals that create automatically') }}
                        </p>

                        <p v-if="!scheduledGoals.length" class="v3-muted m-0 px-[18px] pb-3 text-sm">
                            {{ t('scheduledGoals.sidebar.empty', 'No scheduled goals yet. Create one to start recurring goals.') }}
                        </p>

                        <template v-else>
                            <div
                                v-for="sg in scheduledGoals"
                                :key="sg.id"
                                class="v3-li v3-li-top"
                                style="min-height: 64px"
                            >
                                <span class="v3-icon-tile v3-pastel v3-mint"><PixelIcon name="loop" :size="22" /></span>
                                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="break-words text-base font-semibold leading-tight">{{ sg.title }}</span>
                                    <span class="v3-muted text-[13px] leading-snug">{{ scheduledGoalMeta(sg) }}</span>
                                </div>
                                <span class="v3-amt text-[15px]">{{ sg.target_lemo }}<LemoIcon /></span>
                            </div>
                        </template>

                        <div class="v3-li v3-li-top flex-wrap justify-between">
                            <Link href="/scheduled-goals" class="v3-link">
                                {{ t('actions.manageAll', 'Manage') }}
                            </Link>
                            <Link href="/scheduled-goals" class="v3-btn v3-btn-line v3-btn-sm">
                                {{ scheduledGoals.length ? t('scheduledGoals.viewAll', 'View All') : t('scheduledGoals.createFirst', 'Create') }}
                            </Link>
                        </div>
                    </section>

                    <!-- Ideas: one at a time -->
                    <section class="v3-card flex flex-col gap-3 p-[18px]">
                        <div class="flex flex-wrap items-center justify-between gap-x-3">
                            <h3 class="v3-h3">{{ t('suggestions.browser.title') }}</h3>
                            <button type="button" class="v3-link" @click="showSuggestionBrowser = true">
                                {{ t('suggestions.browser.browseAll') }}<PixelIcon name="next" :size="12" />
                            </button>
                        </div>

                        <div v-if="carouselItems.length" class="idea-stage">
                            <TransitionGroup
                                :enter-from-class="carouselDirection > 0 ? 'translate-x-full opacity-0' : '-translate-x-full opacity-0'"
                                enter-active-class="transition-all duration-400 ease-out absolute inset-0"
                                enter-to-class="translate-x-0 opacity-100"
                                :leave-from-class="'translate-x-0 opacity-100'"
                                leave-active-class="transition-all duration-400 ease-out absolute inset-0"
                                :leave-to-class="carouselDirection > 0 ? '-translate-x-full opacity-0' : 'translate-x-full opacity-0'"
                            >
                                <div
                                    v-for="(item, idx) in carouselItems"
                                    v-show="idx === carouselIndex"
                                    :key="item.title"
                                    class="flex h-full w-full items-start gap-3"
                                >
                                    <span class="v3-icon-tile v3-pastel v3-lilac" style="width: 36px; height: 36px; border-radius: 12px">
                                        <PixelIcon name="bulb" :size="18" />
                                    </span>
                                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                                        <div class="line-clamp-2 text-base font-semibold leading-tight">{{ item.title }}</div>
                                        <div class="v3-muted line-clamp-1 text-[13px]">{{ item.description }}</div>
                                        <div class="mt-1 flex items-center justify-between gap-2">
                                            <span class="v3-amt text-sm">+{{ item.target_lemo }}<LemoIcon /></span>
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-line v3-btn-sm"
                                                :disabled="!kids.length"
                                                @click="onSuggestionSelected(item)"
                                            >
                                                {{ t('suggestions.browser.use') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </TransitionGroup>
                        </div>

                        <div v-if="carouselItems.length > 1" class="flex justify-center gap-1.5">
                            <button
                                v-for="(_, idx) in carouselItems"
                                :key="idx"
                                type="button"
                                class="idea-dot"
                                :class="{ 'idea-dot--on': idx === carouselIndex }"
                                :aria-label="`${idx + 1} / ${carouselItems.length}`"
                                :aria-pressed="idx === carouselIndex ? 'true' : 'false'"
                                @click="carouselDirection = idx > carouselIndex ? 1 : -1; carouselIndex = idx"
                            />
                        </div>
                    </section>

                    <!-- Templates. No clipping here: a row's menu opens over the card's edge. -->
                    <section class="v3-card flex flex-col">
                        <div class="flex flex-wrap items-center justify-between gap-2 px-[18px] pt-3">
                            <h3 class="v3-h3">{{ t('goals.templates.title') }}</h3>
                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="openCreateTemplate">
                                <PixelIcon name="plus" :size="12" />{{ t('goals.templates.new') }}
                            </button>
                        </div>
                        <p class="v3-muted m-0 px-[18px] pb-3 pt-1.5 text-sm">{{ t('goals.templates.lead') }}</p>

                        <p v-if="!goalTemplates.length" class="v3-muted m-0 px-[18px] pb-4 text-sm">
                            {{ t('goals.templates.empty') }}
                        </p>

                        <template v-else>
                            <div
                                v-for="(tpl, idx) in paginatedGoalTemplates"
                                :key="tpl.id"
                                class="v3-li v3-li-top"
                                style="align-items: flex-start"
                            >
                                <span class="template-number v3-num">{{ goalTemplateRangeStart + idx }}</span>
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <div class="break-words text-base font-semibold leading-tight">{{ tpl.title }}</div>
                                    <div v-if="tpl.description" class="v3-muted line-clamp-2 text-[13px]">{{ tpl.description }}</div>
                                    <div class="mt-1 flex items-center justify-between gap-2">
                                        <span class="v3-amt text-sm">+{{ tpl.target_lemo }}<LemoIcon /></span>
                                        <div class="flex items-center gap-1">
                                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="useTemplateParent(tpl)">
                                                {{ t('goals.kid.suggestions.use') }}
                                            </button>

                                            <div class="relative shrink-0">
                                                <button
                                                    type="button"
                                                    class="v3-btn v3-btn-round"
                                                    :aria-label="t('actions.more')"
                                                    :title="t('actions.more')"
                                                    :aria-expanded="openTemplateMenuId === tpl.id ? 'true' : 'false'"
                                                    @click.stop="toggleTemplateMenu(tpl.id)"
                                                >
                                                    <PixelIcon name="more" :size="16" />
                                                </button>

                                                <div v-if="openTemplateMenuId === tpl.id" class="v3-card v3-popover v3-rowmenu">
                                                    <button type="button" class="v3-menu-item" @click.stop="openEditTemplate(tpl)">
                                                        <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                                                    </button>
                                                    <button type="button" class="v3-menu-item v3-danger" @click.stop="confirmDeleteTemplate(tpl)">
                                                        <PixelIcon name="bin" :size="14" />{{ t('actions.delete') }}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div
                            v-if="goalTemplates.length > GOAL_TEMPLATES_PAGE_SIZE"
                            class="v3-li v3-li-top justify-between"
                        >
                            <span class="v3-muted v3-small">
                                {{ t('goals.templates.pagination.status', { from: goalTemplateRangeStart, to: goalTemplateRangeEnd, total: goalTemplates.length }) }}
                            </span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-soft v3-btn-round"
                                    :aria-label="t('goals.templates.pagination.previous')"
                                    :disabled="goalTemplatePage <= 1"
                                    @click="previousGoalTemplatePage"
                                >
                                    <PixelIcon name="back" :size="14" />
                                </button>
                                <span class="v3-num v3-small min-w-10 text-center">{{ goalTemplatePage }} / {{ goalTemplateTotalPages }}</span>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-soft v3-btn-round"
                                    :aria-label="t('goals.templates.pagination.next')"
                                    :disabled="goalTemplatePage >= goalTemplateTotalPages"
                                    @click="nextGoalTemplatePage"
                                >
                                    <PixelIcon name="next" :size="14" />
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Streak bonus, on peach (the colour of the streak) -->
                    <section v-if="isPremium || streakBonusLockVisible" class="v3-tile v3-pastel v3-peach">
                        <template v-if="isPremium">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="v3-h3 flex items-center gap-2">
                                    <StreakFlame
                                        :lit="streakConfig.enabled"
                                        :size="20"
                                        :label="streakConfig.enabled ? t('goals.kid.streakBonus.badgeActive') : t('goals.kid.streakBonus.badgePremium')"
                                    />{{ t('goals.kid.streakBonus.title') }}
                                </h3>
                                <span class="v3-pill" :class="streakConfig.enabled ? 'streak-pill--on' : 'v3-pill-card'">
                                    {{ streakConfig.enabled
                                        ? t('goals.kid.streakBonus.badgeActive')
                                        : t('goals.kid.streakBonus.badgePremium') }}
                                </span>
                            </div>
                            <p class="m-0 text-[15px] font-medium">{{ t('goals.kid.streakBonus.activeLead') }}</p>
                            <div class="flex flex-col gap-0.5 text-sm font-semibold">
                                <span>{{ t('goals.kid.streakBonus.milestoneLabel', { days: streakConfig.milestone }) }}</span>
                                <span>
                                    {{ t('goals.kid.streakBonus.bonusLabel') }}
                                    <strong class="v3-num font-extrabold">
                                        {{ streakConfig.type === 'fixed'
                                            ? t('goals.kid.streakBonus.bonusFixed', { value: streakConfig.value })
                                            : t('goals.kid.streakBonus.bonusPercent', { value: streakConfig.value }) }}
                                    </strong>
                                </span>
                            </div>
                            <Link href="/settings" class="v3-btn v3-btn-soft v3-btn-sm mt-1 self-start">
                                <PixelIcon name="gear" :size="14" />{{ t('actions.modify') }}
                            </Link>
                        </template>

                        <template v-else>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="v3-h3 flex min-h-[28px] items-center gap-2">
                                    <StreakFlame :lit="false" :size="20" :label="t('goals.kid.streakBonus.badgePremium')" />
                                    {{ t('goals.kid.streakBonus.title') }}
                                </h3>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-round side-dismiss"
                                    :aria-label="t('dashboard.premium.dismiss')"
                                    :title="t('dashboard.premium.dismiss')"
                                    @click="dismissStreakBonusLock"
                                >
                                    <PixelIcon name="close" :size="14" />
                                </button>
                            </div>
                            <p class="m-0 text-[15px] font-medium">{{ t('goals.kid.streakBonus.premiumLead') }}</p>
                            <Link href="/premium?entry=goals_streak_bonus_lock" class="v3-btn v3-btn-soft v3-btn-sm mt-1 self-start">
                                <PixelIcon name="crown" :size="12" />{{ t('menu.premiumSettings') }}
                            </Link>
                        </template>
                    </section>
                </aside>
            </div>
        </div>

        <!-- Floating bulk-action bar. It leaves the page's .v3 scope, so it carries the class itself. -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="translate-y-full opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="translate-y-full opacity-0"
            >
                <div
                    v-if="selectMode && selectedIds.size > 0"
                    class="v3 v3-card v3-popover goal-bulk-actions fixed z-50 flex flex-wrap items-center justify-center gap-2 px-3 py-3 sm:gap-3 sm:px-5"
                >
                    <span class="v3-num v3-label w-full text-center sm:w-auto">
                        {{ selectedIds.size }}
                    </span>

                    <button
                        type="button"
                        class="v3-btn v3-btn-line max-w-full flex-1 sm:flex-none"
                        @click="toggleSelectAll"
                    >
                        {{ allVisibleSelected ? t('goals.deselectAll') : t('goals.selectAll') }}
                    </button>

                    <button
                        type="button"
                        class="v3-btn v3-btn-ink max-w-full flex-1 sm:flex-none"
                        @click="bulkDelete"
                    >
                        <PixelIcon name="bin" :size="14" />{{ t('goals.deleteSelected') }}
                    </button>

                    <button
                        type="button"
                        class="v3-btn max-w-full flex-1 sm:flex-none"
                        @click="toggleSelectMode"
                    >
                        {{ t('goals.cancelSelect') }}
                    </button>
                </div>
            </Transition>
        </Teleport>

        <!-- Goal modal -->
        <NewGoalModal
            v-model:open="showNewModal"
            :kids="kids"
            :selectedChildId="selectedKidForNew"
            :goal="editingGoal"
            @saved="onSavedParent"
            @close="closeModalParent"
        />

        <!-- Suggestion browser modal -->
        <GoalSuggestionBrowserModal
            v-model:open="showSuggestionBrowser"
            @select="onSuggestionSelected"
        />

        <!-- Template modal -->
        <GoalTemplateModal
            v-model:open="showTemplateModal"
            :template="editingTemplate"
            @saved="onTemplateSaved"
            @close="onTemplateModalClosed"
        />
    </AppLayout>
</template>

<style scoped>
/* Room for the bulk-action bar while it is up. */
.goals-page--bulk { padding-bottom: 13rem; }

@media (min-width: 640px) {
    .goals-page--bulk { padding-bottom: 8rem; }
}

.goal-bulk-actions {
    right: max(1rem, var(--hml-safe-area-right, 0px));
    bottom: calc(1rem + var(--hml-safe-area-bottom, 0px));
    left: max(1rem, var(--hml-safe-area-left, 0px));
    width: fit-content;
    max-width: calc(100% - max(1rem, var(--hml-safe-area-left, 0px)) - max(1rem, var(--hml-safe-area-right, 0px)));
    margin-inline: auto;
    border-radius: 24px;
}

.line-clamp-1 {
    display: -webkit-box;
    -webkit-line-clamp: 1;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* A kid's chip: the avatar sits close to the left edge. */
.kid-chip { padding: 0 16px 0 8px; }
.kid-chip-count { font-size: 13px; opacity: 0.7; }

.onboarding-goal { padding: 8px 14px; border-radius: 16px; font-size: 15px; font-weight: 700; }

/* The list: rows in one card, a kid after a kid. The card does not clip, so a
   row's menu can open over its edge. */
.goal-list { display: flex; flex-direction: column; }
.goal-list > * + * { border-top: 1px solid rgb(var(--v3-line)); }
.goal-list > .goal-group-head + .goal-slot { border-top: 0; }
.goal-list > .goal-slot:last-child { border-radius: 0 0 27px 27px; }

.goal-group-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 18px 4px;
}

.goal-group-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 12px;
    min-height: 56px;
    padding: 6px 12px 6px 18px;
}

/* The goal a link points at (?goal=) gets the focus colour around it. */
.goal-slot--highlighted { outline: 3px solid #FFD94D; outline-offset: -3px; border-radius: 18px; }
.goal-slot--needs { border-radius: 20px; }
.goal-slot--needs.goal-slot--highlighted { outline-offset: 2px; border-radius: 20px; }

/* A close button in the corner of a side card, without pushing the card's padding out. */
.side-dismiss { flex: none; margin: -10px -10px -10px 0; }

.streak-pill--on { background-color: #151515; color: #FBF8F1; }

.idea-stage { position: relative; height: 7.5rem; overflow: hidden; }

.idea-dot {
    width: 8px;
    height: 8px;
    padding: 0;
    border: 0;
    border-radius: 2px;
    background-color: rgb(var(--v3-text) / 0.16);
    cursor: pointer;
}
.idea-dot--on { width: 16px; background-color: rgb(var(--v3-text)); }

.template-number {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border-radius: 9px;
    background-color: rgb(var(--v3-text) / 0.08);
    font-size: 13px;
    font-weight: 700;
}
</style>
