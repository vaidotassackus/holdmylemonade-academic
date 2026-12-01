<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import NewGoalModal from '@/Pages/Goals/Partials/NewGoalModal.vue'
import GoalSuggestionBrowserModal from '@/Pages/Goals/Partials/GoalSuggestionBrowserModal.vue'
import GoalCard from '@/Pages/Goals/Partials/GoalCard.vue'
import EmptyState from '@/Components/EmptyState.vue'
import axios from 'axios'
import { toast } from '@/utils/toast'
import SavingGoalHeader from '@/Components/SavingGoalHeader.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import StreakFlame from '@/Components/V3/StreakFlame.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import V3Segmented from '@/Components/V3/V3Segmented.vue'
import { useGoalSuggestionCatalog } from '@/composables/useGoalSuggestionCatalog'
import { usePremiumState } from '@/composables/usePremiumState'

const { t } = useI18n()
const page = usePage()
const user = computed(() => page.props?.auth?.user ?? null)
const family = computed(() => page.props?.auth?.family ?? null)
const savingGoal = computed(() => page.props?.savingGoal ?? null)
const { effectiveIsPremium } = usePremiumState()
const isPremium = computed(() => effectiveIsPremium.value)

const streakData = ref({ current_streak: 0 })
const streakConfig = computed(() => ({
    enabled: family.value?.streak_bonus_enabled ?? false,
    type: family.value?.streak_bonus_type ?? 'percent',
    value: family.value?.streak_bonus_value ?? 10,
    milestone: family.value?.streak_bonus_milestone ?? 7,
}))

/* ---------------- Goal templates (shared by kid/parent) ---------------- */
const goalTemplates = ref([])
const loadingTemplates = ref(true)
const GOAL_TEMPLATES_PAGE_SIZE = 10
const goalTemplatePage = ref(1)
const goalTemplateTotalPages = computed(() => Math.max(1, Math.ceil(goalTemplates.value.length / GOAL_TEMPLATES_PAGE_SIZE)))
const goalTemplateRangeStart = computed(() => goalTemplates.value.length ? ((goalTemplatePage.value - 1) * GOAL_TEMPLATES_PAGE_SIZE) + 1 : 0)
const goalTemplateRangeEnd = computed(() => Math.min(goalTemplatePage.value * GOAL_TEMPLATES_PAGE_SIZE, goalTemplates.value.length))
const paginatedGoalTemplates = computed(() => {
    const start = (goalTemplatePage.value - 1) * GOAL_TEMPLATES_PAGE_SIZE

    return goalTemplates.value.slice(start, start + GOAL_TEMPLATES_PAGE_SIZE)
})

function setGoalTemplatePage(page) {
    goalTemplatePage.value = Math.min(Math.max(1, page), goalTemplateTotalPages.value)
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

/* ---------------- Suggestion browser + carousel ---------------- */
const showSuggestionBrowser = ref(false)
const { randomSuggestions } = useGoalSuggestionCatalog()
const carouselItems = ref([])
const carouselIndex = ref(0)
const carouselDirection = ref(1)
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
        title: s.title,
        description: s.description,
        target_lemo: s.target_lemo,
        status: 'pending'
    }
    showNewModal.value = true
}

/* ---------------- State ---------------- */
const goals = ref([])
const loading = ref(true)

const showNewModal = ref(false)
const editingGoal = ref(null)

const tabs = [
    { key: 'pending',   labelKey: 'goals.tabs.pending' },
    { key: 'active',    labelKey: 'goals.tabs.active' },
    { key: 'completed', labelKey: 'goals.tabs.completed' },
    { key: 'all',       labelKey: 'goals.tabs.all' }
]
const activeTab = ref('active')
const q = ref('')
const tabKeys = new Set(tabs.map(t => t.key))
const goalCounts = ref({ pending: 0, active: 0, completed: 0, all: 0 })
const GOALS_PAGE_SIZE = 12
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
const createQueryKeys = ['create', 'title', 'description', 'lemo', 'target_lemo', 'child_id', 'source']

function applyTabFromUrl() {
    try {
        const query = (page.url || '').split('?')[1] || ''
        const params = new URLSearchParams(query)
        const tab = params.get('tab')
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

function applyCreateFromUrl() {
    try {
        const query = (page.url || '').split('?')[1] || ''
        const params = new URLSearchParams(query)
        const createRaw = String(params.get('create') || '').trim().toLowerCase()
        const shouldOpen = ['1', 'true', 'yes'].includes(createRaw)

        if (!shouldOpen) return

        const title = String(params.get('title') || '').trim()
        const description = String(params.get('description') || '').trim()
        const targetLemoRaw = parsePositiveInt(params.get('lemo') ?? params.get('target_lemo'), 1)
        const targetLemo = Math.min(10000, Math.max(1, Number(targetLemoRaw || 1)))

        editingGoal.value = {
            title,
            description,
            target_lemo: targetLemo,
            status: 'pending',
        }
        showNewModal.value = true

        clearCreateQueryParams()
    } catch {}
}

/* ---------------- Helpers ---------------- */
function statusOf(g) {
    return g?.status ?? 'pending'
}


const tabCounts = computed(() => {
    const pending = Number(goalCounts.value.pending || 0)
    const active = Number(goalCounts.value.active || 0)
    const completed = Number(goalCounts.value.completed || 0)
    const all = Number(goalCounts.value.all || pending + active + completed)
    return { pending, active, completed, all }
})

const filteredGoals = computed(() => {
    const query = q.value.trim().toLowerCase()
    const now = new Date()

    let list = goals.value.filter(g => {
        const okTab = activeTab.value === 'all' ? true : statusOf(g) === activeTab.value
        const hay   = `${g.title ?? ''} ${g.description ?? ''}`.toLowerCase()
        const okSearch = !query || hay.includes(query)
        return okTab && okSearch
    })

    if (activeTab.value === 'active') {
        list = [...list].sort((a, b) => {
            const da = a.deadline_at ? new Date(a.deadline_at) : null
            const db = b.deadline_at ? new Date(b.deadline_at) : null
            if (da && db) {
                const aOverdue = da < now
                const bOverdue = db < now
                if (aOverdue && !bOverdue) return -1
                if (!aOverdue && bOverdue) return 1
                return da - db
            }
            if (da && !db) return -1
            if (!da && db) return 1
            const ca = a.created_at ? new Date(a.created_at) : 0
            const cb = b.created_at ? new Date(b.created_at) : 0
            return ca - cb
        })
    } else {
        list = [...list].sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
    }

    return list
})

const hasMoreGoals = computed(() => Boolean(pagination.value.has_more_pages))
const shownGoalsCount = computed(() => filteredGoals.value.length)
const totalGoalsCount = computed(() => Number(pagination.value.total || shownGoalsCount.value))
const paginationShowingKey = computed(() =>
    activeTab.value === 'completed' ? 'goals.pagination.showing' : 'goals.pagination.showingAny',
)
const paginationLoadMoreKey = computed(() =>
    activeTab.value === 'completed' ? 'goals.pagination.loadMore' : 'goals.pagination.loadMoreAny',
)

function loadMoreGoals() {
    if (!hasMoreGoals.value || loadingMoreGoals.value) return
    loadGoals({
        page: Number(pagination.value.current_page || 1) + 1,
        append: true,
    })
}

/* ---------------- API: goals ---------------- */
function normalizeGoalListResponse(payload) {
    const data = Array.isArray(payload) ? payload : (Array.isArray(payload?.data) ? payload.data : [])
    const counts = (!Array.isArray(payload) && payload?.counts && typeof payload.counts === 'object')
        ? payload.counts
        : null
    const meta = (!Array.isArray(payload) && payload?.meta && typeof payload.meta === 'object')
        ? payload.meta
        : null

    return { data, counts, meta }
}

async function loadGoals({ page = 1, append = false } = {}) {
    const requestSeq = ++goalListRequestSeq
    const perPage = GOALS_PAGE_SIZE

    if (append) {
        loadingMoreGoals.value = true
    } else {
        loading.value = true
    }

    try {
        const { data: payload } = await axios.get('/goals/list-web', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: {
                paginate: 1,
                tab: activeTab.value,
                q: q.value.trim() || undefined,
                page,
                per_page: perPage,
                _ts: Date.now(),
            },
        })

        if (requestSeq !== goalListRequestSeq) return

        const { data, counts, meta } = normalizeGoalListResponse(payload)

        if (append) {
            const existingIds = new Set(goals.value.map((goal) => goal.id))
            const toAdd = data.filter((goal) => !existingIds.has(goal.id))
            goals.value = [...goals.value, ...toAdd]
        } else {
            goals.value = data
        }

        if (counts) {
            goalCounts.value = {
                pending: Number(counts.pending || 0),
                active: Number(counts.active || 0),
                completed: Number(counts.completed || 0),
                all: Number(counts.all || 0),
            }
        }

        if (meta) {
            pagination.value = {
                current_page: Number(meta.current_page || 1),
                last_page: Number(meta.last_page || 1),
                per_page: Number(meta.per_page || perPage),
                total: Number(meta.total || goals.value.length),
                has_more_pages: Boolean(meta.has_more_pages),
            }
        } else {
            pagination.value = {
                current_page: 1,
                last_page: 1,
                per_page: perPage,
                total: goals.value.length,
                has_more_pages: false,
            }
        }
    } catch (e) {
        if (requestSeq !== goalListRequestSeq) return
        if (!append) {
            goals.value = []
            pagination.value = {
                current_page: 1,
                last_page: 1,
                per_page,
                total: 0,
                has_more_pages: false,
            }
        }
    } finally {
        if (requestSeq !== goalListRequestSeq) return
        loading.value = false
        loadingMoreGoals.value = false
    }
}

/* ---------------- API: goal templates ---------------- */
async function loadGoalTemplates() {
    loadingTemplates.value = true
    try {
        const { data } = await axios.get('/goal-templates/list-web', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: { _ts: Date.now() }
        })
        goalTemplates.value = Array.isArray(data) ? data : (data?.data ?? [])
    } catch (e) {
        goalTemplates.value = []
    } finally {
        loadingTemplates.value = false
    }
}

let isFetchingKidStreakData = false
let pendingKidStreakUserId = null

async function fetchStreakData() {
    if (!user.value || user.value.role !== 'kid') {
        streakData.value = { current_streak: 0 }
        return
    }

    const userId = user.value.id

    // If already fetching, queue this user ID
    if (isFetchingKidStreakData) {
        pendingKidStreakUserId = userId
        return
    }

    isFetchingKidStreakData = true

    try {
        const { data } = await axios.get(`/streaks-web?_=${Date.now()}&uid=${userId}`, {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
        })

        // Only update if we're still on the same user
        if (user.value?.id === userId) {
            streakData.value = data ?? { current_streak: 0 }
        }
    } catch (e) {
        streakData.value = { current_streak: 0 }
    } finally {
        isFetchingKidStreakData = false

        // Process queued request if any
        if (pendingKidStreakUserId !== null && pendingKidStreakUserId !== userId) {
            const nextUserId = pendingKidStreakUserId
            pendingKidStreakUserId = null
            fetchStreakData()
        }
    }
}

/* ---------------- Modal callbacks ---------------- */
async function onSaved(payload) {
    showNewModal.value = false
    const wasCreate = !editingGoal.value
    editingGoal.value = null

    if (wasCreate && payload && (payload.id || payload.title)) {
        activeTab.value = 'pending'
    }

    await router.reload({ only: ['balance'] })
    await loadGoals({ page: 1 })
}

function startCreate() {
    editingGoal.value = null
    showNewModal.value = true
}

function editGoal(goal) {
    editingGoal.value = { ...goal }
    showNewModal.value = true
}

async function removeGoal(id) {
    goals.value = goals.value.filter(g => g.id !== id)
    await loadGoals({ page: 1 })
}

async function onGoalCompleted() {
    await loadGoals({ page: 1 })
}

/* ---------------- Use goal template -> prefill modal ---------------- */
function useTemplate(tpl) {
    if (!tpl) return

    editingGoal.value = {
        title: tpl.title ?? '',
        description: tpl.description ?? '',
        target_lemo: tpl.target_lemo ?? 1,
        status: 'pending'
    }

    showNewModal.value = true
}

onMounted(async () => {
    applyTabFromUrl()
    applyCreateFromUrl()
    initCarousel()
    await Promise.all([
        loadGoals({ page: 1 }),
        loadGoalTemplates(),
        fetchStreakData(),
    ])
    readyForGoalQueryWatch.value = true
    window.addEventListener('streak:updated', fetchStreakData)
})

onUnmounted(() => {
    window.removeEventListener('streak:updated', fetchStreakData)
    clearInterval(carouselTimer)
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
        searchDebounceTimer = null
    }
})

watch(activeTab, () => {
    if (!readyForGoalQueryWatch.value) return
    loadGoals({ page: 1 })
})

watch(q, () => {
    if (!readyForGoalQueryWatch.value) return
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
    }
    searchDebounceTimer = setTimeout(() => {
        loadGoals({ page: 1 })
    }, 250)
})

// v3 look: the tabs as one pill, each with its count.
const segmentItems = computed(() => tabs.map(tab => ({
    key: tab.key,
    label: t(tab.labelKey),
    count: tabCounts.value[tab.key] ?? 0,
})))
const headerCounts = computed(() => [
    t('goals.parent.summary.active', tabCounts.value.active, { count: tabCounts.value.active }),
    t('goals.parent.summary.pending', tabCounts.value.pending, { count: tabCounts.value.pending }),
].join(' · '))
const streakBonusOn = computed(() => {
    const config = streakConfig.value
    return Boolean(isPremium.value && config?.enabled
        && Number(streakData.value?.current_streak || 0) >= Number(config?.milestone ?? 7))
})
</script>

<template>
    <Head :title="t('goals.kid.title')" />

    <AppLayout look="v3">
        <div class="v3 v3-page hml-content-page">
            <V3PageHeader :eyebrow="headerCounts" :title="t('goals.kid.title')">
                <template #actions>
                    <button type="button" class="v3-btn v3-btn-ink" @click="startCreate">
                        <PixelIcon name="plus" :size="14" />{{ t('goals.kid.newGoal') }}
                    </button>
                </template>
            </V3PageHeader>

            <!-- Tabs + search -->
            <div class="hml-goals-toolbar flex flex-wrap items-center justify-between gap-3">
                <V3Segmented v-model="activeTab" :items="segmentItems" :label="t('goals.kid.title')" />
                <input
                    v-model="q"
                    type="search"
                    :placeholder="t('goals.search')"
                    :aria-label="t('goals.search')"
                    class="v3-input"
                    style="flex: 1 1 220px; max-width: 320px"
                >
            </div>

            <div class="v3-cols hml-content-layout">
                <!-- Main: the goals -->
                <div class="v3-cols-main" style="gap: 20px">
                    <div v-if="loading" class="flex flex-col gap-2.5" aria-hidden="true">
                        <div v-for="i in 4" :key="i" class="v3-skel" style="height: 64px; border-radius: 24px" />
                    </div>

                    <EmptyState
                        v-else-if="!filteredGoals.length"
                        look="v3"
                        icon="check"
                        tone="lemon"
                        :title="t('goals.empty.title')"
                        :description="t('goals.empty.lead')"
                    >
                        <button type="button" class="v3-btn v3-btn-ink mt-2" @click="startCreate">
                            <PixelIcon name="plus" :size="14" />{{ t('goals.kid.addGoal') }}
                        </button>
                    </EmptyState>

                    <div v-else class="flex flex-col gap-2.5">
                        <div
                            v-for="g in filteredGoals"
                            :key="g.id"
                            :data-goal-id="g.id"
                            class="goal-slot"
                            :class="{ 'goal-slot--highlighted': highlightedGoalId === g.id }"
                        >
                            <GoalCard
                                :goal="g"
                                :streak-current="streakData.current_streak"
                                :streak-config="streakConfig"
                                :is-premium="isPremium"
                                @edit="editGoal"
                                @deleted="removeGoal"
                                @completed="onGoalCompleted"
                            />
                        </div>
                    </div>

                    <div v-if="filteredGoals.length" class="flex flex-col items-center gap-3">
                        <p class="v3-muted v3-small m-0">
                            {{ t(paginationShowingKey, { shown: shownGoalsCount, total: totalGoalsCount }) }}
                        </p>
                        <button
                            v-if="hasMoreGoals"
                            type="button"
                            class="v3-btn v3-btn-line"
                            :disabled="loadingMoreGoals"
                            @click="loadMoreGoals"
                        >
                            {{ t(paginationLoadMoreKey) }}
                        </button>
                    </div>
                </div>

                <!-- Side: what goes with the goals -->
                <aside class="v3-cols-side hml-context-panels">
                    <SavingGoalHeader :goal="savingGoal" />

                    <!-- Streak bonus, on peach (the colour of the streak) -->
                    <section class="v3-tile v3-pastel v3-peach">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="v3-h3 flex items-center gap-2">
                                <StreakFlame :lit="streakBonusOn" :size="20" />{{ t('goals.kid.streakBonus.title') }}
                            </h3>
                            <span class="v3-pill" :class="isPremium ? 'streak-pill--on' : 'v3-pill-card'">
                                {{ isPremium ? t('goals.kid.streakBonus.badgeActive') : t('goals.kid.streakBonus.badgePremium') }}
                            </span>
                        </div>

                        <template v-if="isPremium">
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
                        </template>
                        <p v-else class="m-0 text-[15px] font-medium">{{ t('goals.kid.streakBonus.premiumLead') }}</p>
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
                                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="onSuggestionSelected(item)">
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

                    <!-- Goal templates (shared kid/parent) -->
                    <section class="v3-card flex flex-col overflow-hidden">
                        <div class="flex items-baseline justify-between gap-2 px-[18px] pt-4">
                            <h3 class="v3-h3">{{ t('goals.templates.title') }}</h3>
                            <span class="v3-muted v3-num v3-small">{{ loadingTemplates ? '…' : goalTemplates.length }}</span>
                        </div>
                        <p class="v3-muted m-0 px-[18px] pb-3 pt-1.5 text-sm">{{ t('goals.templates.lead') }}</p>

                        <div v-if="loadingTemplates" class="flex flex-col gap-2 px-[18px] pb-4" aria-hidden="true">
                            <div v-for="i in 3" :key="i" class="v3-skel h-10" />
                        </div>

                        <p v-else-if="!goalTemplates.length" class="v3-muted m-0 px-[18px] pb-4 text-sm">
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
                                        <span class="v3-amt text-sm">+{{ tpl.target_lemo ?? 1 }}<LemoIcon /></span>
                                        <button type="button" class="v3-btn v3-btn-line v3-btn-sm" @click="useTemplate(tpl)">
                                            {{ t('goals.kid.suggestions.use') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div
                            v-if="!loadingTemplates && goalTemplates.length > GOAL_TEMPLATES_PAGE_SIZE"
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

                    <!-- A goal of one's own -->
                    <section class="v3-tile v3-pastel v3-lilac" style="gap: 12px">
                        <h3 class="v3-h3">{{ t('goals.kid.suggestions.ctaTitle') }}</h3>
                        <p class="m-0 text-[15px] font-medium">{{ t('goals.kid.suggestions.ctaText') }}</p>
                        <button type="button" class="v3-btn v3-btn-ink self-start" @click="startCreate">
                            <PixelIcon name="plus" :size="14" />{{ t('goals.kid.newGoal') }}
                        </button>
                    </section>
                </aside>
            </div>
        </div>

        <!-- Suggestion browser modal -->
        <GoalSuggestionBrowserModal
            v-model:open="showSuggestionBrowser"
            @select="onSuggestionSelected"
        />

        <!-- Modal -->
        <NewGoalModal
            v-model:open="showNewModal"
            :goal="editingGoal"
            @saved="onSaved"
        />
    </AppLayout>
</template>

<style scoped>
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

/* The goal a link points at (?goal=) gets the focus colour around it. */
.goal-slot { border-radius: 24px; }
.goal-slot--highlighted { outline: 3px solid #FFD94D; outline-offset: 3px; }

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
