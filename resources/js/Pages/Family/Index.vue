<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import DashboardReferralBanner from '@/Components/Dashboard/DashboardReferralBanner.vue'
import GiveLemoModal from '@/Components/GiveLemoModal.vue'
import StatusPopover from '@/Components/StatusPopover.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import StreakFlame from '@/Components/V3/StreakFlame.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { providePageKidTones } from '@/composables/useKidTones'
import { trackEvent } from '@/utils/analytics'
import { toast } from '@/utils/toast'
import { Head, Link, usePage, router } from '@inertiajs/vue3'
import { ref, computed, reactive, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t, locale } = useI18n()
const kidTone = providePageKidTones()

/* ---------------- mini route helper ---------------- */
function normalizeRoutePath(value) {
    if (typeof value !== 'string' || !value) return null

    if (typeof window === 'undefined') {
        return value
    }

    try {
        const url = new URL(value, window.location.origin)
        if (url.origin !== window.location.origin) return null
        return `${url.pathname}${url.search}${url.hash}`
    } catch {
        return value.startsWith('/') ? value : null
    }
}

function r(name, params = {}) {
    try {
        if (typeof route === 'function') {
            const resolved = normalizeRoutePath(route(name, params))
            if (resolved) return resolved
        }
    } catch (_) {}
    const map = {
        // adults
        'family.adults.store': '/family/adults',
        'family.adults.update': (p) => `/family/adults/${p?.user}`,
        'family.adults.destroy': (p) => `/family/adults/${p?.user}`,
        'family.members.photo.update': (p) => `/family/members/${p?.user}/photo`,
        'family.members.photo.destroy': (p) => `/family/members/${p?.user}/photo`,
        // kids
        'children.store': '/children',
        'children.update': (p) => `/children/${p?.child}`,
        'children.destroy': (p) => `/children/${p?.child}`,
        // links beside the list
        'insights.index': '/insights',
        'settings.index': '/settings',
    }
    const v = map[name]
    return !v ? '/' : (typeof v === 'function' ? v(params) : v)
}

/* ---------------- CSRF helpers ---------------- */
async function fetchCsrfStrict () {
    await axios.get('/sanctum/csrf-cookie', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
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

/* ---------------- helpers ---------------- */
function freezeLimit(streak) {
    return Math.max(1, Math.min(Number(streak?.freeze_limit ?? 1), 2))
}

function freezeRemaining(streak) {
    return Math.max(0, Number(
        streak?.freeze_remaining_this_week
        ?? streak?.freeze_remaining_this_month
        ?? 0,
    ))
}

function streakTooltipTodayKey(streak) {
    return streak?.completed_today ? 'family.streakTooltipTodayActive' : 'family.streakTooltipTodayPending'
}

function savingGoalProgress(goal) {
    return Math.max(0, Math.min(100, Number(goal?.progress ?? 0) || 0))
}

/* ---------------- props/state ---------------- */
const page = usePage()
const canManage = computed(() => !!(page.props?.canManage))
const family = computed(() => page.props?.auth?.family ?? null)
const referralLink = computed(() => {
    if (!family.value?.referral_code) return ''
    return `${page.props?.baseUrl ?? ''}/register?ref=${family.value.referral_code}`
})

// Adults (lokali būsena, bet susiejama su page.props per watch)
const adults = ref([])

// Kids (tas pats: lokalus ref, bet sincuojamas su page.props)
const kids = ref([])
const familyStreaks = ref({}) // { kidId: { current_streak, longest_streak, completed_today } }

// reaguojam į Inertia props pokyčius
watch(
    () => page.props?.adults,
    (val) => {
        adults.value = Array.isArray(val) ? [...val] : []
    },
    { immediate: true }
)

watch(
    () => page.props?.kids,
    (val) => {
        kids.value = Array.isArray(val) ? [...val] : []
    },
    { immediate: true }
)

/* ---------------- fetch family streaks ---------------- */
async function fetchFamilyStreaks() {
    try {
        const { data } = await axios.get('/streaks/family-web', {
            withCredentials: true,
            headers: { Accept: 'application/json' },
        })
        familyStreaks.value = data?.streaks || {}
    } catch (_) {
        familyStreaks.value = {}
    }
}

onMounted(() => {
    fetchFamilyStreaks()
    document.addEventListener('pointerdown', handleDocumentPointerDown)
    document.addEventListener('keydown', handleDocumentKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    document.removeEventListener('keydown', handleDocumentKeydown)
})

// Adults: formos
const adultsEditingId = ref(null)

const invite = reactive({ name: '', email: '', role_in_family: 'father' })
const inviteErr = reactive({ name: '', email: '', role_in_family: '', general: '' })

const editAdult = reactive({ name: '', email: '', role_in_family: 'father', is_primary: false })
const editAdultErr = reactive({ name: '', email: '', role_in_family: '', general: '' })

const ROLES = [
    { value: 'father',   label: t('roles.father') },
    { value: 'mother',   label: t('roles.mother') },
    { value: 'guardian', label: t('roles.guardian') },
    { value: 'other',    label: t('roles.other') },
]

function roleLabel(adult) {
    return ROLES.find(role => role.value === (adult?.role_in_family || 'other'))?.label || t('roles.other')
}

const countsLine = computed(() => [
    `${kids.value.length} ${t('family.kids').toLocaleLowerCase()}`,
    `${adults.value.length} ${t('family.adults').toLocaleLowerCase()}`,
].join(' · '))

// The two forms that create someone open from their button, to keep the
// lists in front. A family without kids starts with the kid's form open.
const showNewKid = ref(false)
const showInvite = ref(false)
const newKidOpen = computed(() => showNewKid.value || kids.value.length === 0)

async function revealNewKid() {
    showNewKid.value = true
    await nextTick()
    const field = document.getElementById('family-new-kid-name')
    field?.scrollIntoView?.({ block: 'center', behavior: 'smooth' })
    field?.focus?.({ preventScroll: true })
}

// Kids: formos
const newKid = reactive({ name: '', email: '', username: '' })
const newKidErr = reactive({ name: '', email: '', username: '', general: '' })

const editingKidId = ref(null)
const editKid = reactive({ name: '', email: '', username: '', password: '' })
const editKidErr = reactive({ name: '', email: '', username: '', password: '', general: '' })
const openAdultActionMenuId = ref(null)
const openKidActionMenuId = ref(null)

function toggleAdultActionMenu(id) {
    openAdultActionMenuId.value = openAdultActionMenuId.value === id ? null : id
    openKidActionMenuId.value = null
}

function closeAdultActionMenu() {
    openAdultActionMenuId.value = null
}

function toggleKidActionMenu(id) {
    openKidActionMenuId.value = openKidActionMenuId.value === id ? null : id
    openAdultActionMenuId.value = null
}

function closeKidActionMenu() {
    openKidActionMenuId.value = null
}

function handleDocumentPointerDown(event) {
    if (openAdultActionMenuId.value === null && openKidActionMenuId.value === null) return

    const target = event?.target

    if (!(target instanceof Element) || !target.closest('[data-family-action-menu]')) {
        closeAdultActionMenu()
        closeKidActionMenu()
    }
}

function handleDocumentKeydown(event) {
    if (event?.key !== 'Escape') return

    closeAdultActionMenu()
    closeKidActionMenu()
}

/* ---------------- adults actions ---------------- */
function startEditAdult(a = {}) {
    adultsEditingId.value = a?.id ?? null
    editAdult.name = a?.name ?? ''
    editAdult.email = a?.email ?? ''
    editAdult.role_in_family = a?.role_in_family ?? 'other'
    editAdult.is_primary = !!a?.is_primary
    editAdultErr.name = editAdultErr.email = editAdultErr.role_in_family = editAdultErr.general = ''
}
function cancelEditAdult() {
    adultsEditingId.value = null
    editAdult.name = ''
    editAdult.email = ''
    editAdult.role_in_family = 'father'
    editAdult.is_primary = false
    editAdultErr.name = editAdultErr.email = editAdultErr.role_in_family = editAdultErr.general = ''
}

async function inviteAdult() {
    if (!canManage.value) return
    inviteErr.name = inviteErr.email = inviteErr.role_in_family = inviteErr.general = ''

    const sessionCsrf    = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()

    const payload = {
        name: (invite.name || '').trim(),
        email: (invite.email || '').trim(),
        role_in_family: invite.role_in_family || 'father',
        locale: locale.value,
        _token: sessionCsrf,
    }

    try {
        const res = await axios.post(r('family.adults.store'), payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        invite.name = ''
        invite.email = ''
        invite.role_in_family = 'father'

        // jei controller'is grąžina adults/kids, panaudojam
        if (Array.isArray(res.data?.adults)) {
            adults.value = res.data.adults
        }
        if (Array.isArray(res.data?.kids)) {
            kids.value = res.data.kids
        }

        toast(t('family.toast.inviteSent'))
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}
        if (errs.name?.[0]) inviteErr.name = errs.name[0]
        if (errs.email?.[0]) inviteErr.email = errs.email[0]
        if (errs.role_in_family?.[0]) inviteErr.role_in_family = errs.role_in_family[0]
        if (!errs.name && !errs.email && !errs.role_in_family) {
            inviteErr.general = r?.data?.message || t('family.toast.inviteFailed')
        }
        toast(t('family.toast.inviteFailed'), 'error')
    }
}

async function saveAdult(id) {
    if (!canManage.value) return
    editAdultErr.name = editAdultErr.email = editAdultErr.role_in_family = editAdultErr.general = ''

    const sessionCsrf    = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()

    const payload = {
        _method: 'PUT',
        _token: sessionCsrf,
        name: (editAdult.name || '').trim(),
        email: (editAdult.email || '').trim(),
        role_in_family: editAdult.role_in_family || 'other',
        is_primary: !!editAdult.is_primary,
        locale: locale.value,
    }

    try {
        await axios.post(r('family.adults.update', { user: id }), payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })
        adultsEditingId.value = null
        // paleidžiam partial reload, o adults.value atsinaujins per watch()
        router.reload({ only: ['adults'] })
        toast(t('family.toast.saved'))
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}
        if (errs.name?.[0]) editAdultErr.name = errs.name[0]
        if (errs.email?.[0]) editAdultErr.email = errs.email[0]
        if (errs.role_in_family?.[0]) editAdultErr.role_in_family = errs.role_in_family[0]
        if (!errs.name && !errs.email && !errs.role_in_family) {
            editAdultErr.general = r?.data?.message || t('family.toast.saveFailed')
        }
        toast(t('family.toast.saveFailed'), 'error')
    }
}

async function removeAdult(id) {
    if (!canManage.value) return
    if (!confirm(t('family.confirm.removeAdult'))) return

    const sessionCsrf    = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()

    try {
        await axios.post(r('family.adults.destroy', { user: id }), {
            _method: 'DELETE',
            _token: sessionCsrf,
            locale: locale.value,
        }, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })
        // galim arba filtruoti lokaliai, arba pasikviesti reload.
        adults.value = adults.value.filter(a => a?.id !== id)
        toast(t('family.toast.removed'))
    } catch (e) {
        const msg = e?.response?.data?.message || t('family.toast.removeFailed')
        toast(msg, 'error')
    }
}

/* ---------------- kids actions ---------------- */
function resetNewKid() {
    newKid.name = ''
    newKid.email = ''
    newKid.username = ''
    newKidErr.name = newKidErr.email = newKidErr.username = newKidErr.general = ''
}
function cancelEditKid() {
    editingKidId.value = null
    editKid.name = ''
    editKid.email = ''
    editKid.username = ''
    editKid.password = ''
    editKidErr.name = editKidErr.email = editKidErr.username = editKidErr.password = editKidErr.general = ''
}

async function submitNewKid() {
    newKidErr.name = newKidErr.email = newKidErr.username = newKidErr.general = ''

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            name: (newKid.name || '').trim(),
            email: (newKid.email || '').trim() || null,
            username: (newKid.username || '').trim() || null,
            locale: locale.value,
            _token: sessionCsrf,
        }

        trackEvent('family_child_create_attempt', {
            has_email: Boolean(payload.email),
            has_username: Boolean(payload.username),
            has_name: Boolean(payload.name),
        })

        await axios.post(r('children.store'), payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })
        trackEvent('child_created', {
            has_email: Boolean(payload.email),
            has_username: Boolean(payload.username),
            source: 'family',
        })
        resetNewKid()
        // partial reload tik kids; kids.value atsinaujins per watch()
        router.reload({ only: ['kids'] })
        toast(t('family.toast.childCreated'))
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}

        trackEvent('family_child_create_failed', {
            phase: r ? 'response' : 'client',
            status: r?.status || null,
            code: e?.code || null,
            message: r?.data?.message || e?.message || 'unknown',
            has_email: Boolean((newKid.email || '').trim()),
            has_username: Boolean((newKid.username || '').trim()),
            has_name: Boolean((newKid.name || '').trim()),
        })

        console.error('[family] child create failed', {
            status: r?.status || null,
            data: r?.data || null,
            error: e,
        })

        if (errs.name?.[0]) newKidErr.name = errs.name[0]
        if (errs.email?.[0]) newKidErr.email = errs.email[0]
        if (errs.username?.[0]) newKidErr.username = errs.username[0]
        if (!errs.name && !errs.email && !errs.username) {
            newKidErr.general = r?.data?.message || t('family.toast.childCreateFailed')
        }
        toast(t('family.toast.childCreateFailed'), 'error')
    }
}

function startEditKid(k = {}) {
    editingKidId.value = k?.id ?? null
    editKid.name = k?.name ?? ''
    editKid.email = k?.email ?? ''
    editKid.username = k?.username ?? ''
    editKid.password = ''
    editKidErr.name = editKidErr.email = editKidErr.username = editKidErr.password = editKidErr.general = ''
}

async function submitEditKid(id) {
    editKidErr.name = editKidErr.email = editKidErr.username = editKidErr.password = editKidErr.general = ''

    const sessionCsrf    = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()

    const payload = {
        _method: 'PUT',
        _token: sessionCsrf,
        name: (editKid.name || '').trim(),
        email: (editKid.email || '').trim() || null,
        username: (editKid.username || '').trim() || null,
        ...(editKid.password ? { password: editKid.password } : {}),
        locale: locale.value,
    }

    try {
        await axios.post(r('children.update', { child: id }), payload, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })
        cancelEditKid()
        // ČIA svarbiausia: nebandome iškart skaityti page.props,
        // o tiesiog paprašom Inertia reload: kai jis baigsis,
        // watch() užpildys kids.value naujais duomenimis.
        router.reload({ only: ['kids'] })
        toast(t('family.toast.saved'))
    } catch (e) {
        const r = e?.response
        const errs = r?.data?.errors || {}
        if (errs.name?.[0]) editKidErr.name = errs.name[0]
        if (errs.email?.[0]) editKidErr.email = errs.email[0]
        if (errs.username?.[0]) editKidErr.username = errs.username[0]
        if (errs.password?.[0]) editKidErr.password = errs.password[0]
        if (!errs.name && !errs.email && !errs.username && !errs.password) {
            editKidErr.general = r?.data?.message || t('family.toast.saveFailed')
        }
        toast(t('family.toast.saveFailed'), 'error')
    }
}

async function removeKid(id) {
    if (!confirm(t('family.confirm.removeKid'))) return

    const sessionCsrf    = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()

    try {
        await axios.post(r('children.destroy', { child: id }), {
            _method: 'DELETE',
            _token: sessionCsrf,
            locale: locale.value,
        }, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })
        kids.value = kids.value.filter(k => k?.id !== id)
        toast(t('family.toast.childRemoved'))
    } catch (e) {
        const msg = e?.response?.data?.message || t('family.toast.removeFailed')
        toast(msg, 'error')
    }
}

/* ---------------- give lemo modal ---------------- */
const showGiveLemoModal = ref(false)
const giveLemoKid = ref(null)
const lemoModalMode = ref('give')
const photoUploading = reactive({})

function openGiveLemoModal(kid) {
    lemoModalMode.value = 'give'
    giveLemoKid.value = kid
    showGiveLemoModal.value = true
}

function openTakeLemoModal(kid) {
    lemoModalMode.value = 'take'
    giveLemoKid.value = kid
    showGiveLemoModal.value = true
}

function onLemoAdjusted({ kids: updatedKids }) {
    if (Array.isArray(updatedKids)) {
        kids.value = updatedKids
    }
    toast(t(lemoModalMode.value === 'take' ? 'family.toast.lemoTaken' : 'family.toast.lemoGiven'))
}

function setMemberAvatarUrl(memberId, avatarUrl) {
    adults.value = adults.value.map((adult) => {
        if (Number(adult?.id) !== Number(memberId)) return adult
        return { ...adult, avatar_url: avatarUrl }
    })

    kids.value = kids.value.map((kid) => {
        if (Number(kid?.id) !== Number(memberId)) return kid
        return { ...kid, avatar_url: avatarUrl }
    })
}

async function uploadMemberPhoto(memberId, file) {
    if (!file || !memberId) return

    const sessionCsrf = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()
    const formData = new FormData()
    formData.append('photo', file)
    formData.append('_token', sessionCsrf)

    photoUploading[memberId] = true

    try {
        const res = await axios.post(r('family.members.photo.update', { user: memberId }), formData, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
                'Content-Type': 'multipart/form-data',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        setMemberAvatarUrl(memberId, res?.data?.avatar_url ?? null)
        toast(t('family.toast.photoUpdated'))
    } catch (e) {
        toast(e?.response?.data?.message || t('family.toast.photoUpdateFailed'), 'error')
    } finally {
        photoUploading[memberId] = false
    }
}

async function removeMemberPhoto(memberId) {
    if (!memberId) return
    if (!confirm(t('family.confirm.removePhoto'))) return

    const sessionCsrf = await fetchCsrfStrict()
    const xsrfFromCookie = readXsrfCookie()
    photoUploading[memberId] = true

    try {
        await axios.delete(r('family.members.photo.destroy', { user: memberId }), {
            data: {
                _token: sessionCsrf,
            },
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        })

        setMemberAvatarUrl(memberId, null)
        toast(t('family.toast.photoRemoved'))
    } catch (e) {
        toast(e?.response?.data?.message || t('family.toast.photoUpdateFailed'), 'error')
    } finally {
        photoUploading[memberId] = false
    }
}

function onAdultPhotoSelected(adultId, event) {
    const file = event?.target?.files?.[0]
    uploadMemberPhoto(adultId, file)
    if (event?.target) event.target.value = ''
}

function onKidPhotoSelected(kidId, event) {
    const file = event?.target?.files?.[0]
    uploadMemberPhoto(kidId, file)
    if (event?.target) event.target.value = ''
}
</script>

<template>
    <Head :title="t('family.title')" />
    <AppLayout look="v3">
        <div class="v3 v3-page">
            <V3PageHeader :eyebrow="countsLine" :title="t('family.title')">
                <template #actions>
                    <button type="button" class="v3-btn v3-btn-line" @click="revealNewKid">
                        <PixelIcon name="plus" :size="14" />{{ t('family.btn.createChild') }}
                    </button>
                </template>
            </V3PageHeader>

            <div class="v3-cols">
                <div class="v3-cols-main">
                    <!-- Kids -->
                    <section class="flex flex-col gap-4" :aria-label="t('family.kids')">
                        <div class="flex items-baseline justify-between gap-3">
                            <h2 class="v3-h2">{{ t('family.kids') }}</h2>
                            <span class="v3-muted v3-num text-base font-semibold">{{ kids.length }}</span>
                        </div>

                        <!-- create kid -->
                        <form
                            v-if="newKidOpen"
                            class="v3-card flex flex-col gap-4 p-[18px]"
                            @submit.prevent="submitNewKid"
                        >
                            <div class="flex flex-col gap-1">
                                <h3 class="v3-h3">{{ t('family.btn.createChild') }}</h3>
                                <p class="v3-muted m-0 text-[15px]">{{ t('family.kidsFormLead') }}</p>
                            </div>
                            <div class="family-fields">
                                <div class="v3-field">
                                    <label for="family-new-kid-name">{{ t('auth.name') }}</label>
                                    <input id="family-new-kid-name" v-model="newKid.name" type="text" class="v3-input">
                                    <span v-if="newKidErr.name" class="v3-field-error">{{ newKidErr.name }}</span>
                                </div>
                                <div class="v3-field">
                                    <label for="family-new-kid-email">{{ t('auth.emailOptional') }}</label>
                                    <input id="family-new-kid-email" v-model="newKid.email" type="email" class="v3-input">
                                    <span v-if="newKidErr.email" class="v3-field-error">{{ newKidErr.email }}</span>
                                </div>
                                <div class="v3-field">
                                    <label for="family-new-kid-username">{{ t('auth.usernameOptional') }}</label>
                                    <input id="family-new-kid-username" v-model="newKid.username" type="text" class="v3-input">
                                    <span v-if="newKidErr.username" class="v3-field-error">{{ newKidErr.username }}</span>
                                </div>
                            </div>
                            <span class="v3-field-hint">{{ t('family.hint.emailOrUsername') }}</span>
                            <p v-if="newKidErr.general" class="v3-field-error m-0" role="alert">{{ newKidErr.general }}</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <button class="v3-btn v3-btn-ink">
                                    {{ t('family.btn.createChild') }}
                                </button>
                                <button
                                    v-if="kids.length"
                                    type="button"
                                    class="v3-btn v3-btn-line"
                                    @click="showNewKid = false"
                                >
                                    {{ t('common.cancel') }}
                                </button>
                            </div>
                        </form>

                        <div v-if="kids.length" class="family-grid">
                            <template v-for="kid in kids" :key="kid?.id">
                                <!-- view: the kid on their own pastel -->
                                <div
                                    v-if="editingKidId !== kid?.id"
                                    class="v3-tile v3-pastel"
                                    :class="`v3-${kidTone(kid)}`"
                                    :data-kid-id="kid?.id"
                                >
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <V3Avatar
                                                v-if="kid?.avatar_url"
                                                :name="kid?.name || ''"
                                                :src="kid.avatar_url"
                                                :tone="kidTone(kid)"
                                                :size="32"
                                            />
                                            <span class="v3-h3 min-w-0 break-words">{{ kid?.name || '' }}</span>
                                        </div>

                                        <StatusPopover v-if="familyStreaks[kid?.id]" align="right" look="v3">
                                            <template #trigger="{ toggle, isOpen, panelId }">
                                                <button
                                                    type="button"
                                                    :aria-controls="panelId"
                                                    :aria-expanded="isOpen"
                                                    class="family-chip v3-amt text-[15px]"
                                                    @click.stop="toggle"
                                                >
                                                    <StreakFlame :lit="Boolean(familyStreaks[kid.id].completed_today)" :size="18" />
                                                    <span class="v3-num">{{ familyStreaks[kid.id].current_streak || 0 }}</span>
                                                </button>
                                            </template>
                                            <div class="flex items-center justify-between gap-3">
                                                <div class="v3-label">{{ t('family.streakTooltipTitle') }}</div>
                                                <StreakFlame :lit="Boolean(familyStreaks[kid.id].completed_today)" :size="18" />
                                            </div>
                                            <div class="v3-muted mt-2 flex flex-col gap-1 text-[13px] leading-snug">
                                                <div>{{ t('family.streakTooltipCurrent', { count: familyStreaks[kid.id].current_streak || 0 }) }}</div>
                                                <div>{{ t('family.streakTooltipLongest', { count: familyStreaks[kid.id].longest_streak || 0 }) }}</div>
                                                <div>{{ t(streakTooltipTodayKey(familyStreaks[kid.id])) }}</div>
                                            </div>
                                        </StatusPopover>
                                    </div>

                                    <!-- how the kid signs in: both when there is a username -->
                                    <div v-if="kid?.username || kid?.email" class="flex flex-col text-[13px] font-semibold leading-snug">
                                        <span v-if="kid?.username" class="break-all">@{{ kid.username }}</span>
                                        <span v-if="kid?.email" class="break-all">{{ kid.email }}</span>
                                    </div>

                                    <div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-2">
                                        <StatusPopover align="left" look="v3">
                                            <template #trigger="{ toggle, isOpen, panelId }">
                                                <button
                                                    type="button"
                                                    :aria-controls="panelId"
                                                    :aria-expanded="isOpen"
                                                    class="family-chip v3-amt v3-num v3-big"
                                                    style="gap: 8px"
                                                    @click.stop="toggle"
                                                >
                                                    {{ Number(kid?.balance || 0) }}<LemoIcon style="width: 26px; height: 26px" />
                                                </button>
                                            </template>
                                            <div class="flex items-center justify-between gap-3">
                                                <div class="v3-label">{{ t('family.lemoTooltipTitle') }}</div>
                                                <LemoIcon style="width: 18px; height: 18px" />
                                            </div>
                                            <p class="v3-muted m-0 mt-2 text-[13px] leading-snug">{{ t('family.lemoTooltip') }}</p>
                                            <p class="m-0 mt-2 text-[13px] font-bold">
                                                {{ t('family.lemoTooltipBalance', { count: kid?.balance ?? 0 }) }}
                                            </p>
                                        </StatusPopover>

                                        <StatusPopover v-if="familyStreaks[kid?.id]" align="right" look="v3">
                                            <template #trigger="{ toggle, isOpen, panelId }">
                                                <button
                                                    type="button"
                                                    :aria-controls="panelId"
                                                    :aria-expanded="isOpen"
                                                    class="family-chip v3-pill v3-pill-card"
                                                    :class="{ 'opacity-60': freezeRemaining(familyStreaks[kid.id]) === 0 }"
                                                    @click.stop="toggle"
                                                >
                                                    <span>{{ t('family.freezeTooltipTitle') }}</span>
                                                    <span class="v3-num">{{ Math.min(freezeRemaining(familyStreaks[kid.id]), freezeLimit(familyStreaks[kid.id])) }}/{{ freezeLimit(familyStreaks[kid.id]) }}</span>
                                                    <span v-if="freezeRemaining(familyStreaks[kid.id]) === 0" class="hidden sm:inline">
                                                        · {{ t('family.freezeInactive') }}
                                                    </span>
                                                </button>
                                            </template>
                                            <div class="v3-label">{{ t('family.freezeTooltipTitle') }}</div>
                                            <p class="v3-muted m-0 mt-2 text-[13px] leading-snug">{{ t('family.freezeTooltip') }}</p>
                                            <p class="m-0 mt-2 text-[13px] font-bold">
                                                {{
                                                    t('family.freezeTooltipUsage', {
                                                        remaining: freezeRemaining(familyStreaks[kid.id]),
                                                        limit: freezeLimit(familyStreaks[kid.id]),
                                                    })
                                                }}
                                            </p>
                                        </StatusPopover>
                                    </div>

                                    <div v-if="kid?.saving_goal" class="flex flex-col gap-1.5">
                                        <div class="flex items-baseline justify-between gap-2">
                                            <span class="v3-small min-w-0 break-words" style="font-weight: 700">
                                                {{ t('family.savingFor') }}: {{ kid.saving_goal.title }}
                                            </span>
                                            <span class="v3-small v3-num shrink-0" style="font-weight: 700">
                                                {{ savingGoalProgress(kid.saving_goal) }}%
                                            </span>
                                        </div>
                                        <PixelProgress :value="savingGoalProgress(kid.saving_goal)" />
                                        <span class="v3-num text-[13px] font-semibold">
                                            {{
                                                kid.saving_goal.can_redeem
                                                    ? t('family.savingReady')
                                                    : t('family.savingRemaining', { count: kid.saving_goal.remaining_lemo })
                                            }}
                                        </span>
                                    </div>

                                    <!-- actions: two in sight, the rest behind "more" -->
                                    <div class="relative mt-1 flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            class="v3-btn v3-btn-soft v3-btn-sm"
                                            @click.prevent="openGiveLemoModal(kid)"
                                        >
                                            <LemoIcon />
                                            <span class="sm:hidden">{{ t('family.giveLemo.shortBtn') }}</span>
                                            <span class="hidden sm:inline">{{ t('family.giveLemo.btn') }}</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="v3-btn v3-btn-soft v3-btn-sm"
                                            @click.prevent="openTakeLemoModal(kid)"
                                        >
                                            <LemoIcon />
                                            <span class="sm:hidden">{{ t('family.takeLemo.shortBtn') }}</span>
                                            <span class="hidden sm:inline">{{ t('family.takeLemo.btn') }}</span>
                                        </button>
                                        <div class="ml-auto" data-family-action-menu>
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-soft v3-btn-round"
                                                :aria-label="t('actions.more', 'More actions')"
                                                :aria-expanded="openKidActionMenuId === kid?.id ? 'true' : 'false'"
                                                @click.prevent="toggleKidActionMenu(kid?.id)"
                                            >
                                                <PixelIcon name="more" :size="16" />
                                            </button>
                                            <div
                                                v-if="openKidActionMenuId === kid?.id"
                                                class="v3-card v3-popover v3-rowmenu"
                                            >
                                                <button
                                                    type="button"
                                                    class="v3-menu-item"
                                                    @click.prevent="closeKidActionMenu(); startEditKid(kid)"
                                                >
                                                    <PixelIcon name="edit" :size="14" />{{ t('common.edit') }}
                                                </button>
                                                <label class="v3-menu-item" @click="closeKidActionMenu">
                                                    <PixelIcon name="cam" :size="14" />
                                                    <span>{{ photoUploading[kid?.id] ? t('family.photo.uploading') : t('family.photo.change') }}</span>
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/jpg,image/png,image/webp"
                                                        class="hidden"
                                                        :disabled="photoUploading[kid?.id]"
                                                        @change="onKidPhotoSelected(kid?.id, $event)"
                                                    >
                                                </label>
                                                <button
                                                    v-if="kid?.avatar_url"
                                                    type="button"
                                                    class="v3-menu-item v3-danger"
                                                    :disabled="photoUploading[kid?.id]"
                                                    @click.prevent="closeKidActionMenu(); removeMemberPhoto(kid?.id)"
                                                >
                                                    <PixelIcon name="bin" :size="14" />{{ t('family.photo.remove') }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="v3-menu-item v3-danger"
                                                    @click.prevent="closeKidActionMenu(); removeKid(kid?.id)"
                                                >
                                                    <PixelIcon name="bin" :size="14" />{{ t('common.delete') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- edit: a plain card, so the fields read the same in light and dark -->
                                <div v-else class="v3-card flex flex-col gap-4 p-[18px]" :data-kid-id="kid?.id">
                                    <div class="v3-field">
                                        <label :for="`family-kid-${kid?.id}-name`">{{ t('auth.name') }}</label>
                                        <input :id="`family-kid-${kid?.id}-name`" v-model="editKid.name" type="text" class="v3-input">
                                        <span v-if="editKidErr.name" class="v3-field-error">{{ editKidErr.name }}</span>
                                    </div>
                                    <div class="v3-field">
                                        <label :for="`family-kid-${kid?.id}-email`">{{ t('auth.emailOptional') }}</label>
                                        <input :id="`family-kid-${kid?.id}-email`" v-model="editKid.email" type="email" class="v3-input">
                                        <span v-if="editKidErr.email" class="v3-field-error">{{ editKidErr.email }}</span>
                                    </div>
                                    <div class="v3-field">
                                        <label :for="`family-kid-${kid?.id}-username`">{{ t('auth.usernameOptional') }}</label>
                                        <input :id="`family-kid-${kid?.id}-username`" v-model="editKid.username" type="text" class="v3-input">
                                        <span v-if="editKidErr.username" class="v3-field-error">{{ editKidErr.username }}</span>
                                    </div>
                                    <div class="v3-field">
                                        <label :for="`family-kid-${kid?.id}-password`">{{ t('family.newPasswordOptional') }}</label>
                                        <input :id="`family-kid-${kid?.id}-password`" v-model="editKid.password" type="password" class="v3-input">
                                        <span v-if="editKidErr.password" class="v3-field-error">{{ editKidErr.password }}</span>
                                    </div>
                                    <p v-if="editKidErr.general" class="v3-field-error m-0" role="alert">{{ editKidErr.general }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" class="v3-btn v3-btn-ink" @click="submitEditKid(kid?.id)">
                                            {{ t('common.save') }}
                                        </button>
                                        <button type="button" class="v3-btn v3-btn-line" @click="cancelEditKid">
                                            {{ t('common.cancel') }}
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <p v-else class="v3-muted m-0 text-[15px]">{{ t('family.empty.kids') }}</p>
                    </section>

                    <!-- Adults -->
                    <section class="flex flex-col gap-4" :aria-label="t('family.adults')">
                        <div class="flex items-baseline justify-between gap-3">
                            <h2 class="v3-h2">{{ t('family.adults') }}</h2>
                            <span class="v3-muted v3-num text-base font-semibold">{{ adults.length }}</span>
                        </div>

                        <div class="v3-card flex flex-col">
                            <template v-for="(a, index) in adults" :key="a?.id">
                                <!-- view -->
                                <div
                                    v-if="adultsEditingId !== a?.id"
                                    class="v3-li flex-wrap"
                                    :class="{ 'v3-li-top': index > 0 }"
                                >
                                    <V3Avatar :name="a?.name || ''" :src="a?.avatar_url || ''" tone="lemon" :size="36" />
                                    <span class="flex min-w-0 flex-1 basis-40 flex-col gap-0.5">
                                        <span class="break-words text-base font-semibold leading-tight">{{ a?.name || '' }}</span>
                                        <span class="v3-muted break-all text-[13px] leading-snug">
                                            {{ roleLabel(a) }}<template v-if="a?.email"> · {{ a.email }}</template>
                                        </span>
                                    </span>
                                    <span v-if="a?.is_primary" class="v3-pill v3-pastel v3-lemon">{{ t('label.primary') }}</span>
                                    <span class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            class="v3-btn v3-btn-soft v3-btn-round"
                                            :aria-label="t('common.edit')"
                                            :title="t('common.edit')"
                                            @click.prevent="startEditAdult(a)"
                                        >
                                            <PixelIcon name="edit" :size="14" />
                                        </button>
                                        <span class="relative" data-family-action-menu>
                                            <button
                                                type="button"
                                                class="v3-btn v3-btn-soft v3-btn-round"
                                                :aria-label="t('actions.more', 'More actions')"
                                                :aria-expanded="openAdultActionMenuId === a?.id ? 'true' : 'false'"
                                                @click.prevent="toggleAdultActionMenu(a?.id)"
                                            >
                                                <PixelIcon name="more" :size="16" />
                                            </button>
                                            <span
                                                v-if="openAdultActionMenuId === a?.id"
                                                class="v3-card v3-popover v3-rowmenu block"
                                            >
                                                <label class="v3-menu-item" @click="closeAdultActionMenu">
                                                    <PixelIcon name="cam" :size="14" />
                                                    <span>{{ photoUploading[a?.id] ? t('family.photo.uploading') : t('family.photo.change') }}</span>
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/jpg,image/png,image/webp"
                                                        class="hidden"
                                                        :disabled="photoUploading[a?.id]"
                                                        @change="onAdultPhotoSelected(a?.id, $event)"
                                                    >
                                                </label>
                                                <button
                                                    v-if="a?.avatar_url"
                                                    type="button"
                                                    class="v3-menu-item v3-danger"
                                                    :disabled="photoUploading[a?.id]"
                                                    @click.prevent="closeAdultActionMenu(); removeMemberPhoto(a?.id)"
                                                >
                                                    <PixelIcon name="bin" :size="14" />{{ t('family.photo.remove') }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="v3-menu-item v3-danger"
                                                    @click.prevent="closeAdultActionMenu(); removeAdult(a?.id)"
                                                >
                                                    <PixelIcon name="bin" :size="14" />{{ t('common.delete') }}
                                                </button>
                                            </span>
                                        </span>
                                    </span>
                                </div>

                                <!-- edit -->
                                <div
                                    v-else
                                    class="family-form flex flex-col gap-4"
                                    :class="{ 'v3-li-top': index > 0 }"
                                >
                                    <div class="family-fields">
                                        <div class="v3-field">
                                            <label :for="`family-adult-${a?.id}-name`">{{ t('auth.name') }}</label>
                                            <input :id="`family-adult-${a?.id}-name`" v-model="editAdult.name" type="text" class="v3-input">
                                            <span v-if="editAdultErr.name" class="v3-field-error">{{ editAdultErr.name }}</span>
                                        </div>
                                        <div class="v3-field">
                                            <label :for="`family-adult-${a?.id}-email`">{{ t('auth.email') }}</label>
                                            <input :id="`family-adult-${a?.id}-email`" v-model="editAdult.email" type="email" class="v3-input">
                                            <span v-if="editAdultErr.email" class="v3-field-error">{{ editAdultErr.email }}</span>
                                        </div>
                                        <div class="v3-field">
                                            <label :for="`family-adult-${a?.id}-role`">{{ t('family.roleInFamily') }}</label>
                                            <select :id="`family-adult-${a?.id}-role`" v-model="editAdult.role_in_family" class="v3-input">
                                                <option v-for="r in ROLES" :key="r.value" :value="r.value">
                                                    {{ r.label }}
                                                </option>
                                            </select>
                                            <span v-if="editAdultErr.role_in_family" class="v3-field-error">{{ editAdultErr.role_in_family }}</span>
                                        </div>
                                    </div>
                                    <label class="family-check">
                                        <input v-model="editAdult.is_primary" type="checkbox">
                                        <span>{{ t('label.primary') }}</span>
                                    </label>
                                    <p v-if="editAdultErr.general" class="v3-field-error m-0" role="alert">{{ editAdultErr.general }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" class="v3-btn v3-btn-ink" @click="saveAdult(a?.id)">
                                            {{ t('common.save') }}
                                        </button>
                                        <button type="button" class="v3-btn v3-btn-line" @click="cancelEditAdult">
                                            {{ t('common.cancel') }}
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <div v-if="!adults.length" class="flex flex-col gap-1 px-[18px] py-4">
                                <p class="v3-label m-0">{{ t('family.empty.adultsTitle') }}</p>
                                <p class="v3-muted m-0 text-[15px]">{{ t('family.empty.adultsLead') }}</p>
                            </div>

                            <!-- invite: the row opens the form under it -->
                            <template v-if="canManage">
                                <button
                                    type="button"
                                    class="v3-li v3-li-top family-row"
                                    :aria-expanded="showInvite ? 'true' : 'false'"
                                    aria-controls="family-invite-form"
                                    @click="showInvite = !showInvite"
                                >
                                    <span class="family-invite-ava" aria-hidden="true"><PixelIcon name="plus" :size="14" /></span>
                                    <span class="min-w-0 flex-1 text-base font-semibold leading-tight">{{ t('family.invite.send') }}</span>
                                </button>
                                <form
                                    v-if="showInvite"
                                    id="family-invite-form"
                                    class="family-form v3-li-top flex flex-col gap-4"
                                    @submit.prevent="inviteAdult"
                                >
                                    <p class="v3-muted m-0 text-[15px]">{{ t('family.invite.lead') }}</p>
                                    <div class="family-fields">
                                        <div class="v3-field">
                                            <label for="family-invite-name">{{ t('auth.name') }}</label>
                                            <input id="family-invite-name" v-model="invite.name" type="text" class="v3-input">
                                            <span v-if="inviteErr.name" class="v3-field-error">{{ inviteErr.name }}</span>
                                        </div>
                                        <div class="v3-field">
                                            <label for="family-invite-email">{{ t('auth.email') }}</label>
                                            <input id="family-invite-email" v-model="invite.email" type="email" class="v3-input">
                                            <span v-if="inviteErr.email" class="v3-field-error">{{ inviteErr.email }}</span>
                                        </div>
                                        <div class="v3-field">
                                            <label for="family-invite-role">{{ t('family.roleInFamily') }}</label>
                                            <select id="family-invite-role" v-model="invite.role_in_family" class="v3-input">
                                                <option v-for="r in ROLES" :key="r.value" :value="r.value">
                                                    {{ r.label }}
                                                </option>
                                            </select>
                                            <span v-if="inviteErr.role_in_family" class="v3-field-error">{{ inviteErr.role_in_family }}</span>
                                        </div>
                                    </div>
                                    <p v-if="inviteErr.general" class="v3-field-error m-0" role="alert">{{ inviteErr.general }}</p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button class="v3-btn v3-btn-ink">
                                            {{ t('family.invite.send') }}
                                        </button>
                                    </div>
                                </form>
                            </template>
                        </div>
                    </section>
                </div>

                <aside class="v3-cols-side">
                    <nav class="v3-card flex flex-col overflow-hidden">
                        <Link :href="r('insights.index')" class="v3-li family-row">
                            <span class="v3-icon-tile v3-pastel v3-sky"><PixelIcon name="bars" :size="22" /></span>
                            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="flex flex-wrap items-center gap-2 text-base font-semibold leading-tight">
                                    {{ t('menu.insights') }}
                                    <span class="v3-pill v3-pastel v3-lemon">
                                        <PixelIcon name="crown" :size="12" />{{ t('insights.badgePremium') }}
                                    </span>
                                </span>
                                <span class="v3-muted line-clamp-2 text-[13px] leading-snug">{{ t('insights.lead') }}</span>
                            </span>
                            <PixelIcon name="next" :size="14" class="v3-muted shrink-0" />
                        </Link>
                        <Link :href="r('settings.index')" class="v3-li family-row">
                            <span class="v3-icon-tile family-tile-plain"><PixelIcon name="gear" :size="22" /></span>
                            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="text-base font-semibold leading-tight">{{ t('menu.settings') }}</span>
                                <span class="v3-muted line-clamp-2 text-[13px] leading-snug">{{ t('settings.lead') }}</span>
                            </span>
                            <PixelIcon name="next" :size="14" class="v3-muted shrink-0" />
                        </Link>
                    </nav>

                    <DashboardReferralBanner
                        v-if="referralLink"
                        :referral-link="referralLink"
                        :referral-code="family?.referral_code ?? ''"
                        source="family_referral"
                        look="v3"
                    />
                </aside>
            </div>
        </div>

        <!-- Give Lemo Modal -->
        <GiveLemoModal
            v-model:open="showGiveLemoModal"
            :kid="giveLemoKid"
            :mode="lemoModalMode"
            @saved="onLemoAdjusted"
        />
    </AppLayout>
</template>

<style scoped>
/* Kid tiles side by side when there is room for two. */
.family-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 18rem), 1fr));
    gap: 12px;
    align-items: start;
}

.family-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
    gap: 14px;
}

.family-form { padding: 16px; }

/* A number or a pill on a tile that opens its explanation. */
.family-chip {
    min-height: 44px;
    padding: 0;
    border: 0;
    background: transparent;
    font-family: inherit;
    color: inherit;
    cursor: pointer;
}
.family-chip.v3-pill { padding: 4px 10px; min-height: 32px; border: 1px solid rgb(var(--v3-line)); background-color: rgb(var(--v3-card)); color: rgb(var(--v3t-text)); }
.family-chip.v3-big { font-family: var(--v3-font-display); }

/* A whole row that is a link or a button. */
.family-row {
    width: 100%;
    border-left: 0;
    border-right: 0;
    border-bottom: 0;
    background: transparent;
    font-family: inherit;
    color: inherit;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
}
button.family-row:not(.v3-li-top) { border-top: 0; }
.family-row:hover { background-color: rgb(var(--v3-text) / 0.06); }
/* The card does not clip (its menus hang out of it), so the last row rounds itself. */
.family-row:last-child { border-radius: 0 0 27px 27px; }

.family-invite-ava {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    box-sizing: border-box;
    border-radius: 50%;
    border: 1.5px dashed rgb(var(--v3-text));
}

.family-tile-plain { background-color: rgb(var(--v3-text) / 0.08); }

.family-check {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 44px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
}
.family-check input { width: 20px; height: 20px; accent-color: rgb(var(--v3-button)); }
</style>
