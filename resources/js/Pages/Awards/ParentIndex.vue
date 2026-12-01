<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'

import AppLayout from '@/Layouts/AppLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import RejectionReasonModal from '@/Components/RejectionReasonModal.vue'
import StarterPackCard from '@/Components/StarterPackCard.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import V3Segmented from '@/Components/V3/V3Segmented.vue'
import AwardRedemptionCardParent from '@/Pages/Awards/Partials/AwardRedemptionCardParent.vue'
import AwardSuggestionBrowserModal from '@/Pages/Awards/Partials/AwardSuggestionBrowserModal.vue'
import AwardTemplateModal from '@/Pages/Awards/Partials/AwardTemplateModal.vue'
import { useAwardSuggestionCatalog } from '@/composables/useAwardSuggestionCatalog'
import { usePremiumState } from '@/composables/usePremiumState'
import { useInsightState } from '@/composables/useInsightState'
import { providePageKidTones } from '@/composables/useKidTones'
import { trackEvent } from '@/utils/analytics'
import { toast } from '@/utils/toast'

const { t } = useI18n()
const page = usePage()
const { effectiveIsPremium } = usePremiumState()
const { markInsightActedOn } = useInsightState()
const { allSuggestions } = useAwardSuggestionCatalog()
const kidTone = providePageKidTones()

const awards = ref([])
const redemptions = ref([])
const awardSuggestions = ref([])
const children = ref([])
const failedAvatarUrls = ref([])
const childAvatars = computed(() => new Map(children.value.map((child) => [Number(child.id), child.avatar_url])))
const typicalGoalLemo = ref(null)
const loading = ref(true)
const query = ref('')
const activeTab = ref('store')
const selectedChildId = ref('all')
const activeMenuId = ref(null)
const deletingId = ref(null)
const approvingId = ref(null)
const rejectingId = ref(null)
const approvingSuggestionId = ref(null)
const rejectingSuggestionId = ref(null)
const highlightedAwardId = ref(null)
const installingStarterPackId = ref(null)
const rejectionTarget = ref(null)

const creatorOpen = ref(false)
const creatorMode = ref('create')
const editingAward = ref(null)
const submitting = ref(false)
const formError = ref('')
const audienceMode = ref('all')
const form = ref(emptyForm())
const pendingInsightActionId = ref(null)

const awardTemplates = ref(Array.isArray(page.props?.awardTemplates) ? page.props.awardTemplates : [])
const templateModalOpen = ref(false)
const editingTemplate = ref(null)
const suggestionBrowserOpen = ref(false)

const starterPacks = computed(() => Array.isArray(page.props?.starterPacks) ? page.props.starterPacks : [])
const isPremium = computed(() => effectiveIsPremium.value)
const ideaPreview = computed(() => allSuggestions.value.slice(0, 8))

function emptyForm() {
    return {
        title: '',
        description: '',
        price_lemo: 10,
        child_ids: [],
        recurring: false,
    }
}

async function fetchCsrfStrict() {
    await axios.get('/sanctum/csrf-cookie', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    const response = await axios.get('/_csrf-json', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    return response?.data?.token || ''
}

function readXsrfCookie() {
    try {
        const raw = (document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch {
        return ''
    }
}

function authHeaders(sessionCsrf, xsrfFromCookie) {
    return {
        'Cache-Control': 'no-cache',
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
        'X-CSRF-TOKEN': sessionCsrf,
        'X-XSRF-TOKEN': xsrfFromCookie,
    }
}

function pageQuery() {
    try {
        return new URLSearchParams((page.url || '').split('?')[1] || '')
    } catch {
        return new URLSearchParams()
    }
}

const isOnboardingFocus = computed(() => ['1', 'true', 'yes'].includes(
    String(pageQuery().get('onboarding') || '').trim().toLowerCase(),
))
const focusedAwardId = computed(() => positiveInt(pageQuery().get('award')))
const focusedSuggestionId = computed(() => positiveInt(pageQuery().get('suggestion')))
const focusedRedemptionId = computed(() => positiveInt(pageQuery().get('redemption')))

function positiveInt(value) {
    const parsed = Number.parseInt(String(value || ''), 10)
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null
}

function applyTabFromUrl() {
    const requested = pageQuery().get('tab')
    if (focusedSuggestionId.value || focusedRedemptionId.value || ['pending', 'suggestions', 'attention'].includes(requested)) {
        activeTab.value = 'attention'
        return
    }
    if (['approved', 'history'].includes(requested)) {
        activeTab.value = 'history'
        return
    }
    activeTab.value = 'store'
}

async function loadAll() {
    loading.value = true
    try {
        const [awardsResponse, redemptionsResponse, suggestionsResponse] = await Promise.all([
            axios.get('/awards/list-web', { withCredentials: true }),
            axios.get('/awards/redemptions-family-web', { withCredentials: true }),
            axios.get('/awards/suggestions-family-web', { withCredentials: true }),
        ])

        const awardPayload = awardsResponse?.data
        awards.value = Array.isArray(awardPayload)
            ? awardPayload
            : (awardPayload?.awards ?? awardPayload?.data ?? [])
        children.value = Array.isArray(awardPayload?.children) ? awardPayload.children : []
        typicalGoalLemo.value = Number(awardPayload?.typical_goal_lemo) || null
        redemptions.value = Array.isArray(redemptionsResponse?.data)
            ? redemptionsResponse.data
            : (redemptionsResponse?.data?.data ?? [])
        awardSuggestions.value = Array.isArray(suggestionsResponse?.data)
            ? suggestionsResponse.data
            : (suggestionsResponse?.data?.data ?? [])

        await nextTick()
        scrollToFocusedItem()
    } catch (error) {
        toast(t('awards.parent.toast.loadError'), 'error')
    } finally {
        loading.value = false
    }
}

async function reloadAwardTemplates() {
    try {
        const { data } = await axios.get('/award-templates', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' },
            params: { _ts: Date.now() },
        })
        awardTemplates.value = Array.isArray(data) ? data : (data?.data ?? [])
    } catch {
        awardTemplates.value = []
    }
}

function resetCreator() {
    form.value = emptyForm()
    audienceMode.value = 'all'
    editingAward.value = null
    formError.value = ''
    pendingInsightActionId.value = null
}

function openCreator(mode = 'create', prefill = null) {
    resetCreator()
    creatorMode.value = mode
    if (prefill) {
        form.value.title = prefill.title || ''
        form.value.description = prefill.description || ''
        form.value.price_lemo = Number(prefill.price_lemo) || 10
    }
    creatorOpen.value = true
}

function closeCreator() {
    creatorOpen.value = false
    resetCreator()
}

function editAward(award) {
    editingAward.value = award
    creatorMode.value = 'create'
    audienceMode.value = award.audience === 'selected' ? 'selected' : 'all'
    form.value = {
        title: award.title || '',
        description: award.description || '',
        price_lemo: Number(award.price_lemo) || 1,
        child_ids: Array.isArray(award.recipient_ids) ? [...award.recipient_ids] : [],
        recurring: Boolean(award.infinity_award_id),
    }
    formError.value = ''
    creatorOpen.value = true
    activeMenuId.value = null
}

function useIdea(idea) {
    form.value.title = idea?.title || ''
    form.value.description = idea?.description || ''
    form.value.price_lemo = Number(idea?.price_lemo) || 10
    creatorMode.value = 'create'
    creatorOpen.value = true
}

function useTemplate(template) {
    form.value.title = template?.title || ''
    form.value.description = template?.description || ''
    form.value.price_lemo = Number(template?.price_lemo) || 10
    creatorMode.value = 'create'
    creatorOpen.value = true
}

function openRecurringCreator() {
    resetCreator()
    form.value.recurring = true
    creatorMode.value = 'create'
    creatorOpen.value = true
}

function setAudience(mode) {
    audienceMode.value = mode
    if (mode === 'all') {
        form.value.child_ids = []
    }
}

function toggleRecipient(childId) {
    const id = Number(childId)
    const selected = new Set(form.value.child_ids.map(Number))
    if (selected.has(id)) {
        selected.delete(id)
    } else {
        selected.add(id)
    }
    form.value.child_ids = [...selected]
}

const normalizedFormTitle = computed(() => normalizeTitle(form.value.title))
const duplicateMatches = computed(() => {
    if (!normalizedFormTitle.value) return []
    return awards.value.filter((award) =>
        Number(award.id) !== Number(editingAward.value?.id)
        && normalizeTitle(award.title) === normalizedFormTitle.value
    )
})

function normalizeTitle(value) {
    return String(value || '').trim().toLocaleLowerCase()
}

const selectedChildren = computed(() => {
    if (audienceMode.value === 'all') return children.value
    const ids = new Set(form.value.child_ids.map(Number))
    return children.value.filter((child) => ids.has(Number(child.id)))
})

const economyPreview = computed(() => {
    const price = Math.max(1, Number(form.value.price_lemo) || 1)
    if (!selectedChildren.value.length) {
        return { status: 'unknown', estimatedGoals: null, remaining: null }
    }

    const closest = selectedChildren.value
        .map((child) => ({
            remaining: Math.max(0, price - (Number(child.balance) || 0)),
        }))
        .sort((a, b) => a.remaining - b.remaining)[0]
    const estimatedGoals = typicalGoalLemo.value
        ? Math.ceil(closest.remaining / typicalGoalLemo.value)
        : null

    if (closest.remaining === 0) {
        return { status: 'ready', estimatedGoals: 0, remaining: 0 }
    }
    if (estimatedGoals === null) {
        return { status: 'unknown', estimatedGoals: null, remaining: closest.remaining }
    }
    if (estimatedGoals <= 5) {
        return { status: 'near', estimatedGoals, remaining: closest.remaining }
    }
    // Twelve goals is already a couple of months at a realistic pace. The old
    // cutoff of twenty let genuinely unreachable rewards through without a word,
    // and those families never redeemed anything.
    if (estimatedGoals <= 12) {
        return { status: 'long_term', estimatedGoals, remaining: closest.remaining }
    }
    return { status: 'too_expensive', estimatedGoals, remaining: closest.remaining }
})

function economyLabel(status) {
    return t(`awards.parent.economy.${status}`)
}

async function submitAward() {
    if (!form.value.title.trim() || (Number(form.value.price_lemo) || 0) < 1) {
        formError.value = t('awards.parent.form.enterTitle')
        return
    }
    if (audienceMode.value === 'selected' && form.value.child_ids.length === 0) {
        formError.value = t('awards.parent.form.selectRecipient')
        return
    }

    submitting.value = true
    formError.value = ''
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        const payload = {
            title: form.value.title.trim(),
            description: (form.value.description || '').trim() || null,
            price_lemo: Number(form.value.price_lemo) || 1,
            child_ids: audienceMode.value === 'selected' ? form.value.child_ids : [],
            recurring: Boolean(form.value.recurring),
            _token: sessionCsrf,
        }
        const requestConfig = {
            withCredentials: true,
            headers: authHeaders(sessionCsrf, xsrfFromCookie),
        }

        const response = editingAward.value
            ? await axios.put(`/awards/${editingAward.value.id}/update-web`, payload, requestConfig)
            : await axios.post('/awards/create-web', payload, requestConfig)

        const completedInsightActionId = pendingInsightActionId.value
        const savedAwardId = Number(response?.data?.id || editingAward.value?.id || 0)
        trackEvent(editingAward.value ? 'award_updated' : 'award_created', {
            source: 'awards',
            price_lemo: payload.price_lemo,
            audience: payload.child_ids.length ? 'selected' : 'all',
            recurring: payload.recurring,
        })

        if (completedInsightActionId) {
            trackEvent('insight_acted_on', {
                insight_id: completedInsightActionId,
                action_type: 'create_lower_cost_reward',
            })
            markInsightActedOn(completedInsightActionId).catch(() => {})
        }

        toast(t(editingAward.value ? 'awards.parent.toast.saved' : 'awards.parent.toast.created'))
        closeCreator()
        await loadAll()
        if (savedAwardId) {
            focusAward(savedAwardId)
        }
    } catch (error) {
        formError.value =
            error?.response?.data?.message
            || Object.values(error?.response?.data?.errors || {})?.[0]?.[0]
            || t('awards.parent.toast.saveError')
    } finally {
        submitting.value = false
    }
}

async function deleteAward(award) {
    if (!award?.id || !confirm(t('awards.parent.confirm.delete'))) return
    deletingId.value = award.id
    activeMenuId.value = null
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        await axios.delete(`/awards/${award.id}/delete-web`, {
            withCredentials: true,
            headers: authHeaders(sessionCsrf, xsrfFromCookie),
            data: { _token: sessionCsrf },
        })
        awards.value = awards.value.filter((item) => item.id !== award.id)
        toast(t('awards.parent.toast.deleted'))
    } catch {
        toast(t('awards.parent.toast.deleteError'), 'error')
    } finally {
        deletingId.value = null
    }
}

async function approveRedemption(id) {
    approvingId.value = id
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        const { data } = await axios.post(
            `/awards/redemptions/${id}/approve-web`,
            { _token: sessionCsrf },
            { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) },
        )
        const redemption = redemptions.value.find((item) => item.id === id)
        if (redemption) redemption.status = data?.status || 'approved'
        toast(t('awards.parent.toast.approved'))
    } catch (error) {
        toast(error?.response?.data?.message || t('awards.parent.toast.approveError'), 'error')
    } finally {
        approvingId.value = null
    }
}

function requestRejectRedemption(id) {
    const redemption = redemptions.value.find((item) => item.id === id)
    rejectionTarget.value = {
        kind: 'redemption',
        id,
        title: redemption?.award?.title || redemption?.award_title || '',
    }
}

function requestRejectSuggestion(item) {
    rejectionTarget.value = {
        kind: 'suggestion',
        id: item.id,
        title: item.title || '',
    }
}

function closeRejectionModal() {
    if (rejectingId.value || rejectingSuggestionId.value) return
    rejectionTarget.value = null
}

async function confirmRejection(reasonPayload) {
    const target = rejectionTarget.value
    if (!target) return

    const rejected = target.kind === 'suggestion'
        ? await rejectSuggestion(target.id, reasonPayload)
        : await rejectRedemption(target.id, reasonPayload)

    if (rejected) rejectionTarget.value = null
}

async function rejectRedemption(id, reasonPayload = {}) {
    rejectingId.value = id
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        const { data } = await axios.post(
            `/awards/redemptions/${id}/reject-web`,
            { _token: sessionCsrf, ...reasonPayload },
            { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) },
        )
        const redemption = redemptions.value.find((item) => item.id === id)
        if (redemption) {
            redemption.status = data?.status || 'rejected'
            redemption.rejection_reason_code = data?.rejection_reason_code || null
            redemption.rejection_reason = data?.rejection_reason || null
        }
        toast(t('awards.parent.toast.rejected'))
        return true
    } catch (error) {
        toast(error?.response?.data?.message || t('awards.parent.toast.rejectError'), 'error')
        return false
    } finally {
        rejectingId.value = null
    }
}

async function approveSuggestion(id) {
    approvingSuggestionId.value = id
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        await axios.post(
            `/awards/suggestions/${id}/approve-web`,
            { _token: sessionCsrf },
            { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) },
        )
        awardSuggestions.value = awardSuggestions.value.filter((item) => item.id !== id)
        toast(t('awards.parent.toast.suggestionApproved'))
        await loadAll()
    } catch (error) {
        toast(error?.response?.data?.message || t('awards.parent.toast.suggestionApproveError'), 'error')
    } finally {
        approvingSuggestionId.value = null
    }
}

async function rejectSuggestion(id, reasonPayload = {}) {
    rejectingSuggestionId.value = id
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        await axios.post(
            `/awards/suggestions/${id}/reject-web`,
            { _token: sessionCsrf, ...reasonPayload },
            { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) },
        )
        awardSuggestions.value = awardSuggestions.value.filter((item) => item.id !== id)
        toast(t('awards.parent.toast.suggestionRejected'))
        return true
    } catch (error) {
        toast(error?.response?.data?.message || t('awards.parent.toast.suggestionRejectError'), 'error')
        return false
    } finally {
        rejectingSuggestionId.value = null
    }
}

function openCreateTemplate() {
    editingTemplate.value = null
    templateModalOpen.value = true
}

function openEditTemplate(template) {
    editingTemplate.value = { ...template }
    templateModalOpen.value = true
}

async function deleteTemplate(template) {
    if (!template?.id || !confirm(t('awards.templates.confirmDelete'))) return
    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        await axios.delete(`/award-templates/${template.id}/delete-web`, {
            withCredentials: true,
            headers: authHeaders(sessionCsrf, xsrfFromCookie),
            data: { _token: sessionCsrf },
        })
        await reloadAwardTemplates()
        toast(t('awards.templates.toast.deleted'))
    } catch {
        toast(t('awards.templates.toast.deleteError'), 'error')
    }
}

async function onTemplateSaved() {
    templateModalOpen.value = false
    editingTemplate.value = null
    await reloadAwardTemplates()
}

function installStarterPack(packId) {
    if (!packId || installingStarterPackId.value) return
    installingStarterPackId.value = packId
    router.post(`/starter-packs/${packId}/install`, {}, {
        preserveScroll: true,
        onSuccess: loadAll,
        onFinish: () => {
            installingStarterPackId.value = null
        },
    })
}

const attentionItems = computed(() => [
    ...redemptions.value
        .filter((item) => item.status === 'pending')
        .map((item) => ({ type: 'redemption', ...item })),
    ...awardSuggestions.value.map((item) => ({ type: 'suggestion', ...item })),
].sort(sortNewest))

const historyItems = computed(() => redemptions.value
    .filter((item) => item.status !== 'pending')
    .map((item) => ({ type: 'redemption', ...item }))
    .sort(sortNewest))

const storeItems = computed(() => awards.value
    .map((item) => ({ type: 'award', ...item }))
    .sort(sortNewest))

const tabCounts = computed(() => ({
    attention: attentionItems.value.length,
    store: storeItems.value.length,
    history: historyItems.value.length,
}))

const activeTabItems = computed(() => activeTab.value === 'attention'
        ? attentionItems.value
        : activeTab.value === 'history'
            ? historyItems.value
            : storeItems.value)

const searchedTabItems = computed(() => {
    const phrase = query.value.trim().toLocaleLowerCase()
    if (!phrase) return activeTabItems.value

    return activeTabItems.value.filter((item) => {
        const award = item.award || item
        return `${award.title || item.award_title || ''} ${award.description || item.award_description || ''} ${item.child?.name || ''}`
            .toLocaleLowerCase()
            .includes(phrase)
    })
})

function selectChild(childId) {
    selectedChildId.value = childId === 'all' ? 'all' : Number(childId)
}

function itemBelongsToChild(item, childId) {
    const normalizedChildId = Number(childId)
    if (item.type === 'award') {
        if (item.audience !== 'selected') return true
        return (item.recipient_ids || []).map(Number).includes(normalizedChildId)
    }

    return Number(item.child_id || item.child?.id) === normalizedChildId
}

const familyItemCount = computed(() => searchedTabItems.value.length)

function childItemCount(childId) {
    return searchedTabItems.value.filter((item) => itemBelongsToChild(item, childId)).length
}

const filteredItems = computed(() => {
    if (selectedChildId.value === 'all') return searchedTabItems.value
    return searchedTabItems.value.filter((item) => itemBelongsToChild(item, selectedChildId.value))
})

function sortNewest(a, b) {
    return String(b.updated_at || b.created_at || '').localeCompare(String(a.updated_at || a.created_at || ''))
}

function audienceLabel(award) {
    if (award.audience !== 'selected') return t('awards.parent.audience.all')
    const names = (award.recipients || []).map((child) => child.name).filter(Boolean)
    return names.length ? names.join(', ') : t('awards.parent.audience.selected')
}

function focusAward(awardId) {
    activeTab.value = 'store'
    highlightedAwardId.value = Number(awardId)
    nextTick(() => {
        document.querySelector(`[data-award-id="${awardId}"]`)?.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        })
        setTimeout(() => {
            highlightedAwardId.value = null
        }, 3000)
    })
}

function scrollToFocusedItem() {
    const selector = focusedAwardId.value
        ? `[data-award-id="${focusedAwardId.value}"]`
        : focusedSuggestionId.value
            ? `[data-suggestion-id="${focusedSuggestionId.value}"]`
            : focusedRedemptionId.value
                ? `[data-redemption-id="${focusedRedemptionId.value}"]`
                : null
    if (!selector) return
    document.querySelector(selector)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

function openInsightAward() {
    const params = pageQuery()
    if (params.get('suggestion') !== 'create_lower_cost_reward') return

    const recommendedCost = Number.parseInt(params.get('recommended_cost') || '', 10)
    openCreator('create', {
        title: params.get('title') || '',
        description: params.get('description') || '',
        price_lemo: Number.isFinite(recommendedCost) ? recommendedCost : 10,
    })
    pendingInsightActionId.value = params.get('insight_id') || null
}

function handleDocumentPointer(event) {
    if (!activeMenuId.value) return
    if (!(event.target instanceof Element) || !event.target.closest('[data-award-menu]')) {
        activeMenuId.value = null
    }
}

function handleEscape(event) {
    if (event.key !== 'Escape') return
    activeMenuId.value = null
    if (creatorOpen.value) closeCreator()
}

/* ---------------- v3 look ---------------- */
const segmentItems = computed(() => [
    { key: 'attention', label: t('awards.parent.tabs.attention'), count: tabCounts.value.attention },
    { key: 'store', label: t('awards.parent.tabs.store'), count: tabCounts.value.store },
    { key: 'history', label: t('awards.parent.tabs.history'), count: tabCounts.value.history },
])
const headerCounts = computed(() => [
    t('awards.parent.summary.active', tabCounts.value.store, { count: tabCounts.value.store }),
    t('awards.parent.summary.attention', tabCounts.value.attention, { count: tabCounts.value.attention }),
].join(' · '))

const creatorModes = computed(() => [
    { key: 'create', label: t('awards.parent.creator.create') },
    { key: 'ideas', label: t('awards.parent.creator.ideas') },
    { key: 'templates', label: t('awards.parent.creator.templates') },
])

// The same search and kid filter the list has, for one item of another tab.
function matchesFilters(item) {
    const phrase = query.value.trim().toLocaleLowerCase()
    if (phrase) {
        const award = item.award || item
        const text = `${award.title || item.award_title || ''} ${award.description || item.award_description || ''} ${item.child?.name || ''}`
            .toLocaleLowerCase()
        if (!text.includes(phrase)) return false
    }
    return selectedChildId.value === 'all' || itemBelongsToChild(item, selectedChildId.value)
}

// The lemon "Needs you" block: the whole list on its own tab, and the top of
// the shop tab, so whatever waits is seen without a click.
const needsItems = computed(() => {
    if (activeTab.value === 'attention') return filteredItems.value
    if (activeTab.value === 'store') return attentionItems.value.filter(matchesFilters)
    return []
})

// The side card with the latest answers; the full list is the history tab.
const historyPreview = computed(() => historyItems.value.slice(0, 3))

// Reachability as a pastel: mint can be had now, lemon is near, lilac is a
// longer goal, peach is too far.
function economyPill(status) {
    if (status === 'ready') return 'v3-pastel v3-mint'
    if (status === 'near') return 'v3-pastel v3-lemon'
    if (status === 'long_term') return 'v3-pastel v3-lilac'
    if (status === 'too_expensive') return 'v3-pastel v3-peach'
    return 'v3-pill-card'
}

function childIdOf(item) {
    return item.child_id || item.child?.id
}

// A photo that failed to load gives way to the initial.
function avatarOf(childId) {
    const url = childAvatars.value.get(Number(childId))
    return url && !failedAvatarUrls.value.includes(url) ? url : ''
}

function markAvatarFailed(childId) {
    const url = childAvatars.value.get(Number(childId))
    if (url && !failedAvatarUrls.value.includes(url)) failedAvatarUrls.value.push(url)
}

onMounted(() => {
    applyTabFromUrl()
    openInsightAward()
    loadAll()
    reloadAwardTemplates()
    document.addEventListener('pointerdown', handleDocumentPointer)
    window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointer)
    window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
    <Head :title="t('awards.parent.title')" />

    <AppLayout look="v3">
        <div class="v3 v3-page hml-content-page">
            <V3PageHeader :eyebrow="headerCounts" :title="t('awards.parent.title')">
                <template #actions>
                    <button type="button" class="v3-btn v3-btn-ink" @click="openCreator('create')">
                        <PixelIcon name="plus" :size="14" />{{ t('awards.parent.btn.newAward') }}
                    </button>
                </template>
            </V3PageHeader>

            <!-- Onboarding: the way to the first reward -->
            <section
                v-if="isOnboardingFocus"
                class="v3-block v3-pastel v3-mint flex flex-wrap items-center justify-between gap-4"
            >
                <div class="flex min-w-0 flex-col gap-1.5" style="flex: 1 1 280px">
                    <h2 class="v3-h3">{{ t('awards.parent.onboardingFocus.title') }}</h2>
                    <p class="m-0 text-[15px] font-medium">{{ t('awards.parent.onboardingFocus.body') }}</p>
                </div>
                <button
                    type="button"
                    class="v3-btn v3-btn-ink v3-btn-wrap"
                    @click="focusedAwardId ? focusAward(focusedAwardId) : openCreator('create')"
                >
                    {{ focusedAwardId ? t('awards.parent.onboardingFocus.showCta') : t('awards.parent.onboardingFocus.createCta') }}
                </button>
            </section>

            <!-- Tabs, search and the kid filter -->
            <div class="flex flex-col gap-3">
                <div class="hml-goals-toolbar flex flex-wrap items-center justify-between gap-3">
                    <V3Segmented v-model="activeTab" :items="segmentItems" :label="t('awards.parent.title')" />
                    <input
                        v-model="query"
                        type="search"
                        :placeholder="t('awards.search')"
                        :aria-label="t('awards.search')"
                        class="v3-input"
                        style="flex: 1 1 220px; max-width: 320px"
                    >
                </div>

                <div
                    v-if="!isOnboardingFocus && children.length"
                    class="flex flex-wrap gap-2"
                    role="group"
                    :aria-label="t('awards.parent.audience.label')"
                >
                    <button
                        type="button"
                        class="v3-btn"
                        :class="selectedChildId === 'all' ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="selectedChildId === 'all' ? 'true' : 'false'"
                        @click="selectChild('all')"
                    >
                        <PixelIcon name="people" :size="16" />
                        <span>{{ t('awards.parent.allFamily') }}</span>
                        <span class="v3-num">{{ familyItemCount }}</span>
                    </button>

                    <button
                        v-for="child in children"
                        :key="child.id"
                        type="button"
                        class="v3-btn kid-chip"
                        :class="Number(selectedChildId) === Number(child.id) ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-pressed="Number(selectedChildId) === Number(child.id) ? 'true' : 'false'"
                        @click="selectChild(child.id)"
                    >
                        <V3Avatar
                            :name="child.name"
                            :src="avatarOf(child.id)"
                            :tone="kidTone(child)"
                            :size="28"
                            @error.capture="markAvatarFailed(child.id)"
                        />
                        <span>{{ child.name }}</span>
                        <span class="v3-num">{{ childItemCount(child.id) }}</span>
                    </button>
                </div>
            </div>

            <div class="v3-cols hml-content-layout">
                <div class="v3-cols-main">
                    <div v-if="loading" class="reward-grid hml-award-grid" aria-hidden="true">
                        <div v-for="index in 6" :key="index" class="v3-skel" style="height: 180px; border-radius: 24px" />
                    </div>

                    <template v-else>
                        <!-- Lemon is whatever needs the parent; the display counts it. -->
                        <section
                            v-if="needsItems.length"
                            class="v3-block v3-pastel v3-lemon flex flex-col gap-[18px]"
                            :aria-label="t('dashboard.v3.needsYou')"
                        >
                            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                                <LedDisplay :show="needsItems.length" :size="96" />
                                <div class="flex min-w-0 flex-col gap-1.5" style="flex: 1 1 240px">
                                    <span class="v3-small" style="font-weight: 700">{{ t('dashboard.v3.needsYou') }}</span>
                                    <h2 class="v3-h2">
                                        {{ t('dashboard.v3.needsYouTitle', { count: needsItems.length }, needsItems.length) }}
                                    </h2>
                                </div>
                            </div>

                            <div class="flex flex-col gap-2">
                                <template v-for="item in needsItems" :key="`${item.type}-${item.id}`">
                                    <article
                                        v-if="item.type === 'suggestion'"
                                        :data-suggestion-id="item.id"
                                        class="v3-card needs-row"
                                    >
                                        <V3Avatar
                                            :name="item.child?.name || ''"
                                            :src="avatarOf(childIdOf(item))"
                                            :tone="kidTone({ id: childIdOf(item), name: item.child?.name })"
                                            :size="36"
                                            @error.capture="markAvatarFailed(childIdOf(item))"
                                        />
                                        <div class="needs-text">
                                            <h3 class="m-0 break-words text-[17px] font-bold leading-tight">{{ item.title }}</h3>
                                            <p class="v3-muted m-0 text-sm">
                                                {{ t('awards.parent.badge.suggestion') }}<template v-if="item.child?.name"> · {{ t('awards.parent.card.forKid', { name: item.child.name }) }}</template><template v-if="item.created_at"> · {{ (item.created_at || '').slice(0, 10) }}</template>
                                            </p>
                                            <p v-if="item.description" class="v3-muted line-clamp-3 m-0 break-words text-sm">
                                                {{ item.description }}
                                            </p>
                                        </div>
                                        <span class="v3-amt text-base">{{ item.price_lemo }}<LemoIcon /></span>
                                        <div class="needs-actions">
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-ink"
                                                :disabled="approvingSuggestionId === item.id || rejectingSuggestionId === item.id"
                                                @click="approveSuggestion(item.id)"
                                            >
                                                {{ approvingSuggestionId === item.id ? t('auth.saving') : t('actions.approve') }}
                                            </button>
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-line"
                                                :disabled="approvingSuggestionId === item.id || rejectingSuggestionId === item.id"
                                                @click="requestRejectSuggestion(item)"
                                            >
                                                {{ rejectingSuggestionId === item.id ? t('auth.saving') : t('actions.reject') }}
                                            </button>
                                        </div>
                                    </article>

                                    <AwardRedemptionCardParent
                                        v-else
                                        :data-redemption-id="item.id"
                                        :item="item"
                                        :avatar-src="avatarOf(childIdOf(item))"
                                        :approving-id="approvingId"
                                        :rejecting-id="rejectingId"
                                        @approve="approveRedemption"
                                        @reject="requestRejectRedemption"
                                        @error.capture="markAvatarFailed(childIdOf(item))"
                                    />
                                </template>
                            </div>
                        </section>

                        <EmptyState
                            v-else-if="activeTab === 'attention'"
                            look="v3"
                            icon="check"
                            tone="mint"
                            :title="t('awards.parent.empty.attentionTitle')"
                            :description="t('awards.parent.empty.attentionLead')"
                        />

                        <!-- The shop -->
                        <section v-if="activeTab === 'store'" class="flex flex-col gap-4">
                            <div class="flex items-baseline justify-between gap-3">
                                <h2 class="v3-h2">{{ t('awards.parent.tabs.store') }}</h2>
                                <span class="v3-muted v3-num text-base font-semibold">{{ filteredItems.length }}</span>
                            </div>

                            <template v-if="!filteredItems.length">
                                <EmptyState
                                    look="v3"
                                    icon="gift"
                                    tone="berry"
                                    :title="t('awards.parent.empty.storeTitle')"
                                    :description="t('awards.parent.empty.storeLead')"
                                >
                                    <button type="button" class="v3-btn v3-btn-ink mt-2" @click="openCreator('create')">
                                        <PixelIcon name="plus" :size="14" />{{ t('awards.parent.btn.newAward') }}
                                    </button>
                                </EmptyState>

                                <div v-if="!awards.length && starterPacks.length" class="reward-grid">
                                    <StarterPackCard
                                        v-for="pack in starterPacks"
                                        :key="pack.id"
                                        :pack="pack"
                                        tone="v3"
                                        :busy="installingStarterPackId === pack.id"
                                        @install="installStarterPack"
                                    />
                                </div>
                            </template>

                            <div v-else class="reward-grid hml-award-grid">
                                <article
                                    v-for="item in filteredItems"
                                    :key="`${item.type}-${item.id}`"
                                    :data-award-id="item.id"
                                    class="v3-card reward-card"
                                    :class="{ 'reward-card--highlighted': highlightedAwardId === item.id }"
                                >
                                    <div class="flex items-start gap-3">
                                        <span class="v3-icon-tile v3-pastel v3-berry">
                                            <PixelIcon name="gift" :size="22" />
                                        </span>
                                        <div class="flex min-w-0 flex-1 flex-col gap-1 pt-0.5">
                                            <h3 class="m-0 break-words text-base font-bold leading-tight">{{ item.title }}</h3>
                                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                <span class="v3-amt text-sm">{{ item.price_lemo }}<LemoIcon /></span>
                                                <span
                                                    v-if="item.infinity_award_id"
                                                    class="v3-muted inline-flex items-center gap-1 text-[13px] font-semibold"
                                                >
                                                    <PixelIcon name="loop" :size="14" />{{ t('awards.parent.recurring.badge') }}
                                                </span>
                                            </span>
                                        </div>
                                        <div class="relative shrink-0" data-award-menu>
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-round"
                                                :aria-label="t('actions.more')"
                                                :title="t('actions.more')"
                                                :aria-expanded="activeMenuId === item.id ? 'true' : 'false'"
                                                @click.stop="activeMenuId = activeMenuId === item.id ? null : item.id"
                                            >
                                                <PixelIcon name="more" :size="16" />
                                            </button>
                                            <div v-if="activeMenuId === item.id" class="v3-card v3-popover v3-rowmenu">
                                                <button type="button" class="v3-menu-item" @click="editAward(item)">
                                                    <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                                                </button>
                                                <button type="button" class="v3-menu-item v3-danger" @click="deleteAward(item)">
                                                    <PixelIcon name="bin" :size="14" />{{ t('actions.delete') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <p v-if="item.description" class="v3-muted line-clamp-3 m-0 break-words text-sm">
                                        {{ item.description }}
                                    </p>

                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="v3-pill" :class="economyPill(item.economy_status)">
                                            {{ economyLabel(item.economy_status) }}
                                        </span>
                                        <span v-if="item.duplicate_count > 1" class="v3-pill v3-pastel v3-peach">
                                            {{ t('awards.parent.duplicateCount', { count: item.duplicate_count }) }}
                                        </span>
                                    </div>

                                    <!-- Who it is for, and how near each kid is -->
                                    <div class="flex flex-col gap-1.5">
                                        <p class="v3-muted m-0 text-[13px] font-semibold">
                                            {{ t('awards.parent.audience.label') }}<template v-if="!item.reachability?.length">: {{ audienceLabel(item) }}</template>
                                        </p>
                                        <div
                                            v-for="reach in item.reachability || []"
                                            :key="reach.child_id"
                                            class="flex min-w-0 items-center gap-2 text-[13px] font-semibold leading-snug"
                                        >
                                            <V3Avatar
                                                :name="reach.name || ''"
                                                :src="avatarOf(reach.child_id)"
                                                :tone="kidTone({ id: reach.child_id, name: reach.name })"
                                                :size="24"
                                                @error.capture="markAvatarFailed(reach.child_id)"
                                            />
                                            <span class="min-w-0 break-words">
                                                {{ reach.name }}
                                                <span :class="reach.can_redeem ? '' : 'v3-muted'">
                                                    · {{ reach.can_redeem
                                                        ? t('awards.parent.reachability.ready')
                                                        : t('awards.parent.reachability.missing', { count: reach.remaining_lemo, goals: reach.estimated_goals ?? '?' }) }}
                                                </span>
                                            </span>
                                        </div>
                                    </div>

                                    <div v-if="deletingId === item.id" class="reward-busy" role="status">
                                        {{ t('common.deleting') }}
                                    </div>
                                </article>
                            </div>
                        </section>

                        <section v-else-if="activeTab === 'history'" class="flex flex-col gap-4">
                            <!-- Approved, delivered and rejected redemptions -->
                            <div class="flex items-baseline justify-between gap-3">
                                <h2 class="v3-h2">{{ t('awards.parent.tabs.history') }}</h2>
                                <span class="v3-muted v3-num text-base font-semibold">{{ filteredItems.length }}</span>
                            </div>

                            <EmptyState
                                v-if="!filteredItems.length"
                                look="v3"
                                icon="gift"
                                tone="berry"
                                :title="t('awards.parent.empty.historyTitle')"
                                :description="t('awards.parent.empty.historyLead')"
                            />

                            <div v-else class="v3-card flex flex-col overflow-hidden">
                                <AwardRedemptionCardParent
                                    v-for="item in filteredItems"
                                    :key="`${item.type}-${item.id}`"
                                    :data-redemption-id="item.id"
                                    :item="item"
                                    :avatar-src="avatarOf(childIdOf(item))"
                                    :approving-id="approvingId"
                                    :rejecting-id="rejectingId"
                                    @approve="approveRedemption"
                                    @reject="requestRejectRedemption"
                                    @error.capture="markAvatarFailed(childIdOf(item))"
                                />
                            </div>
                        </section>
                    </template>
                </div>

                <aside v-if="!isOnboardingFocus" class="v3-cols-side hml-context-panels">
                    <!-- The latest answers; the arrow opens the history tab -->
                    <section
                        v-if="activeTab !== 'history' && historyPreview.length"
                        class="v3-card flex flex-col overflow-hidden"
                    >
                        <div class="flex items-center justify-between gap-2 py-2 pl-[18px] pr-2.5">
                            <h3 class="v3-h3">{{ t('awards.parent.tabs.history') }}</h3>
                            <button
                                type="button"
                                class="v3-btn v3-btn-soft v3-btn-round"
                                :aria-label="t('awards.parent.tabs.history')"
                                :title="t('awards.parent.tabs.history')"
                                @click="activeTab = 'history'"
                            >
                                <PixelIcon name="next" :size="14" />
                            </button>
                        </div>
                        <AwardRedemptionCardParent
                            v-for="item in historyPreview"
                            :key="`preview-${item.id}`"
                            class="v3-li-top"
                            compact
                            :item="item"
                            :avatar-src="avatarOf(childIdOf(item))"
                            @error.capture="markAvatarFailed(childIdOf(item))"
                        />
                    </section>

                    <!-- Rewards that come back by themselves: a Premium part, on lilac -->
                    <section class="v3-tile v3-pastel v3-lilac" style="gap: 12px">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="v3-h3">{{ t('awards.parent.recurring.label') }}</h3>
                            <span class="v3-pill v3-lemon">
                                <PixelIcon name="crown" :size="12" />{{ t('insights.badgePremium') }}
                            </span>
                        </div>
                        <p class="m-0 text-[15px] font-medium">
                            {{ isPremium ? t('awards.parent.recurring.lead') : t('awards.parent.recurring.premiumLead') }}
                        </p>
                        <button
                            v-if="isPremium"
                            type="button"
                            class="v3-btn v3-btn-ink self-start"
                            @click="openRecurringCreator"
                        >
                            <PixelIcon name="plus" :size="14" />{{ t('awards.parent.btn.newAward') }}
                        </button>
                        <Link
                            v-else
                            href="/premium?entry=awards_infinity_lock"
                            class="v3-btn v3-btn-ink self-start"
                        >
                            {{ t('awards.parent.recurring.premiumCta') }}
                        </Link>
                    </section>

                    <!-- Ideas -->
                    <section class="v3-card flex flex-col overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 px-[18px] pt-2">
                            <h3 class="v3-h3">{{ t('awardSuggestions.browser.title') }}</h3>
                            <button type="button" class="v3-link" @click="suggestionBrowserOpen = true">
                                {{ t('awardSuggestions.browser.browseAll') }}<PixelIcon name="next" :size="12" />
                            </button>
                        </div>
                        <p class="v3-muted m-0 px-[18px] pb-3 text-sm">{{ t('awards.suggestions.lead') }}</p>
                        <button
                            v-for="idea in ideaPreview.slice(0, 3)"
                            :key="`${idea.categoryId}-${idea.title}`"
                            type="button"
                            class="v3-li side-row"
                            @click="useIdea(idea)"
                        >
                            <span class="v3-icon-tile v3-pastel v3-lilac" style="width: 36px; height: 36px; border-radius: 12px">
                                <PixelIcon name="bulb" :size="18" />
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="line-clamp-1 text-[15px] font-bold leading-tight">{{ idea.title }}</span>
                                <span class="v3-amt text-[13px]">{{ idea.price_lemo }}<LemoIcon /></span>
                            </span>
                            <PixelIcon name="next" :size="12" />
                        </button>
                    </section>

                    <!-- The family's own templates -->
                    <section class="v3-card flex flex-col overflow-hidden">
                        <div class="flex items-center justify-between gap-3 py-2 pl-[18px] pr-2.5">
                            <h3 class="v3-h3">{{ t('awards.templates.title') }}</h3>
                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm shrink-0" @click="openCreateTemplate">
                                <PixelIcon name="plus" :size="12" />{{ t('awards.templates.new') }}
                            </button>
                        </div>
                        <p class="v3-muted m-0 px-[18px] pb-3 text-sm">{{ t('awards.templates.lead') }}</p>
                        <p v-if="!awardTemplates.length" class="v3-muted m-0 px-[18px] pb-4 text-sm">
                            {{ t('awards.templates.empty') }}
                        </p>
                        <template v-else>
                            <div
                                v-for="template in awardTemplates.slice(0, 4)"
                                :key="template.id"
                                class="v3-li v3-li-top"
                                style="gap: 4px; padding-right: 8px"
                            >
                                <button type="button" class="template-use" @click="useTemplate(template)">
                                    <span class="line-clamp-1 text-[15px] font-bold leading-tight">{{ template.title }}</span>
                                    <span class="v3-amt text-[13px]">{{ template.price_lemo }}<LemoIcon /></span>
                                </button>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-round"
                                    :aria-label="t('actions.edit')"
                                    :title="t('actions.edit')"
                                    @click="openEditTemplate(template)"
                                >
                                    <PixelIcon name="edit" :size="14" />
                                </button>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-round v3-danger"
                                    :aria-label="t('actions.delete')"
                                    :title="t('actions.delete')"
                                    @click="deleteTemplate(template)"
                                >
                                    <PixelIcon name="bin" :size="14" />
                                </button>
                            </div>
                        </template>
                        <div v-if="awardTemplates.length > 4" class="v3-li v3-li-top justify-center">
                            <button type="button" class="v3-link" @click="openCreator('templates')">
                                {{ t('actions.manageAll') }}<PixelIcon name="next" :size="12" />
                            </button>
                        </div>
                    </section>
                </aside>
            </div>
        </div>

        <!-- The creator: a new reward, one of the ideas, or one of the family's templates -->
        <div
            v-if="creatorOpen"
            class="hml-safe-overlay v3-shade fixed inset-0 z-50 flex items-end justify-center sm:items-center"
            role="dialog"
            aria-modal="true"
            aria-labelledby="award-creator-title"
            @click.self="closeCreator"
        >
            <section class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-2xl">
                <header class="v3-dialog-head">
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <h2 id="award-creator-title" class="v3-h3">
                            {{ editingAward ? t('awards.parent.modal.editTitle') : t('awards.parent.modal.title') }}
                        </h2>
                        <p class="v3-muted m-0 text-[15px]">{{ t('awards.parent.creator.lead') }}</p>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                        :aria-label="t('actions.close')"
                        :title="t('actions.close')"
                        @click="closeCreator"
                    >
                        <PixelIcon name="close" :size="14" />
                    </button>
                </header>

                <div class="shrink-0 px-[18px] pb-3 sm:px-6">
                    <V3Segmented v-model="creatorMode" :items="creatorModes" :label="t('awards.parent.creator.lead')" />
                </div>

                <div class="v3-dialog-body">
                    <template v-if="creatorMode === 'create'">
                        <div class="v3-field">
                            <label for="award-title">{{ t('awards.parent.form.titleLabel') }}</label>
                            <input
                                id="award-title"
                                v-model="form.title"
                                type="text"
                                :placeholder="t('awards.parent.form.titlePlaceholder')"
                                class="v3-input"
                            >
                            <div
                                v-if="duplicateMatches.length"
                                class="creator-note v3-pastel v3-lemon flex flex-wrap items-center justify-between gap-x-3"
                            >
                                <span class="text-sm font-semibold">{{ t('awards.parent.duplicateWarning', { count: duplicateMatches.length }) }}</span>
                                <button type="button" class="v3-link" @click="closeCreator(); focusAward(duplicateMatches[0].id)">
                                    {{ t('awards.parent.duplicateOpen') }}
                                </button>
                            </div>
                        </div>

                        <div class="v3-field">
                            <label for="award-description">{{ t('awards.parent.form.descriptionLabel') }}</label>
                            <textarea
                                id="award-description"
                                v-model="form.description"
                                rows="3"
                                :placeholder="t('awards.parent.form.descriptionPlaceholder')"
                                class="v3-input"
                            />
                        </div>

                        <div class="grid gap-[18px] sm:grid-cols-2">
                            <div class="v3-field">
                                <label for="award-price">{{ t('awards.parent.form.priceLabel') }}</label>
                                <input
                                    id="award-price"
                                    v-model.number="form.price_lemo"
                                    type="number"
                                    min="1"
                                    class="v3-input"
                                >
                            </div>
                            <div class="v3-field">
                                <span class="v3-field-label">{{ t('awards.parent.economy.label') }}</span>
                                <div class="flex min-h-12 flex-wrap items-center gap-2">
                                    <span class="v3-pill" :class="economyPill(economyPreview.status)">
                                        {{ economyLabel(economyPreview.status) }}
                                    </span>
                                    <span
                                        v-if="economyPreview.estimatedGoals !== null && economyPreview.estimatedGoals > 0"
                                        class="v3-field-hint"
                                    >
                                        {{ t('awards.parent.economy.goalsEstimate', { count: economyPreview.estimatedGoals }) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <fieldset class="creator-fieldset v3-field">
                            <legend class="v3-field-label">{{ t('awards.parent.audience.label') }}</legend>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    class="v3-choice"
                                    :class="{ 'v3-choice-on': audienceMode === 'all' }"
                                    :aria-pressed="audienceMode === 'all' ? 'true' : 'false'"
                                    @click="setAudience('all')"
                                >
                                    {{ t('awards.parent.audience.all') }}
                                </button>
                                <button
                                    type="button"
                                    class="v3-choice"
                                    :class="{ 'v3-choice-on': audienceMode === 'selected' }"
                                    :aria-pressed="audienceMode === 'selected' ? 'true' : 'false'"
                                    @click="setAudience('selected')"
                                >
                                    {{ t('awards.parent.audience.selected') }}
                                </button>
                            </div>
                            <div v-if="audienceMode === 'selected'" class="grid gap-2 sm:grid-cols-2">
                                <label
                                    v-for="child in children"
                                    :key="child.id"
                                    class="v3-choice creator-check flex items-center gap-3"
                                >
                                    <V3Avatar
                                        :name="child.name"
                                        :src="avatarOf(child.id)"
                                        :tone="kidTone(child)"
                                        :size="28"
                                        @error.capture="markAvatarFailed(child.id)"
                                    />
                                    <span class="flex min-w-0 flex-1 flex-col">
                                        <span class="break-words font-bold leading-tight">{{ child.name }}</span>
                                        <span class="v3-amt text-[13px]">{{ child.balance }}<LemoIcon /></span>
                                    </span>
                                    <input
                                        type="checkbox"
                                        class="sr-only"
                                        :checked="form.child_ids.map(Number).includes(Number(child.id))"
                                        @change="toggleRecipient(child.id)"
                                    >
                                    <PastelCheckbox :state="form.child_ids.map(Number).includes(Number(child.id)) ? 'on' : ''" size="sm" />
                                </label>
                            </div>
                        </fieldset>

                        <label class="creator-check creator-rule flex items-start gap-3" :class="{ 'creator-check--off': !isPremium }">
                            <input
                                v-model="form.recurring"
                                type="checkbox"
                                class="sr-only"
                                :disabled="!isPremium"
                            >
                            <PastelCheckbox :state="form.recurring ? 'on' : ''" size="sm" class="creator-box" />
                            <span class="flex min-w-0 flex-col items-start gap-0.5">
                                <span class="flex flex-wrap items-center gap-2 text-[15px] font-bold">
                                    {{ t('awards.parent.recurring.label') }}
                                    <span class="v3-pill v3-pastel v3-lemon">
                                        <PixelIcon name="crown" :size="12" />{{ t('insights.badgePremium') }}
                                    </span>
                                </span>
                                <span class="v3-field-hint">
                                    {{ isPremium ? t('awards.parent.recurring.lead') : t('awards.parent.recurring.premiumLead') }}
                                </span>
                                <Link v-if="!isPremium" href="/premium?entry=awards_infinity_lock" class="v3-link">
                                    {{ t('awards.parent.recurring.premiumCta') }}
                                </Link>
                            </span>
                        </label>

                        <p
                            v-if="economyPreview.status === 'too_expensive'"
                            class="creator-note v3-pastel v3-peach m-0 text-sm font-semibold"
                        >
                            {{ t('awards.parent.economy.warning', { count: economyPreview.estimatedGoals }) }}
                        </p>
                        <p v-if="formError" class="v3-field-error m-0" role="alert">{{ formError }}</p>
                    </template>

                    <template v-else-if="creatorMode === 'ideas'">
                        <div class="flex flex-wrap items-center justify-between gap-x-3">
                            <p class="v3-muted m-0 text-sm" style="flex: 1 1 220px">{{ t('awards.suggestions.lead') }}</p>
                            <button type="button" class="v3-link" @click="suggestionBrowserOpen = true">
                                {{ t('awardSuggestions.browser.browseAll') }}<PixelIcon name="next" :size="12" />
                            </button>
                        </div>
                        <div class="flex flex-col gap-2">
                            <button
                                v-for="idea in ideaPreview"
                                :key="`${idea.categoryId}-${idea.title}`"
                                type="button"
                                class="creator-row creator-row--button"
                                @click="useIdea(idea)"
                            >
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="truncate text-[15px] font-bold leading-tight">{{ idea.title }}</span>
                                    <span class="v3-muted line-clamp-1 text-[13px]">{{ idea.description }}</span>
                                </span>
                                <span class="v3-amt text-sm">{{ idea.price_lemo }}<LemoIcon /></span>
                            </button>
                        </div>
                    </template>

                    <template v-else>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="v3-muted m-0 text-sm" style="flex: 1 1 220px">{{ t('awards.templates.lead') }}</p>
                            <button type="button" class="v3-btn v3-btn-line v3-btn-sm shrink-0" @click="openCreateTemplate">
                                <PixelIcon name="plus" :size="12" />{{ t('awards.templates.new') }}
                            </button>
                        </div>
                        <p v-if="!awardTemplates.length" class="v3-muted m-0 py-8 text-center text-sm">
                            {{ t('awards.templates.empty') }}
                        </p>
                        <div v-else class="flex flex-col gap-2">
                            <div v-for="template in awardTemplates" :key="template.id" class="creator-row" style="padding-right: 8px">
                                <button type="button" class="template-use" @click="useTemplate(template)">
                                    <span class="truncate text-[15px] font-bold leading-tight">{{ template.title }}</span>
                                    <span class="v3-amt text-[13px]">{{ template.price_lemo }}<LemoIcon /></span>
                                </button>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-round"
                                    :aria-label="t('actions.edit')"
                                    :title="t('actions.edit')"
                                    @click="openEditTemplate(template)"
                                >
                                    <PixelIcon name="edit" :size="14" />
                                </button>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-round v3-danger"
                                    :aria-label="t('actions.delete')"
                                    :title="t('actions.delete')"
                                    @click="deleteTemplate(template)"
                                >
                                    <PixelIcon name="bin" :size="14" />
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <footer v-if="creatorMode === 'create'" class="v3-dialog-foot">
                    <button type="button" class="v3-btn v3-btn-line" @click="closeCreator">
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        type="button"
                        class="v3-btn v3-btn-ink"
                        :disabled="submitting || !form.title.trim() || (Number(form.price_lemo) || 0) < 1"
                        @click="submitAward"
                    >
                        {{ submitting
                            ? t('auth.saving')
                            : editingAward
                                ? t('common.save')
                                : t('actions.create') }}
                    </button>
                </footer>
            </section>
        </div>

        <AwardSuggestionBrowserModal
            v-model:open="suggestionBrowserOpen"
            @select="useIdea"
        />

        <AwardTemplateModal
            v-model:open="templateModalOpen"
            :template="editingTemplate"
            @saved="onTemplateSaved"
            @close="templateModalOpen = false"
        />

        <RejectionReasonModal
            :show="Boolean(rejectionTarget)"
            :subject-title="rejectionTarget?.title || ''"
            :busy="Boolean(rejectingId || rejectingSuggestionId)"
            @close="closeRejectionModal"
            @confirm="confirmRejection"
        />
    </AppLayout>
</template>

<style scoped>
.line-clamp-1 {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 1;
    overflow: hidden;
}

.line-clamp-3 {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    overflow: hidden;
}

/* The shop: as many cards in a row as fit. */
.reward-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr));
    gap: 16px;
}

.reward-card {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 12px;
    min-width: 0;
    border-radius: 24px;
    padding: 14px;
}

/* The reward a link points at (?award=) gets the focus colour around it. */
.reward-card--highlighted { outline: 3px solid #FFD94D; outline-offset: 3px; }

.reward-busy {
    position: absolute;
    inset: 0;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: inherit;
    background-color: rgb(var(--v3-card) / 0.85);
    font-size: 14px;
    font-weight: 700;
}

/* The same row as in Components/Dashboard/DashboardReminders.vue. */
.needs-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    border-radius: 20px;
    padding: 12px 12px 12px 14px;
}
.needs-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1 1 200px; }
.needs-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }

/* On a phone the two answers take a line of their own, side by side. */
@media (max-width: 599px) {
    .needs-text { flex-basis: 110px; }
    .needs-actions { order: 5; flex: 1 1 100%; }
    .needs-actions > .v3-btn { flex: 1 1 0; padding: 0 12px; }
}

/* A kid's chip: the avatar sits close to the edge. */
.kid-chip { padding: 0 16px 0 8px; }

/* A whole row of a side card as one button. */
.side-row {
    width: 100%;
    border: 0;
    border-top: 1px solid rgb(var(--v3-line));
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}
.side-row:hover { background-color: rgb(var(--v3-text) / 0.06); }

/* The creator dialog */
.creator-note { border-radius: 16px; padding: 10px 14px; }

.creator-fieldset { border: 0; margin: 0; padding: 0; }
.creator-fieldset > legend { padding: 0; margin-bottom: 6px; }

/* A label whose checkbox is drawn by PastelCheckbox; the real one keeps the focus. */
.creator-check { cursor: pointer; }
.creator-check:has(input:focus-visible) { outline: 3px solid #FFD94D; outline-offset: 3px; }
.creator-check--off { cursor: not-allowed; }
.creator-check--off .creator-box { opacity: 0.4; }
.creator-rule { border-top: 1px solid rgb(var(--v3-line)); padding-top: 16px; }

.creator-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 56px;
    padding: 8px 14px;
    border-radius: 18px;
    background-color: rgb(var(--v3-text) / 0.05);
}
.creator-row--button {
    width: 100%;
    border: 0;
    font: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}
.creator-row--button:hover { background-color: rgb(var(--v3-text) / 0.1); }

.template-use {
    flex: 1 1 0;
    min-width: 0;
    min-height: 44px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 2px;
    padding: 0;
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: left;
    cursor: pointer;
}
</style>
