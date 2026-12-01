<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useEdgeFade } from '@/composables/useEdgeFade'
import { Head, Link, usePage, router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { setLocale } from '@/i18n'
import axios from 'axios'

import { useLemo } from '../composables/useLemo'
import Logo from '../Components/Logo.vue'
import AppNavigation from '@/Components/AppNavigation.vue'
import LemoBadge from '../Components/LemoBadge.vue'
import StreakBadge from '../Components/StreakBadge.vue'
import AppFooter from '@/Components/AppFooter.vue'
import LanguageSwitcher from '../Components/LanguageSwitcher.vue'
import CookieConsent from '../Components/CookieConsent.vue'
import Flash from '../Components/Flash.vue'
import DemoBanner from '../Components/DemoBanner.vue'
import GlobalCelebration from '../Components/GlobalCelebration.vue'
import MobileAppPromoModal from '@/Components/MobileAppPromoModal.vue'
import AppReviewPromptModal from '@/Components/AppReviewPromptModal.vue'
import WeeklyRankBadge from '@/Components/WeeklyRankBadge.vue'
import { isNativeApp } from '@/utils/isNativeApp'
import { useResponsiveNavigation } from '@/composables/useResponsiveNavigation'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import { kidPastel } from '@/utils/pixelArt'

const props = defineProps({
    // 'v3': the page is in the v3 look (docs/brand/v3-web.md). It gets the
    // milk ground and the pill menu with pixel icons in place of the header,
    // the rail and the drawer. Pages that do not ask keep the old shell.
    look: { type: String, default: '' },
    // The signed-in person's pastel for their avatar in the v3 menu, when the
    // page knows better than the shared props.
    userTone: { type: String, default: '' },
})
const isV3 = computed(() => props.look === 'v3')
// The pixel icon of each menu entry; Today is the Lemo mark itself.
const V3_NAV_ICONS = {
    goals: 'check',
    history: 'cal',
    awards: 'gift',
    challenges: 'crown',
    insights: 'bars',
    family: 'people',
    faq: 'bulb',
}
const V3_LANGUAGES = [
    { code: 'lt', label: 'LT', name: 'Lietuvių' },
    { code: 'en', label: 'EN', name: 'English' },
    { code: 'de', label: 'DE', name: 'Deutsch' },
]

const { t, locale } = useI18n()
const page = usePage()
const { lemo } = useLemo()
const isIosApp = ref(false)
const nativeApp = ref(typeof window !== 'undefined' ? isNativeApp() : false)
const isSwitchingAccount = ref(false)
const isOffline = ref(false)
const isRouteLoading = ref(false)
const streakLoading = ref(false)

const USER_CACHE_MAX_AGE_MS = 1000 * 60 * 60 * 24
const STREAK_CACHE_KEY_PREFIX = 'hml_streak_cache_v1:'
const BALANCE_CACHE_KEY_PREFIX = 'hml_balance_cache_v1:'
const DASHBOARD_STATS_CACHE_KEY_PREFIX = 'hml_dashboard_stats_v1:'
const DASHBOARD_FAMILY_CACHE_KEY_PREFIX = 'hml_dashboard_family_v1:'
const DASHBOARD_ACTIVITY_CACHE_KEY_PREFIX = 'hml_dashboard_activity_v1:'

function getCacheKey(prefix, userId) {
    if (!userId) return null
    return `${prefix}${userId}`
}

function readCache(key) {
    if (!key || typeof window === 'undefined') return null
    try {
        const raw = window.localStorage.getItem(key)
        const parsed = raw ? JSON.parse(raw) : null
        if (!parsed || typeof parsed !== 'object') return null

        const updatedAt = Number(parsed.updated_at ?? parsed.updatedAt ?? 0)
        if (Number.isFinite(updatedAt) && updatedAt > 0 && Date.now() - updatedAt > USER_CACHE_MAX_AGE_MS) {
            window.localStorage.removeItem(key)
            return null
        }

        return parsed
    } catch {
        return null
    }
}

function writeCache(key, value) {
    if (!key || typeof window === 'undefined') return
    try {
        window.localStorage.setItem(key, JSON.stringify(value))
    } catch {}
}

function readCachedStreak(userId) {
    const cached = readCache(getCacheKey(STREAK_CACHE_KEY_PREFIX, userId))
    const current = Number(cached?.current_streak ?? NaN)
    if (!Number.isFinite(current)) return null
    return {
        current_streak: current,
        longest_streak: Number(cached?.longest_streak ?? 0) || 0,
        completed_today: !!cached?.completed_today,
    }
}

function writeCachedStreak(userId, value) {
    const key = getCacheKey(STREAK_CACHE_KEY_PREFIX, userId)
    if (!key) return
    writeCache(key, {
        current_streak: Number(value?.current_streak ?? 0) || 0,
        longest_streak: Number(value?.longest_streak ?? 0) || 0,
        completed_today: !!value?.completed_today,
        updated_at: Date.now(),
    })
}

function readCachedBalance(userId) {
    const cached = readCache(getCacheKey(BALANCE_CACHE_KEY_PREFIX, userId))
    const value = Number(cached?.value ?? NaN)
    return Number.isFinite(value) ? value : null
}

function writeCachedBalance(userId, value) {
    const key = getCacheKey(BALANCE_CACHE_KEY_PREFIX, userId)
    if (!key) return
    writeCache(key, {
        value: Number(value) || 0,
        updated_at: Date.now(),
    })
}

function clearUserLocalCaches(userId) {
    if (typeof window === 'undefined' || !userId) return

    const prefixes = [
        STREAK_CACHE_KEY_PREFIX,
        BALANCE_CACHE_KEY_PREFIX,
        DASHBOARD_STATS_CACHE_KEY_PREFIX,
        DASHBOARD_FAMILY_CACHE_KEY_PREFIX,
        DASHBOARD_ACTIVITY_CACHE_KEY_PREFIX,
    ]

    for (const prefix of prefixes) {
        try {
            window.localStorage.removeItem(`${prefix}${userId}`)
        } catch {}
    }
}


/* --- locale sync iš serverio --- */
watch(
    () => page.props?.locale,
    (val) => {
        if (val && locale.value !== val) {
            setLocale(val).catch(console.error)
        }
    },
    { immediate: true }
)

/* ---------------- user ---------------- */
const user = computed(() => page.props?.auth?.user ?? page.props?.user ?? null)
const isParent = computed(() => user.value?.role === 'parent')
const isPremium = computed(() => user.value?.is_premium ?? false)
const isDemo = computed(() => page.props?.isDemo ?? false)
// A kid's avatar is on their own pastel (by place in the family), a grown-up's on lemon.
const avatarTone = computed(() => {
    if (props.userTone) return props.userTone
    if (user.value?.role === 'kid' && user.value?.family_place != null) return kidPastel(user.value.family_place)
    return 'lemon'
})
const userGlobalWeeklyRank = computed(() => user.value?.global_weekly_rank ?? null)
const showMobileAppPromo = computed(() => page.props?.showMobileAppPromo === true && !nativeApp.value)
const showAppReviewPrompt = computed(() => page.props?.showAppReviewPrompt === true && nativeApp.value)

/* ---------------- kids list for parent (account switching) ---------------- */
const kids = computed(() => page.props?.kids ?? [])
const originalParentId = computed(() => page.props?.originalParentId ?? null)
const isViewingAsKid = computed(() => !!originalParentId.value && user.value?.role === 'kid')

/* ---------------- account switching ---------------- */
function switchToKid(kidId) {
    // Prevent multiple rapid switches
    if (isSwitchingAccount.value) {
        return
    }

    closeMenu()
    closeMobile()

    window.notifyNative?.('switch-start')

    // Show loading overlay immediately
    isSwitchingAccount.value = true

    // Immediately clear streak data to prevent showing wrong kid's data
    streakData.value = { current_streak: 0, longest_streak: 0, completed_today: false }
    balance.value = 0
    resetStreakFeedbackState()

    // Use Inertia POST navigation to avoid CSRF-prone state changes over GET
    router.post(`/switch-to-kid/${kidId}`, {}, {
        preserveState: false,
        preserveScroll: false,
        replace: true,
        onFinish: () => {
            closeMobile()
            window.notifyNative?.('switch-complete')
            isSwitchingAccount.value = false
        },
        onError: (errors) => {
            closeMobile()
            isSwitchingAccount.value = false
        }
    })
}

function switchBackToParent() {
    // Prevent multiple rapid switches
    if (isSwitchingAccount.value) {
        return
    }

    closeMenu()
    closeMobile()

    window.notifyNative?.('switch-start')

    // Show loading overlay immediately
    isSwitchingAccount.value = true

    // Immediately clear streak data to prevent showing wrong kid's data
    streakData.value = { current_streak: 0, longest_streak: 0, completed_today: false }
    balance.value = 0
    resetStreakFeedbackState()

    // Use Inertia POST navigation to avoid CSRF-prone state changes over GET
    router.post('/switch-back-to-parent', {}, {
        preserveState: false,
        preserveScroll: false,
        replace: true,
        onFinish: () => {
            closeMobile()
            window.notifyNative?.('switch-complete')
            isSwitchingAccount.value = false
        },
        onError: (errors) => {
            closeMobile()
            isSwitchingAccount.value = false
        }
    })
}

/* ---------------- balance ---------------- */
const balance = ref(0)
function updateBalance() {
    try {
        const raw = page.props?.balance
        let resolved = null

        if (typeof raw === 'function') {
            const val = raw()
            resolved = Number(val)
        } else if (typeof raw === 'number') {
            resolved = raw
        } else if (lemo.value !== null && Number.isFinite(Number(lemo.value))) {
            resolved = Number(lemo.value)
        } else if (raw !== null && raw !== undefined && raw !== '') {
            const n = parseInt(raw ?? '0', 10)
            resolved = Number.isFinite(n) ? n : null
        } else {
            resolved = readCachedBalance(user.value?.id)
        }

        if (!Number.isFinite(Number(resolved))) {
            resolved = 0
        }

        balance.value = Number(resolved) || 0
        writeCachedBalance(user.value?.id, balance.value)
    } catch {
        const cached = readCachedBalance(user.value?.id)
        balance.value = Number.isFinite(Number(cached)) ? Number(cached) : 0
    }
}

/* ---------------- streak data ---------------- */
const streakData = ref({ current_streak: 0, longest_streak: 0, completed_today: false })
const streakPulseKey = ref(0)
const prefersReducedMotion = ref(false)
let lastKnownStreakUserId = null
let lastKnownStreakValue = 0
let hasLoadedStreakForUser = false
let lastStreakFeedbackAt = 0
let motionQuery = null
let onMotionPreferenceChange = null
let routeLoadStartTime = 0
let routeLoadTimer = null
let routeLoadHideTimer = null
let removeRouteStartListener = null
let removeRouteFinishListener = null
let removeRouteSuccessListener = null
let removeRouteErrorListener = null
let onOnline = null
let onOffline = null
let isFetchingStreak = false
let pendingStreakUserId = null

function resetStreakFeedbackState() {
    lastKnownStreakUserId = user.value?.id ?? null
    lastKnownStreakValue = 0
    hasLoadedStreakForUser = false
}

function triggerStreakPlusOneFeedback() {
    const now = Date.now()

    // Avoid rapid duplicate feedback from bursty events.
    if (now - lastStreakFeedbackAt < 700) {
        return
    }

    lastStreakFeedbackAt = now
    streakPulseKey.value += 1

    if (!prefersReducedMotion.value && typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
        navigator.vibrate(10)
    }
}

function startRouteSkeleton() {
    if (routeLoadHideTimer) {
        clearTimeout(routeLoadHideTimer)
        routeLoadHideTimer = null
    }
    if (routeLoadTimer) {
        clearTimeout(routeLoadTimer)
    }

    routeLoadTimer = setTimeout(() => {
        routeLoadStartTime = Date.now()
        isRouteLoading.value = true
    }, 80)
}

function stopRouteSkeleton() {
    if (routeLoadTimer) {
        clearTimeout(routeLoadTimer)
        routeLoadTimer = null
    }

    if (!isRouteLoading.value) return

    const elapsed = Date.now() - routeLoadStartTime
    const minVisibleMs = 120
    const waitMs = Math.max(0, minVisibleMs - elapsed)

    routeLoadHideTimer = setTimeout(() => {
        isRouteLoading.value = false
    }, waitMs)
}

async function fetchStreakData() {
    if (!user.value || user.value.role !== 'kid') {
        streakData.value = { current_streak: 0, longest_streak: 0, completed_today: false }
        streakLoading.value = false
        resetStreakFeedbackState()
        return
    }

    const userId = user.value.id
    const cached = readCachedStreak(userId)

    if (cached && !hasLoadedStreakForUser) {
        streakData.value = cached
        lastKnownStreakUserId = userId
        lastKnownStreakValue = Number(cached.current_streak || 0)
        hasLoadedStreakForUser = true
    }

    streakLoading.value = !hasLoadedStreakForUser

    // If already fetching, queue this user ID
    if (isFetchingStreak) {
        pendingStreakUserId = userId
        return
    }

    isFetchingStreak = true

    try {
        // Add cache-busting parameter and current user ID for debugging
        const { data } = await axios.get(`/streaks-web?_=${Date.now()}&uid=${userId}`, {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'Pragma': 'no-cache'
            }
        })

        // Only update if we're still on the same user
        if (user.value?.id === userId) {
            const nextStreakValue = Number(data?.current_streak ?? 0) || 0

            if (lastKnownStreakUserId !== userId) {
                lastKnownStreakUserId = userId
                lastKnownStreakValue = nextStreakValue
                hasLoadedStreakForUser = true
            } else {
                if (hasLoadedStreakForUser && nextStreakValue > lastKnownStreakValue) {
                    triggerStreakPlusOneFeedback()
                }
                hasLoadedStreakForUser = true
                lastKnownStreakValue = nextStreakValue
            }

            streakData.value = data
            writeCachedStreak(userId, data)
        }
    } catch (error) {
        if (!streakData.value || !Number.isFinite(Number(streakData.value.current_streak))) {
            streakData.value = cached ?? { current_streak: 0, longest_streak: 0, completed_today: false }
        }
    } finally {
        if (user.value?.id === userId) {
            streakLoading.value = false
        }
        isFetchingStreak = false

        // Process queued request if any
        if (pendingStreakUserId !== null && pendingStreakUserId !== userId) {
            const nextUserId = pendingStreakUserId
            pendingStreakUserId = null
            fetchStreakData()
        }
    }
}

/* Listen for streak updates (triggered when goals are completed) */
function onStreakUpdated() {
    fetchStreakData()
}

watch(() => page.props?.balance, updateBalance, { immediate: true })
function onLemoUpdated(e) {
    const v = Number(e?.detail)
    if (Number.isFinite(v)) {
        lemo.value = v
        balance.value = v
        writeCachedBalance(user.value?.id, v)
    }
}
// Inside the store apps the pill menu stays in view while the page scrolls:
// the header sticks with its logo row tucked above the top edge, so only the
// menu row shows. The offset is that row's distance from the header's top.
const v3HeaderEl = ref(null)
const v3BarEl = ref(null)
const v3BarOffset = ref(0)
function measureV3Bar() {
    if (!v3HeaderEl.value || !v3BarEl.value) return
    const gap = 8
    const offset = v3BarEl.value.getBoundingClientRect().top - v3HeaderEl.value.getBoundingClientRect().top - gap
    v3BarOffset.value = Math.max(0, Math.round(offset))
}

onMounted(() => {
    nativeApp.value = isNativeApp()
    if (nativeApp.value && isV3.value) {
        measureV3Bar()
        window.addEventListener('resize', measureV3Bar)
    }

    try {
        isIosApp.value =
            typeof navigator !== 'undefined' &&
            /HoldMyLemonadeApp\/ios/i.test(navigator.userAgent || '')
    } catch {
        isIosApp.value = false
    }

    if (window.HML_SET_THEME_PREFERENCE && window.HML_GET_THEME_PREFERENCE) {
        const pref = window.HML_GET_THEME_PREFERENCE()
        window.HML_SET_THEME_PREFERENCE(pref)
    }

    // Set demo blocked message for global axios interceptor
    if (isDemo.value) {
        window.__demoBlockedMessage = t('demo.blocked')
    }

    updateBalance()
    resetStreakFeedbackState()
    if (typeof navigator !== 'undefined') {
        isOffline.value = !navigator.onLine
    }
    onOnline = () => {
        isOffline.value = false
        updateBalance()
        fetchStreakData()
    }
    onOffline = () => {
        isOffline.value = true
    }
    if (typeof window !== 'undefined') {
        window.addEventListener('online', onOnline)
        window.addEventListener('offline', onOffline)
    }
    if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
        motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
        prefersReducedMotion.value = motionQuery.matches
        onMotionPreferenceChange = (event) => {
            prefersReducedMotion.value = event.matches
        }
        motionQuery.addEventListener?.('change', onMotionPreferenceChange)
    }
    removeRouteStartListener = router.on('start', startRouteSkeleton)
    removeRouteFinishListener = router.on('finish', stopRouteSkeleton)
    removeRouteSuccessListener = router.on('success', stopRouteSkeleton)
    removeRouteErrorListener = router.on('error', stopRouteSkeleton)
    fetchStreakData()
    window.addEventListener('lemo:updated', onLemoUpdated)
    window.addEventListener('streak:updated', onStreakUpdated)
})
onBeforeUnmount(() => {
    window.removeEventListener('resize', measureV3Bar)
    window.removeEventListener('lemo:updated', onLemoUpdated)
    window.removeEventListener('streak:updated', onStreakUpdated)
    window.removeEventListener('online', onOnline)
    window.removeEventListener('offline', onOffline)
    removeRouteStartListener?.()
    removeRouteFinishListener?.()
    removeRouteSuccessListener?.()
    removeRouteErrorListener?.()
    if (routeLoadTimer) {
        clearTimeout(routeLoadTimer)
    }
    if (routeLoadHideTimer) {
        clearTimeout(routeLoadHideTimer)
    }
    motionQuery?.removeEventListener?.('change', onMotionPreferenceChange)
})

/* ---------------- active link ---------------- */
const currentPath = computed(() => {
    const url = page.url || '/'
    return url.split('?')[0]?.split('#')[0] || '/'
})

// On a narrow screen the pill menu scrolls sideways: the edge with more
// items behind it fades out, and the current page's item is kept in view.
const { moreStart: barMoreStart, moreEnd: barMoreEnd } = useEdgeFade(v3BarEl, {
    selected: '[aria-current="page"]',
    watchSource: currentPath,
})

function withIosSource(path) {
    if (!isIosApp.value || typeof path !== 'string') return path
    if (path.includes('hml_source=ios_app')) return path
    const [base, hash] = path.split('#')
    const joiner = base.includes('?') ? '&' : '?'
    return `${base}${joiner}hml_source=ios_app${hash ? `#${hash}` : ''}`
}

const navigationItems = computed(() => {
    const items = [{ path: '/app', label: t('nav.home'), icon: 'home' }]
    if (user.value?.role === 'kid') {
        items.push(
            { path: '/goals', label: t('menu.goals'), icon: 'goals', exact: true },
            { path: '/goals/history', label: t('menu.history'), icon: 'history' },
            { path: '/awards', label: t('menu.awards'), icon: 'awards' },
            { path: '/challenges', label: t('menu.challenges'), icon: 'challenges' },
        )
    } else if (user.value) {
        items.push(
            { path: '/family-goals', label: t('menu.goals'), icon: 'goals' },
            { path: '/awards-manage', label: t('menu.awards'), icon: 'awards' },
            { path: '/challenges', label: t('menu.challenges'), icon: 'challenges' },
        )
        if (user.value.role === 'parent' && isPremium.value) {
            items.push({ path: '/insights', label: t('menu.insights'), icon: 'insights' })
        }
        items.push({ path: '/family', label: t('menu.family'), icon: 'family' })
    }
    if (user.value) items.push({ path: '/faq', label: t('menu.faq'), icon: 'faq' })
    return items.map(item => ({
        ...item,
        href: withIosSource(item.path),
        active: currentPath.value === item.path || (!item.exact && currentPath.value.startsWith(`${item.path}/`)),
    }))
})

/* ---------------- logout ---------------- */
function doLogout() {
    clearUserLocalCaches(user.value?.id)

    const token =
        page.props?.csrf_token ??
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ??
        ''
    window.HML_APPLY_LIGHT_THEME?.()
    router.post('/logout', {}, { headers: { 'X-CSRF-TOKEN': token } })
}

const {
    headerBar, menuOpen, mobileOpen, mobileMenuStyle,
    toggleMenu, closeMenu, toggleMobile, closeMobile,
} = useResponsiveNavigation({ modalMobile: true })

async function setLang(lang) {
    await setLocale(lang)
    router.get(`/locale/${lang}`, {}, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    })
}
</script>

<template>
    <div class="hml-app-shell flex flex-col" :class="isV3 ? 'v3-ground' : 'bg-[#fdfdfb]'">
        <DemoBanner v-if="isDemo" />
        <div
            v-if="isOffline"
            class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-center text-xs font-medium text-amber-800"
        >
            {{ t('app.offlineUsingCache', 'You are offline. Showing the latest saved data.') }}
        </div>
        <Head>
            <link rel="icon" type="image/x-icon" href="/favicon.ico" />
            <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png" />
            <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png" />
            <meta name="csrf-token" :content="$page.props?.csrf_token" />
        </Head>

        <!-- HEADER, v3 look: logo, the pill menu with pixel icons, the avatar. -->
        <header
            v-if="isV3"
            ref="v3HeaderEl"
            class="hml-header hml-header--v3 v3 v3-ground z-40"
            :class="{ 'hml-header--pin-bar': nativeApp }"
            :style="nativeApp ? { '--v3-bar-offset': `${v3BarOffset}px` } : undefined"
        >
            <div ref="headerBar" class="v3-head">
                <div class="v3-head-logo">
                    <Logo :height="48" :to="withIosSource(user ? '/app' : '/')" />
                </div>

                <nav
                    ref="v3BarEl"
                    class="v3-bar"
                    :class="{ 'v3-fade-start': barMoreStart, 'v3-fade-end': barMoreEnd }"
                    :aria-label="t('dashboard.v3.mainMenu')"
                >
                    <Link
                        v-for="item in navigationItems"
                        :key="item.path"
                        :href="item.href"
                        :aria-current="item.active ? 'page' : undefined"
                        class="v3-bar-item"
                    >
                        <LemoIcon v-if="item.icon === 'home'" style="width: 16px; height: 16px" />
                        <PixelIcon v-else :name="V3_NAV_ICONS[item.icon] || 'next'" :size="16" />
                        {{ item.icon === 'home' ? t('dashboard.today.eyebrow') : item.label }}
                    </Link>
                </nav>

                <div v-if="user" id="hml-user-menu" class="v3-head-side">
                    <button
                        type="button"
                        class="v3-menu-trigger"
                        aria-haspopup="menu"
                        :aria-expanded="menuOpen ? 'true' : 'false'"
                        :aria-label="t('dashboard.v3.account')"
                        :title="t('dashboard.v3.account')"
                        @click.stop="toggleMenu"
                    >
                        <V3Avatar :name="user?.name || ''" :src="user?.avatar_url || ''" :tone="avatarTone" :size="44" />
                    </button>

                    <div v-show="menuOpen" class="v3-card v3-popover v3-menu" role="menu">
                        <div class="flex flex-col gap-1 px-4 pb-3 pt-4">
                            <div class="flex min-w-0 flex-wrap items-center gap-2">
                                <span class="min-w-0 break-words text-base font-bold leading-tight">{{ user?.name }}</span>
                                <WeeklyRankBadge
                                    v-if="user?.role === 'kid'"
                                    :ranking="userGlobalWeeklyRank"
                                    size="sm"
                                    align="right"
                                    look="v3"
                                />
                            </div>
                            <span v-if="user?.email" class="v3-muted truncate text-[13px]">{{ user.email }}</span>
                        </div>

                        <div
                            class="flex items-center gap-1 border-t px-3 py-2"
                            style="border-color: rgb(var(--v3-line))"
                            role="group"
                            :aria-label="t('dashboard.v3.language')"
                        >
                            <button
                                v-for="language in V3_LANGUAGES"
                                :key="language.code"
                                type="button"
                                class="v3-btn v3-btn-sm flex-1"
                                :class="{ 'v3-btn-ink': locale === language.code }"
                                :aria-pressed="locale === language.code ? 'true' : 'false'"
                                :aria-label="language.name"
                                :title="language.name"
                                @click="locale === language.code ? null : setLang(language.code)"
                            >
                                {{ language.label }}
                            </button>
                        </div>

                        <div class="border-t" style="border-color: rgb(var(--v3-line))">
                            <button
                                v-if="isViewingAsKid"
                                type="button"
                                class="v3-menu-item"
                                role="menuitem"
                                @click="() => switchBackToParent()"
                            >
                                <PixelIcon name="back" :size="14" />{{ t('menu.switchBackToParent') }}
                            </button>

                            <template v-if="user?.role === 'parent' && kids.length > 0">
                                <div class="v3-eyebrow px-4 pb-1 pt-3" style="font-size: 11px">{{ t('menu.switchTo') }}</div>
                                <button
                                    v-for="kid in kids"
                                    :key="kid.id"
                                    type="button"
                                    class="v3-menu-item"
                                    role="menuitem"
                                    @click="() => switchToKid(kid.id)"
                                >
                                    <PixelIcon name="people" :size="14" />{{ kid.name }}
                                </button>
                            </template>
                        </div>

                        <div class="border-t" style="border-color: rgb(var(--v3-line))">
                            <Link :href="withIosSource('/settings')" class="v3-menu-item" role="menuitem" @click="closeMenu">
                                <PixelIcon name="gear" :size="14" />{{ t('menu.settings') }}
                            </Link>
                            <Link
                                v-if="user?.role === 'parent'"
                                :href="withIosSource('/premium')"
                                class="v3-menu-item"
                                role="menuitem"
                                @click="closeMenu"
                            >
                                <PixelIcon name="star" :size="14" />{{ t('menu.premiumSettings') }}
                            </Link>
                            <button type="button" class="v3-menu-item" role="menuitem" @click="doLogout">
                                <PixelIcon name="next" :size="14" />{{ t('menu.logout') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- HEADER -->
        <header v-else class="hml-header z-40 border-b bg-[#fdfdfb]">
            <div ref="headerBar" :inert="mobileOpen || undefined" class="mx-auto max-w-7xl px-4 py-2 flex items-center justify-between gap-2">
                <!-- left: logo + desktop nav -->
                <div class="flex items-center gap-4 sm:gap-6 min-w-0">
                    <Logo :height="44" :to="withIosSource(user ? '/app' : '/')" />
                    <!-- desktop nav -->
                    <div class="hidden xl:block"><AppNavigation variant="horizontal" :items="navigationItems" /></div>
                </div>

                <!-- right: desktop widgets -->
                <div class="hidden xl:flex items-center gap-3 xl:gap-4">
                    <LanguageSwitcher />

                    <template v-if="user && user.role === 'kid'">
                        <div
                            v-if="streakLoading"
                            class="h-6 w-[3.75rem] rounded-full hml-skeleton"
                            aria-hidden="true"
                        />
                        <StreakBadge
                            v-else
                            :currentStreak="streakData.current_streak"
                            :longestStreak="streakData.longest_streak"
                            :active="streakData.completed_today"
                            :pulseKey="streakPulseKey"
                            size="sm"
                        />
                    </template>

                    <LemoBadge v-if="user && user.role === 'kid'" :value="balance" size="sm" />

                    <div
                        id="hml-user-menu"
                        class="flex items-center gap-2 relative"
                        v-if="user"
                    >
                        <div class="hidden xl:flex min-w-0 items-center gap-2">
                            <span class="max-w-[12rem] truncate font-medium text-gray-900">
                                {{ user?.name }}
                            </span>
                            <WeeklyRankBadge
                                v-if="user?.role === 'kid'"
                                :ranking="userGlobalWeeklyRank"
                                size="sm"
                                align="right"
                            />
                        </div>

                        <button
                            type="button"
                            class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50"
                            @click.stop="toggleMenu"
                            aria-haspopup="menu"
                            :aria-expanded="menuOpen ? 'true' : 'false'"
                            :aria-label="t('menu.settings')"
                            :title="t('menu.settings')"
                        >
                            ⚙️
                        </button>

                        <div
                            v-show="menuOpen"
                            class="absolute right-0 top-full mt-2 z-50 w-56 overflow-hidden rounded-xl border bg-white shadow-lg"
                            role="menu"
                        >
                            <!-- Switch back to parent (when viewing as kid) -->
                            <button
                                v-if="isViewingAsKid"
                                class="min-h-11 w-full border-b px-4 py-2 text-left text-sm text-indigo-600 hover:bg-gray-50"
                                role="menuitem"
                                @click="() => switchBackToParent()"
                            >
                                ← {{ t('menu.switchBackToParent') }}
                            </button>

                            <!-- Switch to kid accounts (for parents) -->
                            <div v-if="user?.role === 'parent' && kids.length > 0" class="border-b">
                                <div class="px-4 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                    {{ t('menu.switchTo') }}
                                </div>
                                <button
                                    v-for="kid in kids"
                                    :key="kid.id"
                                    class="min-h-11 w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                                    role="menuitem"
                                    @click="() => switchToKid(kid.id)"
                                >
                                    🧒 {{ kid.name }}
                                </button>
                            </div>

                            <Link
                                :href="withIosSource('/settings')"
                                class="flex min-h-11 items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                role="menuitem"
                                @click="closeMenu"
                            >
                                {{ t('menu.settings') }}
                            </Link>
                            <Link
                                v-if="user?.role === 'parent'"
                                :href="withIosSource('/premium')"
                                class="flex min-h-11 items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                role="menuitem"
                                @click="closeMenu"
                            >
                                {{ t('menu.premiumSettings') }}
                            </Link>
                            <button
                                class="min-h-11 w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                                role="menuitem"
                                @click="doLogout"
                            >
                                {{ t('menu.logout') }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- right: mobile/tablet btns -->
                <div class="flex shrink-0 xl:hidden items-center gap-1 sm:gap-2">
                    <template v-if="user && user.role === 'kid'">
                        <div
                            v-if="streakLoading"
                            class="h-6 w-[3.75rem] rounded-full hml-skeleton"
                            aria-hidden="true"
                        />
                        <StreakBadge
                            v-else
                            :currentStreak="streakData.current_streak"
                            :longestStreak="streakData.longest_streak"
                            :active="streakData.completed_today"
                            :pulseKey="streakPulseKey"
                            size="sm"
                            :showLongest="false"
                        />
                    </template>
                    <LemoBadge
                        v-if="user && user.role === 'kid'"
                        :value="balance"
                        size="sm"
                    />
                    <button
                        type="button"
                        class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50"
                        @click.stop="toggleMobile"
                        :aria-expanded="mobileOpen ? 'true' : 'false'"
                        aria-label="Open menu"
                        aria-controls="hml-mobile-menu"
                    >
                        ☰
                    </button>
                </div>
            </div>

            <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-slate-950/25 xl:hidden" aria-hidden="true" @click="closeMobile" />
            <!-- Compact navigation and account drawer -->
            <div
                v-show="mobileOpen"
                class="hml-mobile-sheet hml-app-menu xl:hidden fixed z-50 border bg-white shadow-xl overflow-y-auto overscroll-contain"
                :style="mobileMenuStyle"
                id="hml-mobile-menu"
                role="dialog"
                aria-modal="true"
                :aria-label="t('menu.navigation', 'Navigation')"
                tabindex="-1"
            >
                <div class="mx-auto max-w-7xl px-4 py-3 space-y-3 pb-6 min-h-full">
                    <div class="flex items-center justify-between gap-3">
                        <LanguageSwitcher align="left" />
                        <button type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-xl hover:bg-slate-100" :aria-label="t('actions.close')" @click="closeMobile">✕</button>
                    </div>

                    <template v-if="user">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex min-w-0 items-center gap-2">
                                    <div class="truncate text-sm font-medium text-gray-900">
                                        {{ user?.name }}
                                    </div>
                                    <WeeklyRankBadge
                                        v-if="user?.role === 'kid'"
                                        :ranking="userGlobalWeeklyRank"
                                        size="sm"
                                        align="left"
                                    />
                                </div>
                                <div class="text-xs text-gray-500 truncate">
                                    {{ user?.email }}
                                </div>
                            </div>
                            <LemoBadge
                                v-if="user?.role === 'kid'"
                                :value="balance"
                            />
                        </div>
                    </template>

                    <AppNavigation :items="navigationItems" @navigate="closeMobile" />

                    <!-- Switch back to parent (when viewing as kid) -->
                    <button
                        v-if="isViewingAsKid"
                        class="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-2 text-indigo-700 hover:bg-gray-50 text-left"
                        @click="() => switchBackToParent()"
                    >
                        ← {{ t('menu.switchBackToParent') }}
                    </button>

                    <!-- Switch to kid accounts (for parents) -->
                    <div v-if="user?.role === 'parent' && kids.length > 0" class="space-y-2">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wider px-1">
                            {{ t('menu.switchTo') }}
                        </div>
                        <button
                            v-for="kid in kids"
                            :key="kid.id"
                            class="w-full rounded-xl border px-3 py-2 hover:bg-gray-50 text-left"
                            @click="() => switchToKid(kid.id)"
                        >
                            🧒 {{ kid.name }}
                        </button>
                    </div>

                    <div class="grid gap-2 pt-1">
                        <Link
                            :href="withIosSource('/settings')"
                            class="rounded-xl border px-3 py-2 hover:bg-gray-50"
                            @click="closeMobile"
                        >
                            {{ t('menu.settings') }}
                        </Link>
                        <Link
                            v-if="user?.role === 'parent'"
                            :href="withIosSource('/premium')"
                            class="rounded-xl border px-3 py-2 hover:bg-gray-50"
                            @click="closeMobile"
                        >
                            {{ t('menu.premiumSettings') }}
                        </Link>
                        <button
                            class="rounded-xl border px-3 py-2 hover:bg-gray-50 text-left"
                            @click="doLogout"
                        >
                            {{ t('menu.logout') }}
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex-1" :class="isV3 ? 'min-w-0' : 'hml-app-workspace'" :inert="mobileOpen || undefined">
            <aside v-if="user && !isV3" class="hml-app-rail" aria-label="Navigation">
                <div class="hml-app-rail-content">
                    <AppNavigation variant="rail" :items="navigationItems" />
                </div>
            </aside>
            <!-- CONTENT -->
            <main class="min-w-0 flex-1 px-4 pb-6 pt-4 md:pt-6">
                <div class="mx-auto max-w-7xl">
                    <Flash :look="look" />
                </div>
                <div class="relative">
                    <Transition
                        enter-active-class="transition-opacity duration-[120ms]"
                        enter-from-class="opacity-0"
                        enter-to-class="opacity-100"
                        leave-active-class="transition-opacity duration-[120ms]"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0"
                    >
                        <div
                            v-if="isRouteLoading && isV3"
                            class="pointer-events-none absolute inset-0 z-20 bg-v3-ground/80"
                            aria-hidden="true"
                        />
                        <div
                            v-else-if="isRouteLoading"
                            class="pointer-events-none absolute inset-0 z-20 rounded-2xl bg-[#fdfdfb]/80 p-2 backdrop-blur-[1px] dark:bg-slate-950/80"
                            aria-hidden="true"
                        >
                            <div class="mx-auto max-w-7xl space-y-4">
                                <div class="rounded-2xl border bg-white p-4">
                                    <div class="h-5 w-40 rounded hml-skeleton" />
                                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                        <div class="h-24 rounded-xl hml-skeleton" />
                                        <div class="h-24 rounded-xl hml-skeleton" />
                                        <div class="h-24 rounded-xl hml-skeleton" />
                                    </div>
                                </div>
                                <div class="h-40 rounded-2xl border bg-white hml-skeleton" />
                            </div>
                        </div>
                    </Transition>

                    <div
                        class="transition-opacity duration-[120ms]"
                        :class="isRouteLoading ? 'opacity-70' : 'opacity-100'"
                    >
                        <slot />
                    </div>
                </div>
            </main>
        </div>

        <CookieConsent v-if="!nativeApp" :look="look" />
        <MobileAppPromoModal v-if="showMobileAppPromo" />
        <AppReviewPromptModal v-if="showAppReviewPrompt" />
        <GlobalCelebration />
        <div :inert="mobileOpen || undefined"><AppFooter :look="look" /></div>

        <!-- Account switching loading overlay -->
        <Transition
            enter-active-class="transition-opacity duration-[120ms]"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
        >
            <div
                v-if="isSwitchingAccount"
                class="fixed inset-0 z-[9999] flex items-center justify-center"
                :class="isV3 ? 'v3 v3-ground' : 'bg-white'"
            >
                <div v-if="isV3" class="flex flex-col items-center gap-4 text-center" role="status">
                    <LemoIcon style="width: 48px; height: 48px" />
                    <p class="m-0 text-base font-bold">{{ t('menu.switching', 'Switching account...') }}</p>
                </div>
                <div v-else class="text-center">
                    <div class="inline-block w-16 h-16 border-4 border-indigo-200 border-t-indigo-600 rounded-full animate-spin"></div>
                    <p class="mt-4 text-gray-600 font-medium">{{ t('menu.switching', 'Switching account...') }}</p>
                </div>
            </div>
        </Transition>
    </div>
</template>
