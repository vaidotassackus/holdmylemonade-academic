<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useEdgeFade } from '@/composables/useEdgeFade'
import { Head, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Layouts/AppLayout.vue'
import axios from 'axios'
import { playAwardRedeemedSound } from '@/utils/useSounds'
import { fireConfetti, fireBadgeConfetti } from '@/utils/useConfetti'
import EmptyState from '@/Components/EmptyState.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import V3Segmented from '@/Components/V3/V3Segmented.vue'
import AwardSuggestionBrowserModal from '@/Pages/Awards/Partials/AwardSuggestionBrowserModal.vue'
import { trackEvent } from '@/utils/analytics'
import { toast } from '@/utils/toast'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()
const page = usePage()

/** Tabs: shop | pending | suggested | approved  */
const activeTab = ref('shop')
const tabKeys = new Set(['shop', 'pending', 'suggested', 'approved'])
const AWARDS_KID_VIEW_STORAGE_KEY = 'hml.awards.kid.view.v2'
const viewMode = ref('cards')
const viewModes = [
    { key: 'cards', labelKey: 'common.viewCards' },
    { key: 'board', labelKey: 'common.viewBoard' },
]
const viewModeKeys = new Set(viewModes.map((mode) => mode.key))
const boardDraggedItem = ref(null)
const boardDragOverColumnKey = ref(null)
const availableBalance = ref(0)
const savingGoal = ref(null)
const savingGoalSaving = ref(null)
const recentRedeem = ref(null)
const focusedAwardId = computed(() => {
    try {
        const query = (page.url || '').split('?')[1] || ''
        const value = Number(new URLSearchParams(query).get('award') || 0)
        return value > 0 ? value : null
    } catch {
        return null
    }
})

function applyTabFromUrl() {
    try {
        const query = (page.url || '').split('?')[1] || ''
        const tab = new URLSearchParams(query).get('tab')
        if (tab && tabKeys.has(tab)) {
            activeTab.value = tab
        }
    } catch {}
}

function applyViewModeFromStorage() {
    if (typeof window === 'undefined') return
    const stored = window.localStorage.getItem(AWARDS_KID_VIEW_STORAGE_KEY)
    if (stored && viewModeKeys.has(stored)) {
        viewMode.value = stored
    }
}

function setViewMode(nextMode) {
    if (!viewModeKeys.has(nextMode)) return
    if (nextMode === viewMode.value) return
    viewMode.value = nextMode
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(AWARDS_KID_VIEW_STORAGE_KEY, nextMode)
    }
}

function readBalanceFromPage() {
    return Math.max(0, Number(page?.props?.balance ?? 0) || 0)
}

function syncAvailableBalance(nextBalance = null) {
    availableBalance.value = nextBalance === null
        ? readBalanceFromPage()
        : Math.max(0, Number(nextBalance) || 0)
    if (savingGoal.value) {
        applySavingGoal(savingGoal.value)
    }
}

function onLemoUpdated(event) {
    syncAvailableBalance(event?.detail ?? null)
}

/** State */
const shop = ref([])     // parduotuvės apdovanojimai (aktyvūs/nepanaudoti)
const owned = ref([])    // išpirkti įrašai su award + status
const suggestions = ref([]) // vaiko pasiūlyti apdovanojimai

const loadingShop  = ref(true)
const loadingOwned = ref(true)
const loadingSuggestions = ref(true)
const redeeming    = ref(null)   // awardId arba null
const q            = ref('')     // paieškai

const suggestOpen = ref(false)
const suggestionBrowserOpen = ref(false)
const suggestSubmitting = ref(false)
const suggestError = ref('')
const editingSuggestionId = ref(null)
const openSuggestionMenuId = ref(null)
const suggestForm = ref({
    title: '',
    description: '',
    price_lemo: 1,
})

/** Toast helper */
/* ---------------- CSRF helpers ---------------- */
async function fetchCsrfStrict () {
    // XSRF slapukas + sesija
    await axios.get('/sanctum/csrf-cookie', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    // Sesijos CSRF token’as (atitinka VerifyCsrfToken)
    const r = await axios.get('/_csrf-json', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    return r?.data?.token || ''
}
function readXsrfCookie () {
    try {
        const raw = (document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch { return '' }
}

/** Data load */
async function loadShop() {
    loadingShop.value = true
    try {
        const { data } = await axios.get('/awards/shop-web', { withCredentials: true })
        shop.value = Array.isArray(data) ? data : (data?.awards ?? data?.data ?? [])
        applySavingGoal(Array.isArray(data) ? null : (data?.saving_goal ?? null))
    } catch (e) {
        shop.value = []
        applySavingGoal(null)
        toast(t('awards.toast.shopLoadError'), 'error')
    } finally {
        loadingShop.value = false
    }
}

async function loadOwned() {
    loadingOwned.value = true
    try {
        const { data } = await axios.get('/awards/redemptions-web', { withCredentials: true })
        owned.value = Array.isArray(data) ? data : (data?.data ?? [])
    } catch (e) {
        owned.value = []
        toast(t('awards.toast.ownedLoadError'), 'error')
    } finally {
        loadingOwned.value = false
    }
}

async function loadSuggestions() {
    loadingSuggestions.value = true
    try {
        const { data } = await axios.get('/awards/suggestions-web', { withCredentials: true })
        suggestions.value = Array.isArray(data) ? data : (data?.data ?? [])
    } catch (e) {
        suggestions.value = []
    } finally {
        loadingSuggestions.value = false
    }
}

/** Redeem */
async function redeem(id, { switchToPendingTab = true } = {}) {
    if (!id) return
    const sourceAward = shop.value.find((award) => award.id === id) || null
    if (sourceAward && !canRedeemAward(sourceAward)) {
        toast(t('awards.kid.card.needMoreLemo', { count: missingLemoForAward(sourceAward) }), 'error')
        return
    }
    redeeming.value = id
    try {
        // „šviežias“ CSRF prieš POST (ypač pirmas po login'o)
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const { data } = await axios.post(
            `/awards/${id}/redeem-web`,
            { _token: sessionCsrf },
            {
                withCredentials: true,
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': sessionCsrf,   // sesijos CSRF (VerifyCsrfToken)
                    'X-XSRF-TOKEN': xsrfFromCookie // iš XSRF-TOKEN slapuko
                },
            }
        )

        // Perkeliame iš shop -> owned (pending) be pilno reload
        const idx = shop.value.findIndex(a => a.id === id)
        if (idx !== -1) {
            const award = shop.value[idx]
            shop.value.splice(idx, 1)

            if (data && data.redemption) {
                owned.value.unshift(data.redemption) // su award ir statusu (pending)
            } else {
                owned.value.unshift({
                    id: Math.random(),
                    award,
                    status: 'pending',
                    created_at: new Date().toISOString(),
                    updated_at: new Date().toISOString(),
                })
            }
        }

        // Atnaujinam header balansą, jei serveris grąžino
        if (data && typeof data.balance === 'number') {
            syncAvailableBalance(data.balance)
            window.dispatchEvent(new CustomEvent('lemo:updated', { detail: data.balance }))
        }

        if (Object.prototype.hasOwnProperty.call(data || {}, 'saving_goal')) {
            applySavingGoal(data?.saving_goal ?? null)
        } else if (Number(savingGoal.value?.award_id) === Number(id)) {
            applySavingGoal(null)
        }

        recentRedeem.value = {
            title: data?.redemption?.award?.title || sourceAward?.title || '',
        }

        trackEvent('award_redeem_requested', {
            price_lemo: Number(sourceAward?.price_lemo ?? 0) || null,
            source: 'awards',
        })

        // Celebration!
        playAwardRedeemedSound()
        fireConfetti(false) // false = don't play sound (we already played awardRedeemedSound)

        // Check for achievement badges (like Reward Hunter)
        const newBadges = data.new_badges || []
        if (newBadges.length > 0) {
            setTimeout(() => fireBadgeConfetti(), 800) // Extra celebration for badge!
            newBadges.forEach(badge => {
                setTimeout(() => {
                    const badgeTitle = t(`badges.achievement.${badge.badge_type}.title`)
                    toast(`${badgeTitle}: ${badge.threshold}!`)
                }, 1200)
            })
        }

        // Perjungiam į „Laukia patvirtinimo" tik cards režime
        if (switchToPendingTab) {
            activeTab.value = 'pending'
        }
        toast(t('awards.toast.redeemSuccess'))
    } catch (e) {
        const msg = e?.response?.data?.message ?? t('awards.toast.redeemError')
        toast(msg, 'error')
    } finally {
        redeeming.value = null
    }
}

function normalizeSavingGoal(goal) {
    if (!goal || !goal.award_id) return null

    const price = Math.max(0, Number(goal.price_lemo) || 0)
    const balance = availableBalance.value
    const progress = price > 0
        ? Math.max(0, Math.min(100, Math.round((balance / price) * 100)))
        : 100

    return {
        ...goal,
        award_id: Number(goal.award_id),
        price_lemo: price,
        remaining_lemo: Math.max(0, price - balance),
        progress,
        can_redeem: price > 0 && balance >= price,
    }
}

function applySavingGoal(goal) {
    savingGoal.value = normalizeSavingGoal(goal)
}

function isSavingTarget(award) {
    return Number(savingGoal.value?.award_id || 0) === Number(award?.id || 0)
}

function savingProgressForAward(award) {
    if (!isSavingTarget(award)) return rewardAffordabilityProgress(award)
    return savingGoal.value?.progress ?? rewardAffordabilityProgress(award)
}

function savingRemainingForAward(award) {
    return Math.max(0, (Number(award?.price_lemo) || 0) - availableBalance.value)
}

async function setSavingGoal(id) {
    if (!id) return
    savingGoalSaving.value = id

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const { data } = await axios.post(
            `/awards/${id}/saving-goal-web`,
            { _token: sessionCsrf },
            {
                withCredentials: true,
                headers: {
                    'Cache-Control': 'no-cache',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': sessionCsrf,
                    'X-XSRF-TOKEN': xsrfFromCookie,
                },
            }
        )

        applySavingGoal(data?.saving_goal ?? null)
        toast(t('awards.saving.toastSet'))
    } catch (e) {
        toast(e?.response?.data?.message || t('awards.saving.toastError'), 'error')
    } finally {
        savingGoalSaving.value = null
    }
}

async function clearSavingGoal() {
    savingGoalSaving.value = 'clear'

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        await axios.delete('/awards/saving-goal-web', {
            data: { _token: sessionCsrf },
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        applySavingGoal(null)
        toast(t('awards.saving.toastClear'))
    } catch (e) {
        toast(e?.response?.data?.message || t('awards.saving.toastError'), 'error')
    } finally {
        savingGoalSaving.value = null
    }
}

function resetSuggestForm() {
    suggestForm.value = {
        title: '',
        description: '',
        price_lemo: 1,
    }
    editingSuggestionId.value = null
    suggestError.value = ''
}

function openSuggestComposer(prefill = null) {
    resetSuggestForm()

    if (prefill) {
        suggestForm.value = {
            title: prefill.title || '',
            description: prefill.description || '',
            price_lemo: Number(prefill.price_lemo) || 1,
        }
    }

    suggestOpen.value = true
}

function useAwardIdea(idea) {
    openSuggestComposer(idea)
}

function closeSuggestModal() {
    suggestOpen.value = false
    resetSuggestForm()
}

function toggleSuggestionMenu(id) {
    openSuggestionMenuId.value = openSuggestionMenuId.value === id ? null : id
}

function closeSuggestionMenu() {
    openSuggestionMenuId.value = null
}

function openSuggestionEditor(suggestion) {
    if (!suggestion || suggestion.status !== 'pending') return

    closeSuggestionMenu()
    editingSuggestionId.value = suggestion.id
    suggestForm.value = {
        title: suggestion.title || '',
        description: suggestion.description || '',
        price_lemo: Number(suggestion.price_lemo) || 1,
    }
    suggestError.value = ''
    suggestOpen.value = true
}

function canEditSuggestion(suggestion) {
    return suggestion?.status === 'pending'
}

function suggestionStatusLabel(status) {
    const normalized = ['pending', 'approved', 'rejected'].includes(status) ? status : 'pending'

    return t(`awards.suggest.status.${normalized}`)
}

// The pastel of a wish's state: sky waits, mint is approved, peach is "not now".
function suggestionTone(status) {
    if (status === 'approved') return 'mint'
    if (status === 'rejected') return 'peach'

    return 'sky'
}

function openApprovedSuggestionAward(suggestion) {
    const awardId = Number(suggestion?.created_award_id || 0)
    if (!awardId) return

    activeTab.value = 'shop'
    setViewMode('cards')
    q.value = ''

    nextTick(() => {
        const element = document.getElementById(`kid-award-${awardId}`)
        element?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    })
}

async function removeSuggestion(suggestion) {
    if (!suggestion || suggestion.status !== 'pending') return
    if (!confirm(t('awards.suggest.confirmDelete'))) return

    closeSuggestionMenu()

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const { data } = await axios.delete(`/awards/suggestions/${suggestion.id}/delete-web`, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        const removedId = data?.id ?? suggestion.id
        suggestions.value = suggestions.value.filter((item) => item.id !== removedId)
        toast(t('awards.suggest.toast.deleted'))
    } catch (e) {
        toast(e?.response?.data?.message || t('awards.suggest.toast.deleteError'), 'error')
    }
}

const isEditingSuggestion = computed(() => editingSuggestionId.value !== null)
const suggestModalTitle = computed(() => (
    isEditingSuggestion.value ? t('awards.suggest.modal.editTitle') : t('awards.suggest.modal.title')
))
const suggestModalLead = computed(() => (
    isEditingSuggestion.value ? t('awards.suggest.modal.editLead') : t('awards.suggest.modal.lead')
))
const suggestSubmitLabel = computed(() => (
    isEditingSuggestion.value ? t('awards.suggest.btn.save') : t('awards.suggest.btn.send')
))

async function submitSuggestion() {
    if (!suggestForm.value.title.trim() || (Number(suggestForm.value.price_lemo) || 0) < 1) {
        suggestError.value = t('awards.suggest.form.errorRequired')
        return
    }

    suggestSubmitting.value = true
    suggestError.value = ''

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            title: suggestForm.value.title.trim(),
            description: (suggestForm.value.description || '').trim() || null,
            price_lemo: Number(suggestForm.value.price_lemo) || 1,
            _token: sessionCsrf,
        }
        const requestConfig = {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        }

        const isEditing = editingSuggestionId.value !== null
        const { data } = isEditing
            ? await axios.put(`/awards/suggestions/${editingSuggestionId.value}/update-web`, payload, requestConfig)
            : await axios.post('/awards/suggestions-web', payload, requestConfig)

        if (data && data.id) {
            const existingIndex = suggestions.value.findIndex((suggestion) => suggestion.id === data.id)
            if (existingIndex !== -1) {
                suggestions.value.splice(existingIndex, 1, data)
            } else {
                suggestions.value.unshift(data)
            }
        } else {
            await loadSuggestions()
        }

        closeSuggestModal()
        activeTab.value = 'suggested'
        toast(t(isEditing ? 'awards.suggest.toast.updated' : 'awards.suggest.toast.sent'))
    } catch (e) {
        const isEditing = editingSuggestionId.value !== null
        suggestError.value =
            e?.response?.data?.message ||
            e?.response?.data?.errors?.title?.[0] ||
            e?.response?.data?.errors?.price_lemo?.[0] ||
            t(isEditing ? 'awards.suggest.toast.updateError' : 'awards.suggest.toast.error')
    } finally {
        suggestSubmitting.value = false
    }
}

/** Counts */
const counts = computed(() => {
    const pending = owned.value.filter(r => r.status === 'pending').length
    const suggested = suggestions.value.length
    const approved = owned.value.filter(r => r.status === 'approved' || r.status === 'delivered').length
    return {
        shop: shop.value.length,
        pending,
        suggested,
        approved,
    }
})

/** Filtering */
const filteredShop = computed(() => {
    const query = q.value.trim().toLowerCase()
    const list = !query
        ? [...shop.value]
        : shop.value.filter(a =>
        (`${a.title ?? ''} ${a.description ?? ''}`).toLowerCase().includes(query)
    )

    return list.sort((a, b) => {
        if (focusedAwardId.value) {
            if ((a?.id ?? null) === focusedAwardId.value) return -1
            if ((b?.id ?? null) === focusedAwardId.value) return 1
        }

        const aRedeemable = canRedeemAward(a)
        const bRedeemable = canRedeemAward(b)
        if (aRedeemable !== bRedeemable) return aRedeemable ? -1 : 1

        const remainingDifference = missingLemoForAward(a) - missingLemoForAward(b)
        if (remainingDifference !== 0) return remainingDifference

        return (Number(a?.price_lemo) || 0) - (Number(b?.price_lemo) || 0)
    })
})
const focusedShopAward = computed(() => filteredShop.value.find((award) => award?.id === focusedAwardId.value) || null)

function canRedeemAward(award) {
    return (Number(award?.price_lemo) || 0) <= availableBalance.value
}

function missingLemoForAward(award) {
    return Math.max(0, (Number(award?.price_lemo) || 0) - availableBalance.value)
}

function rewardAffordabilityProgress(award) {
    const target = Number(award?.price_lemo) || 0
    if (target <= 0) return 100
    return Math.max(0, Math.min(100, Math.round((availableBalance.value / target) * 100)))
}

const filteredPending = computed(() => {
    const list = owned.value
        .filter(r => r.status === 'pending')
        .sort((a, b) => String(b.created_at || '').localeCompare(String(a.created_at || '')))

    const query = q.value.trim().toLowerCase()
    if (!query) return list
    return list.filter(r =>
        (`${r.award?.title ?? ''} ${r.award?.description ?? ''}`).toLowerCase().includes(query)
    )
})

const filteredSuggested = computed(() => {
    const list = suggestions.value
        .slice()
        .sort((a, b) => String(b.updated_at || b.created_at || '').localeCompare(String(a.updated_at || a.created_at || '')))

    const query = q.value.trim().toLowerCase()
    if (!query) return list
    return list.filter(s =>
        (`${s.title ?? ''} ${s.description ?? ''}`).toLowerCase().includes(query)
    )
})

const filteredApproved = computed(() => {
    const list = owned.value.filter(r => r.status === 'approved' || r.status === 'delivered')
    const query = q.value.trim().toLowerCase()
    if (!query) return list
    return list.filter(r =>
        (`${r.award?.title ?? ''} ${r.award?.description ?? ''}`).toLowerCase().includes(query)
    )
})

const boardItems = computed(() => {
    const query = q.value.trim().toLowerCase()

    let items = [
        ...shop.value.map((a) => ({ type: 'shop_award', ...a })),
        ...owned.value
            .filter((r) => r.status === 'pending')
            .map((r) => ({ type: 'pending_redemption', ...r })),
        ...suggestions.value.map((s) => ({ type: 'suggestion', ...s })),
        ...owned.value
            .filter((r) => r.status === 'approved' || r.status === 'delivered')
            .map((r) => ({ type: 'approved_redemption', ...r })),
    ]

    if (query) {
        items = items.filter((item) => {
            const title = item.type === 'shop_award' || item.type === 'suggestion'
                ? (item.title ?? '')
                : (item.award?.title ?? '')
            const description = item.type === 'shop_award' || item.type === 'suggestion'
                ? (item.description ?? '')
                : (item.award?.description ?? '')
            return `${title} ${description}`.toLowerCase().includes(query)
        })
    }

    return items.sort((a, b) => String(b.updated_at || b.created_at || '').localeCompare(String(a.updated_at || a.created_at || '')))
})

const awardBoardColumnConfig = [
    { key: 'shop', labelKey: 'awards.tabs.shop' },
    { key: 'pending', labelKey: 'awards.tabs.pending' },
    { key: 'suggested', labelKey: 'awards.tabs.suggested' },
    { key: 'approved', labelKey: 'awards.tabs.approved' },
]

function boardColumnKeyForItem(item) {
    if (item?.type === 'shop_award') return 'shop'
    if (item?.type === 'pending_redemption') return 'pending'
    if (item?.type === 'suggestion') return 'suggested'
    return 'approved'
}

const awardBoardColumns = computed(() =>
    awardBoardColumnConfig.map((column) => ({
        ...column,
        items: boardItems.value.filter((item) => boardColumnKeyForItem(item) === column.key),
    })),
)

const isBoardLoading = computed(() => loadingShop.value || loadingOwned.value || loadingSuggestions.value)

function isBoardItemDraggable(item) {
    if (!item?.id) return false
    return item.type === 'shop_award' && redeeming.value === null && canRedeemAward(item)
}

function onBoardItemDragStart(event, item) {
    if (!isBoardItemDraggable(item)) {
        event.preventDefault()
        return
    }

    boardDraggedItem.value = {
        id: item.id,
        type: item.type,
        fromColumn: boardColumnKeyForItem(item),
    }

    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move'
        event.dataTransfer.setData('text/plain', `award:${item.id}`)
    }
}

function onBoardItemDragEnd() {
    boardDraggedItem.value = null
    boardDragOverColumnKey.value = null
}

function onBoardColumnDragOver(columnKey) {
    if (!boardDraggedItem.value) return
    boardDragOverColumnKey.value = columnKey
}

function onBoardColumnDragLeave(columnKey) {
    if (boardDragOverColumnKey.value === columnKey) {
        boardDragOverColumnKey.value = null
    }
}

async function onBoardColumnDrop(targetColumnKey) {
    const dragged = boardDraggedItem.value
    boardDraggedItem.value = null
    boardDragOverColumnKey.value = null

    if (!dragged?.id || !dragged?.type) return
    if (dragged.fromColumn === targetColumnKey) return

    if (dragged.type === 'shop_award' && dragged.fromColumn === 'shop' && targetColumnKey === 'pending') {
        await redeem(dragged.id, { switchToPendingTab: false })
        return
    }

    toast(t('awards.board.drag.unsupportedMoveKid'), 'error')
}

/* ---------------- presentation (the v3 look) ---------------- */
const headerCounts = computed(() => [
    t('awards.kid.summary.shop', counts.value.shop, { count: counts.value.shop }),
    t('awards.kid.summary.pending', counts.value.pending, { count: counts.value.pending }),
].join(' · '))

const segmentItems = computed(() => awardBoardColumnConfig.map((tab) => ({
    key: tab.key,
    label: t(tab.labelKey),
    count: counts.value[tab.key] ?? 0,
})))

// The shop in two groups: what the balance already covers, and what still needs saving.
const shopRedeemable = computed(() => filteredShop.value.filter((award) => canRedeemAward(award)))
const shopSavingFor = computed(() => filteredShop.value.filter((award) => !canRedeemAward(award)))

// One shape for a redemption and for a wish, so the lists and the board draw them alike.
function statusRow(item, isWish = false) {
    const source = isWish ? item : (item?.award ?? {})
    let tone = 'sky'
    let label = t('status.awaiting')
    let date = item?.created_at

    if (isWish) {
        tone = suggestionTone(item?.status)
        label = suggestionStatusLabel(item?.status)
        date = item?.updated_at || item?.created_at
    } else if (item?.status === 'approved' || item?.status === 'delivered') {
        tone = 'mint'
        label = item.status === 'delivered' ? t('awards.badge.delivered') : t('awards.badge.approved')
        date = item?.updated_at || item?.created_at
    }

    return {
        id: item?.id,
        item,
        isWish,
        title: source?.title ?? '',
        description: source?.description ?? '',
        price: source?.price_lemo ?? 0,
        date: String(date || '').slice(0, 10),
        tone,
        label,
    }
}

// The tab that is open, when it is not the shop: its rows and its empty state.
const statusPane = computed(() => {
    if (activeTab.value === 'pending') {
        return {
            loading: loadingOwned.value,
            rows: filteredPending.value.map((item) => statusRow(item)),
            icon: 'wait',
            tone: 'sky',
            emptyTitle: t('awards.empty.pending.title'),
            emptyLead: t('awards.empty.pending.lead'),
            canSuggest: false,
        }
    }

    if (activeTab.value === 'suggested') {
        return {
            loading: loadingSuggestions.value,
            rows: filteredSuggested.value.map((item) => statusRow(item, true)),
            icon: 'heart',
            tone: 'berry',
            emptyTitle: t('awards.empty.suggested.title'),
            emptyLead: t('awards.empty.suggested.lead'),
            canSuggest: true,
        }
    }

    if (activeTab.value === 'approved') {
        return {
            loading: loadingOwned.value,
            rows: filteredApproved.value.map((item) => statusRow(item)),
            icon: 'gift',
            tone: 'mint',
            emptyTitle: t('awards.empty.approved.title'),
            emptyLead: t('awards.empty.approved.lead'),
            canSuggest: false,
        }
    }

    return null
})

// The newest wishes, for the short list next to the shop.
const SIDE_WISHES_LIMIT = 5
const sideWishes = computed(() => suggestions.value
    .slice()
    .sort((a, b) => String(b.updated_at || b.created_at || '').localeCompare(String(a.updated_at || a.created_at || '')))
    .slice(0, SIDE_WISHES_LIMIT)
    .map((item) => statusRow(item, true)))

const boardColumnsView = computed(() => awardBoardColumns.value.map((column) => ({
    ...column,
    entries: column.items.map((item) => ({
        item,
        row: item.type === 'shop_award' ? null : statusRow(item, item.type === 'suggestion'),
    })),
})))

// On a phone the board's columns scroll sideways; the edge with more columns
// behind it fades out.
const boardEl = ref(null)
const { moreStart: boardMoreStart, moreEnd: boardMoreEnd } = useEdgeFade(boardEl)

function scrollToFocusedAward() {
    if (typeof window === 'undefined' || !focusedAwardId.value) return
    window.requestAnimationFrame(() => {
        const element = document.getElementById(`kid-award-${focusedAwardId.value}`)
        element?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    })
}

function handleDocumentClick(event) {
    if (!openSuggestionMenuId.value) return
    if (!(event.target instanceof Element)) {
        closeSuggestionMenu()
        return
    }

    const selector = `[data-suggestion-menu-root="${openSuggestionMenuId.value}"]`
    if (event.target.closest(selector)) return
    closeSuggestionMenu()
}

function handleEscape(event) {
    if (event.key !== 'Escape') return
    closeSuggestionMenu()
}

onMounted(async () => {
    applyTabFromUrl()
    viewMode.value = 'cards'
    syncAvailableBalance()
    window.addEventListener('lemo:updated', onLemoUpdated)
    document.addEventListener('click', handleDocumentClick)
    window.addEventListener('keydown', handleEscape)
    if (focusedAwardId.value) {
        activeTab.value = 'shop'
        setViewMode('cards')
    }
    await Promise.all([loadShop(), loadOwned(), loadSuggestions()])
    if (focusedAwardId.value && activeTab.value === 'shop') {
        scrollToFocusedAward()
    }
})

onBeforeUnmount(() => {
    window.removeEventListener('lemo:updated', onLemoUpdated)
    document.removeEventListener('click', handleDocumentClick)
    window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
    <Head :title="t('awards.title')" />

    <AppLayout look="v3">
        <div class="v3 v3-page hml-content-page">
            <V3PageHeader :eyebrow="headerCounts" :title="t('awards.title')">
                <template #actions>
                    <span
                        class="v3-balance"
                        role="img"
                        :aria-label="`${t('family.lemoTooltipTitle')}: ${availableBalance}`"
                    >
                        {{ availableBalance }}<LemoIcon />
                    </span>
                </template>
            </V3PageHeader>

            <!-- Tabs + search -->
            <div class="hml-goals-toolbar flex flex-wrap items-center justify-between gap-3">
                <V3Segmented
                    v-if="viewMode === 'cards'"
                    v-model="activeTab"
                    :items="segmentItems"
                    :label="t('awards.title')"
                />
                <input
                    v-model="q"
                    type="search"
                    :placeholder="t('awards.search')"
                    :aria-label="t('awards.search')"
                    class="v3-input"
                    style="flex: 1 1 220px; max-width: 320px"
                >
            </div>

            <div class="v3-cols hml-content-layout">
                <div class="v3-cols-main">
                    <template v-if="viewMode === 'cards'">
                        <!-- Shop -->
                        <div v-show="activeTab === 'shop'" class="flex flex-col gap-8">
                            <!-- The reward a link pointed at (?award=) -->
                            <section
                                v-if="focusedShopAward"
                                class="v3-block v3-pastel v3-lemon flex flex-wrap items-end justify-between gap-4"
                            >
                                <div class="flex min-w-0 flex-col items-start gap-2" style="flex: 1 1 280px">
                                    <span class="v3-pill v3-pill-card">{{ t('awards.kid.focus.badge') }}</span>
                                    <h2 class="v3-h3">{{ t('awards.kid.focus.title') }}</h2>
                                    <p class="m-0 text-[15px] font-medium">
                                        {{ t('awards.kid.focus.body', { title: focusedShopAward.title, price: focusedShopAward.price_lemo }) }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-ink"
                                    @click="canRedeemAward(focusedShopAward) ? redeem(focusedShopAward.id) : scrollToFocusedAward()"
                                >
                                    {{ t(canRedeemAward(focusedShopAward) ? 'awards.kid.focus.redeemCta' : 'awards.kid.focus.cta') }}
                                </button>
                            </section>

                            <!-- What the kid is saving for, on berry (the colour of rewards) -->
                            <section
                                v-if="savingGoal"
                                class="v3-hero v3-pastel v3-berry saving-hero"
                                :aria-label="t('awards.saving.title', { title: savingGoal.title })"
                            >
                                <LedDisplay show="gift" :size="120" />
                                <div class="flex min-w-0 flex-col items-start gap-2.5" style="flex: 1 1 280px">
                                    <span class="v3-label">{{ t('awards.saving.badge') }}</span>
                                    <h2 class="v3-h1 saving-title break-words">{{ savingGoal.title }}</h2>
                                    <PixelProgress
                                        :value="savingGoal.progress"
                                        :label="t('awards.saving.progress', { progress: savingGoal.progress })"
                                        large
                                        class="saving-bar"
                                    />
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[15px] font-bold">
                                        <span class="v3-amt">{{ availableBalance }} / {{ savingGoal.price_lemo }}<LemoIcon /></span>
                                        <span>
                                            {{
                                                savingGoal.can_redeem
                                                    ? t('awards.saving.ready')
                                                    : t('awards.saving.remaining', { count: savingGoal.remaining_lemo })
                                            }}
                                        </span>
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-2">
                                        <button
                                            v-if="savingGoal.can_redeem"
                                            type="button"
                                            class="v3-btn v3-btn-ink"
                                            :disabled="redeeming === savingGoal.award_id"
                                            @click="redeem(savingGoal.award_id)"
                                        >
                                            {{ redeeming === savingGoal.award_id ? t('awards.btn.redeeming') : t('awards.btn.redeem') }}
                                        </button>
                                        <button
                                            type="button"
                                            class="v3-btn v3-btn-line"
                                            :disabled="savingGoalSaving === 'clear'"
                                            @click="clearSavingGoal"
                                        >
                                            {{ t('awards.saving.clear') }}
                                        </button>
                                    </div>
                                </div>
                            </section>

                            <div v-if="loadingShop" class="grid gap-3 sm:grid-cols-2" aria-hidden="true">
                                <div v-for="i in 4" :key="i" class="v3-skel" style="height: 120px; border-radius: 24px" />
                            </div>

                            <EmptyState
                                v-else-if="!filteredShop.length"
                                look="v3"
                                icon="gift"
                                tone="berry"
                                :title="t('awards.empty.shop.title')"
                                :description="t('awards.empty.shop.lead')"
                            />

                            <template v-else>
                                <!-- What the balance already covers -->
                                <section v-if="shopRedeemable.length" class="flex flex-col gap-4">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <h2 class="v3-h2">{{ t('awards.badge.available') }}</h2>
                                        <span class="v3-muted v3-num text-base font-semibold">{{ shopRedeemable.length }}</span>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <article
                                            v-for="a in shopRedeemable"
                                            :id="`kid-award-${a.id}`"
                                            :key="a.id"
                                            class="v3-card shop-card"
                                            :class="{ 'shop-card--focused': a.id === focusedAwardId }"
                                        >
                                            <div class="flex items-start gap-3">
                                                <span class="v3-icon-tile v3-pastel v3-berry">
                                                    <PixelIcon name="gift" :size="20" />
                                                </span>
                                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                                    <h3 class="shop-card-title">{{ a.title }}</h3>
                                                    <p v-if="a.description" class="v3-muted m-0 break-words text-sm">{{ a.description }}</p>
                                                    <span class="v3-amt text-sm">{{ a.price_lemo }}<LemoIcon /></span>
                                                </div>
                                            </div>
                                            <div class="mt-auto flex flex-wrap items-center justify-end gap-2">
                                                <span v-if="isSavingTarget(a)" class="v3-pill v3-pastel v3-berry mr-auto">
                                                    <PixelIcon name="gift" :size="12" />{{ t('awards.saving.current') }}
                                                </span>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="v3-btn v3-btn-line v3-btn-sm"
                                                    :disabled="savingGoalSaving === a.id"
                                                    @click="setSavingGoal(a.id)"
                                                >
                                                    {{ savingGoalSaving === a.id ? t('auth.saving') : t('awards.saving.set') }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="v3-btn v3-btn-ink"
                                                    :disabled="redeeming === a.id || !canRedeemAward(a)"
                                                    @click="redeem(a.id)"
                                                >
                                                    {{ redeeming === a.id ? t('awards.btn.redeeming') : t('awards.btn.redeem') }}
                                                </button>
                                            </div>
                                        </article>
                                    </div>
                                </section>

                                <!-- What still needs saving -->
                                <section v-if="shopSavingFor.length" class="flex flex-col gap-4">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <h2 class="v3-h2">{{ t('awards.kid.card.notEnoughYet') }}</h2>
                                        <span class="v3-muted v3-num text-base font-semibold">{{ shopSavingFor.length }}</span>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <article
                                            v-for="a in shopSavingFor"
                                            :id="`kid-award-${a.id}`"
                                            :key="a.id"
                                            class="v3-card shop-card"
                                            :class="{ 'shop-card--focused': a.id === focusedAwardId }"
                                        >
                                            <div class="flex items-start justify-between gap-3">
                                                <h3 class="shop-card-title min-w-0">{{ a.title }}</h3>
                                                <span class="v3-amt text-sm">{{ a.price_lemo }}<LemoIcon /></span>
                                            </div>
                                            <p v-if="a.description" class="v3-muted m-0 break-words text-sm">{{ a.description }}</p>
                                            <PixelProgress
                                                :value="savingProgressForAward(a)"
                                                :label="t('awards.saving.progress', { progress: savingProgressForAward(a) })"
                                            />
                                            <div class="mt-auto flex flex-wrap items-center justify-between gap-2">
                                                <span class="v3-muted v3-num text-[13px] font-semibold">
                                                    {{ t('awards.saving.remaining', { count: savingRemainingForAward(a) }) }}
                                                </span>
                                                <span v-if="isSavingTarget(a)" class="v3-pill v3-pastel v3-berry">
                                                    <PixelIcon name="gift" :size="12" />{{ t('awards.saving.current') }}
                                                </span>
                                                <button
                                                    v-else
                                                    type="button"
                                                    class="v3-btn v3-btn-line v3-btn-sm"
                                                    :disabled="savingGoalSaving === a.id"
                                                    @click="setSavingGoal(a.id)"
                                                >
                                                    {{ savingGoalSaving === a.id ? t('auth.saving') : t('awards.saving.set') }}
                                                </button>
                                            </div>
                                        </article>
                                    </div>
                                </section>
                            </template>
                        </div>

                        <!-- Waiting for a parent, the wishes, approved or delivered -->
                        <div v-if="statusPane" class="flex flex-col gap-5">
                            <section
                                v-if="activeTab === 'pending' && recentRedeem"
                                class="v3-block v3-pastel v3-sky flex flex-col items-start gap-2"
                            >
                                <span class="v3-pill v3-pill-card">{{ t('awards.kid.redeemPending.badge') }}</span>
                                <h2 class="v3-h3">{{ t('awards.kid.redeemPending.title') }}</h2>
                                <p class="m-0 text-[15px] font-medium">
                                    {{ t('awards.kid.redeemPending.body', { title: recentRedeem.title }) }}
                                </p>
                            </section>

                            <div v-if="statusPane.loading" class="flex flex-col gap-2.5" aria-hidden="true">
                                <div v-for="i in 4" :key="i" class="v3-skel" style="height: 64px; border-radius: 20px" />
                            </div>

                            <EmptyState
                                v-else-if="!statusPane.rows.length"
                                look="v3"
                                :icon="statusPane.icon"
                                :tone="statusPane.tone"
                                :title="statusPane.emptyTitle"
                                :description="statusPane.emptyLead"
                                :show-action="statusPane.canSuggest"
                                :action-text="t('awards.btn.suggest')"
                                @action="openSuggestComposer()"
                            />

                            <div v-else class="v3-card flex flex-col">
                                <div v-for="row in statusPane.rows" :key="row.id" class="v3-li status-row">
                                    <span class="v3-icon-tile v3-pastel v3-berry status-tile">
                                        <PixelIcon :name="row.isWish ? 'heart' : 'gift'" :size="18" />
                                    </span>
                                    <div class="flex min-w-0 flex-col gap-1" style="flex: 1 1 200px">
                                        <span class="break-words text-[17px] font-bold leading-tight">{{ row.title }}</span>
                                        <span v-if="row.description" class="v3-muted break-words text-sm">{{ row.description }}</span>
                                        <span class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[13px] font-semibold">
                                            <span class="v3-amt">{{ row.price }}<LemoIcon /></span>
                                            <span class="v3-muted v3-num">{{ row.date }}</span>
                                        </span>
                                    </div>
                                    <div class="ml-auto flex flex-wrap items-center justify-end gap-2">
                                        <button
                                            v-if="row.isWish && row.item.status === 'approved' && row.item.created_award_id"
                                            type="button"
                                            class="v3-btn v3-btn-line v3-btn-sm"
                                            @click="openApprovedSuggestionAward(row.item)"
                                        >
                                            {{ t('awards.suggest.btn.viewAward') }}
                                        </button>
                                        <span class="v3-pill v3-pastel" :class="`v3-${row.tone}`">{{ row.label }}</span>
                                        <div
                                            v-if="row.isWish && canEditSuggestion(row.item)"
                                            :data-suggestion-menu-root="row.id"
                                            class="relative shrink-0"
                                        >
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-round"
                                                :aria-label="t('actions.more')"
                                                :aria-expanded="openSuggestionMenuId === row.id ? 'true' : 'false'"
                                                @click.stop="toggleSuggestionMenu(row.id)"
                                            >
                                                <PixelIcon name="more" :size="16" />
                                            </button>
                                            <div v-if="openSuggestionMenuId === row.id" class="v3-card v3-popover v3-rowmenu">
                                                <button type="button" class="v3-menu-item" @click="openSuggestionEditor(row.item)">
                                                    <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                                                </button>
                                                <button type="button" class="v3-menu-item v3-danger" @click="removeSuggestion(row.item)">
                                                    <PixelIcon name="bin" :size="14" />{{ t('actions.delete') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Board: the four lists side by side. A reward dragged from the shop to "pending" is redeemed. -->
                    <div v-else class="flex flex-col gap-4">
                        <div v-if="isBoardLoading" class="grid gap-3 sm:grid-cols-2" aria-hidden="true">
                            <div v-for="i in 4" :key="`board-skeleton-${i}`" class="v3-skel" style="height: 120px; border-radius: 24px" />
                        </div>

                        <EmptyState
                            v-else-if="!boardItems.length"
                            look="v3"
                            icon="gift"
                            tone="berry"
                            :title="t('awards.empty.shop.title')"
                            :description="t('awards.empty.shop.lead')"
                        />

                        <div
                            v-else
                            ref="boardEl"
                            class="overflow-x-auto pb-2"
                            :class="{ 'v3-fade-start': boardMoreStart, 'v3-fade-end': boardMoreEnd }"
                        >
                            <div class="flex min-w-max items-start gap-4 p-1">
                                <section
                                    v-for="column in boardColumnsView"
                                    :key="column.key"
                                    class="v3-card board-column"
                                    :class="{ 'board-column--over': boardDragOverColumnKey === column.key }"
                                    @dragover.prevent="onBoardColumnDragOver(column.key)"
                                    @dragenter.prevent="onBoardColumnDragOver(column.key)"
                                    @dragleave="onBoardColumnDragLeave(column.key)"
                                    @drop.prevent="onBoardColumnDrop(column.key)"
                                >
                                    <header class="flex items-baseline justify-between gap-2 px-4 pb-3 pt-4">
                                        <h3 class="v3-h3">{{ t(column.labelKey) }}</h3>
                                        <span class="v3-muted v3-num v3-small">{{ column.items.length }}</span>
                                    </header>

                                    <p v-if="!column.items.length" class="v3-muted v3-small m-0 px-4 pb-5">
                                        {{ t('awards.board.emptyColumn') }}
                                    </p>

                                    <div
                                        v-for="entry in column.entries"
                                        :key="`${entry.item.type}-${entry.item.id}`"
                                        class="v3-li-top flex flex-col gap-2 p-4"
                                        :class="[isBoardItemDraggable(entry.item) ? 'cursor-grab active:cursor-grabbing' : '']"
                                        :draggable="isBoardItemDraggable(entry.item)"
                                        @dragstart="onBoardItemDragStart($event, entry.item)"
                                        @dragend="onBoardItemDragEnd"
                                    >
                                        <template v-if="!entry.row">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="v3-pill v3-pastel v3-mint">{{ t('awards.badge.available') }}</span>
                                                <span v-if="isSavingTarget(entry.item)" class="v3-pill v3-pastel v3-berry">
                                                    <PixelIcon name="gift" :size="12" />{{ t('awards.saving.current') }}
                                                </span>
                                            </div>
                                            <h4 class="shop-card-title">{{ entry.item.title }}</h4>
                                            <p v-if="entry.item.description" class="v3-muted m-0 break-words text-sm">{{ entry.item.description }}</p>
                                            <template v-if="isSavingTarget(entry.item) || !canRedeemAward(entry.item)">
                                                <PixelProgress
                                                    :value="savingProgressForAward(entry.item)"
                                                    :label="t('awards.saving.progress', { progress: savingProgressForAward(entry.item) })"
                                                />
                                                <span class="v3-muted v3-num text-[13px] font-semibold">
                                                    {{
                                                        savingRemainingForAward(entry.item) === 0
                                                            ? t('awards.saving.ready')
                                                            : t('awards.saving.remaining', { count: savingRemainingForAward(entry.item) })
                                                    }}
                                                </span>
                                            </template>
                                            <span class="v3-amt text-sm">{{ entry.item.price_lemo }}<LemoIcon /></span>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <button
                                                    v-if="!isSavingTarget(entry.item)"
                                                    type="button"
                                                    class="v3-btn v3-btn-line v3-btn-sm"
                                                    :disabled="savingGoalSaving === entry.item.id"
                                                    @click="setSavingGoal(entry.item.id)"
                                                >
                                                    {{ t('awards.saving.set') }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="v3-btn v3-btn-ink v3-btn-sm"
                                                    :disabled="redeeming === entry.item.id || !canRedeemAward(entry.item)"
                                                    @click="redeem(entry.item.id, { switchToPendingTab: false })"
                                                >
                                                    <template v-if="redeeming === entry.item.id">{{ t('awards.btn.redeeming') }}</template>
                                                    <template v-else>{{ t(canRedeemAward(entry.item) ? 'awards.btn.redeem' : 'awards.kid.card.notEnoughYet') }}</template>
                                                </button>
                                            </div>
                                        </template>

                                        <template v-else>
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="v3-pill v3-pastel" :class="`v3-${entry.row.tone}`">{{ entry.row.label }}</span>
                                                <div
                                                    v-if="entry.row.isWish && canEditSuggestion(entry.item)"
                                                    :data-suggestion-menu-root="entry.item.id"
                                                    class="relative shrink-0"
                                                >
                                                    <button
                                                        type="button"
                                                        class="v3-btn v3-btn-round"
                                                        :aria-label="t('actions.more')"
                                                        :aria-expanded="openSuggestionMenuId === entry.item.id ? 'true' : 'false'"
                                                        @click.stop="toggleSuggestionMenu(entry.item.id)"
                                                    >
                                                        <PixelIcon name="more" :size="16" />
                                                    </button>
                                                    <div v-if="openSuggestionMenuId === entry.item.id" class="v3-card v3-popover v3-rowmenu">
                                                        <button type="button" class="v3-menu-item" @click="openSuggestionEditor(entry.item)">
                                                            <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                                                        </button>
                                                        <button type="button" class="v3-menu-item v3-danger" @click="removeSuggestion(entry.item)">
                                                            <PixelIcon name="bin" :size="14" />{{ t('actions.delete') }}
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <h4 class="shop-card-title">{{ entry.row.title }}</h4>
                                            <p v-if="entry.row.description" class="v3-muted m-0 break-words text-sm">{{ entry.row.description }}</p>
                                            <span class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[13px] font-semibold">
                                                <span class="v3-amt">{{ entry.row.price }}<LemoIcon /></span>
                                                <span class="v3-muted v3-num">{{ entry.row.date }}</span>
                                            </span>
                                            <button
                                                v-if="entry.row.isWish && entry.item.status === 'approved' && entry.item.created_award_id"
                                                type="button"
                                                class="v3-btn v3-btn-line v3-btn-sm self-start"
                                                @click="openApprovedSuggestionAward(entry.item)"
                                            >
                                                {{ t('awards.suggest.btn.viewAward') }}
                                            </button>
                                        </template>
                                    </div>
                                </section>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Side: the wishes at a glance, and the ways to send a new one -->
                <aside class="v3-cols-side hml-context-panels">
                    <section
                        v-if="viewMode === 'cards' && activeTab !== 'suggested' && (loadingSuggestions || sideWishes.length)"
                        class="v3-card flex flex-col overflow-hidden"
                    >
                        <div class="flex items-center justify-between gap-2 px-[18px] pb-1 pt-2.5">
                            <h3 class="v3-h3">{{ t('awards.tabs.suggested') }}</h3>
                            <button
                                type="button"
                                class="v3-link"
                                :aria-label="`${t('awards.tabs.suggested')}: ${counts.suggested}`"
                                @click="activeTab = 'suggested'"
                            >
                                <span class="v3-num">{{ counts.suggested }}</span><PixelIcon name="next" :size="12" />
                            </button>
                        </div>

                        <div v-if="loadingSuggestions" class="flex flex-col gap-2 px-[18px] pb-4" aria-hidden="true">
                            <div v-for="i in 3" :key="i" class="v3-skel h-10" />
                        </div>

                        <template v-else>
                            <div v-for="row in sideWishes" :key="row.id" class="v3-li v3-li-top">
                                <span class="v3-icon-tile v3-pastel v3-berry status-tile">
                                    <PixelIcon name="heart" :size="18" />
                                </span>
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="truncate text-base font-bold leading-tight">{{ row.title }}</span>
                                    <span class="v3-amt v3-muted text-[13px]">{{ row.price }}<LemoIcon /></span>
                                </span>
                                <span class="v3-pill v3-pastel" :class="`v3-${row.tone}`">{{ row.label }}</span>
                            </div>
                        </template>
                    </section>

                    <button type="button" class="v3-btn v3-btn-line v3-btn-wrap w-full" @click="openSuggestComposer()">
                        <PixelIcon name="plus" :size="14" />{{ t('awards.btn.suggest') }}
                    </button>
                    <button type="button" class="v3-btn v3-btn-soft v3-btn-wrap w-full" @click="suggestionBrowserOpen = true">
                        <PixelIcon name="bulb" :size="14" />{{ t('awardSuggestions.browser.browseAll') }}
                    </button>
                </aside>
            </div>
        </div>

        <AwardSuggestionBrowserModal
            v-model:open="suggestionBrowserOpen"
            @select="useAwardIdea"
        />

        <div v-if="suggestOpen" class="hml-safe-overlay v3-shade fixed inset-0 z-50 flex items-end sm:items-center justify-center" role="dialog" aria-modal="true" aria-labelledby="award-suggestion-title" @click.self="closeSuggestModal">
            <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-md" @keydown.enter.prevent="submitSuggestion">
                <div class="v3-dialog-head">
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <h2 id="award-suggestion-title" class="v3-h3">{{ suggestModalTitle }}</h2>
                        <p class="v3-muted m-0 text-[15px]">{{ suggestModalLead }}</p>
                    </div>
                    <button type="button" class="v3-btn v3-btn-soft v3-btn-round shrink-0" :aria-label="t('actions.close')" @click="closeSuggestModal">
                        <PixelIcon name="close" :size="14" />
                    </button>
                </div>

                <div class="v3-dialog-body">
                    <div class="v3-field">
                        <label for="wish-title">{{ t('awards.suggest.form.titleLabel') }} *</label>
                        <input
                            id="wish-title"
                            v-model="suggestForm.title"
                            class="v3-input"
                            :placeholder="t('awards.suggest.form.titlePlaceholder')"
                        >
                    </div>

                    <div class="v3-field">
                        <label for="wish-description">{{ t('awards.suggest.form.descriptionLabel') }}</label>
                        <textarea
                            id="wish-description"
                            v-model="suggestForm.description"
                            rows="3"
                            class="v3-input"
                            :placeholder="t('awards.suggest.form.descriptionPlaceholder')"
                        />
                    </div>

                    <div class="v3-field">
                        <label for="wish-price">{{ t('awards.suggest.form.priceLabel') }} *</label>
                        <input
                            id="wish-price"
                            v-model.number="suggestForm.price_lemo"
                            type="number"
                            min="1"
                            class="v3-input"
                            :placeholder="t('awards.suggest.form.pricePlaceholder')"
                        >
                    </div>

                    <p v-if="suggestError" class="v3-field-error m-0" role="alert">{{ suggestError }}</p>
                </div>

                <div class="v3-dialog-foot">
                    <button type="button" class="v3-btn v3-btn-line" @click="closeSuggestModal">{{ t('actions.cancel') }}</button>
                    <button
                        type="button"
                        class="v3-btn v3-btn-ink"
                        :disabled="suggestSubmitting || !suggestForm.title.trim() || (Number(suggestForm.price_lemo) || 0) < 1"
                        @click="submitSuggestion"
                    >
                        {{ suggestSubmitting ? t('auth.saving') : suggestSubmitLabel }}
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* The saving hero: the LED display next to the words, folding under them when narrow. */
.saving-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 28px;
}
.saving-title { font-size: clamp(30px, 4.4vw, 44px); }
.saving-bar { align-self: stretch; max-width: 420px; }

/* A reward of the shop. */
.shop-card {
    display: flex;
    flex-direction: column;
    gap: 12px;
    min-width: 0;
    padding: 16px;
    border-radius: 24px;
}
.shop-card-title {
    margin: 0;
    font-size: 17px;
    line-height: 1.2;
    font-weight: 700;
    overflow-wrap: anywhere;
}
/* The reward a link points at (?award=) gets the focus colour around it. */
.shop-card--focused { outline: 3px solid #FFD94D; outline-offset: 3px; }

/* A row of a request or a wish: the words wrap, the state stays on the right. */
.status-row { flex-wrap: wrap; align-items: flex-start; padding-top: 14px; padding-bottom: 14px; }
.status-tile { width: 36px; height: 36px; border-radius: 12px; }

.board-column { flex: none; width: 260px; }
.board-column--over { outline: 3px solid #FFD94D; outline-offset: 2px; }
</style>
