<script setup>
import { Link, useForm, usePage, Head, router } from '@inertiajs/vue3'
import { setLocale } from '@/i18n'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import Logo from '@/Components/Logo.vue'
import LemoBadge from '@/Components/LemoBadge.vue'
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue'
import AppFooter from '@/Components/AppFooter.vue'
import CookieConsent from '@/Components/CookieConsent.vue'
import { isNativeApp } from '@/utils/isNativeApp'
import { useResponsiveNavigation } from '@/composables/useResponsiveNavigation'
import { trackEvent } from '@/utils/analytics'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import Flash from '@/Components/Flash.vue'
import JsonLd from '@/Components/JsonLd.vue'

const { t, locale } = useI18n()

const props = defineProps({
    // true -> siauras centrinis (auth), false -> pilnas plotis (landing)
    narrow: { type: Boolean, default: true },
    // 'v3': the sign-in pages in the v3 look (docs/brand/v3-web.md). The
    // public pages do not ask and keep their own look.
    look: { type: String, default: '' },
})
const isV3 = computed(() => props.look === 'v3')
const V3_LANGUAGES = [
    { code: 'lt', label: 'LT', name: 'Lietuvių' },
    { code: 'en', label: 'EN', name: 'English' },
    { code: 'de', label: 'DE', name: 'Deutsch' },
]

const { getAlternateUrl, isLocalizedPage } = useLocalizedRoutes()

// A public page has a URL a language (/, /lt, /de): go there. The sign-in
// pages have one URL: the session switch is enough. Same as LanguageSwitcher.
async function setV3Lang(code) {
    if (locale.value === code) return
    if (isLocalizedPage()) {
        router.visit(getAlternateUrl(code))
        return
    }
    await setLocale(code)
    router.get(`/locale/${code}`, {}, { preserveScroll: true, preserveState: true, replace: true })
}

const currentPath = computed(() => String(page.url || '/').split('?')[0])

const page = usePage()
const form = useForm({})
const user = computed(() => page.props?.auth?.user ?? page.props?.user ?? null)
const isAuthenticated = computed(() => !!user.value)

const nativeApp = ref(typeof window !== 'undefined' ? isNativeApp() : false)

// Lemo
const lemo = ref(null)
const balance = computed(() => {
    if (lemo.value !== null && Number.isFinite(Number(lemo.value))) return Number(lemo.value)
    const v = page.props?.balance
    if (typeof v === 'number') return v
    const n = parseInt(v ?? '0', 10)
    return Number.isFinite(n) ? n : 0
})
const logout = () => {
    window.HML_APPLY_LIGHT_THEME?.()
    form.post('/logout')
}

function trackDemoClick(role) {
    trackEvent('demo_start', {
        demo_role: role,
    }, { serverFallback: false })
}

function onLemoUpdated(e) {
    const val = Number(e?.detail)
    if (Number.isFinite(val)) lemo.value = val
}
onMounted(() => {
    nativeApp.value = isNativeApp()

    if (!isAuthenticated.value) {
        window.HML_APPLY_LIGHT_THEME?.()
    }

    if (lemo.value === null) {
        const v = page.props?.balance
        lemo.value = (typeof v === 'number' ? v : parseInt(v ?? '0', 10)) || 0
    }
    window.addEventListener('lemo:updated', onLemoUpdated)
})
onBeforeUnmount(() => window.removeEventListener('lemo:updated', onLemoUpdated))

const {
    headerBar, menuOpen, mobileOpen, mobileMenuStyle,
    toggleMenu, closeMenu, toggleMobile, closeMobile,
} = useResponsiveNavigation()

const localBusinessSchema = {
    '@context': 'https://schema.org',
    '@type': 'SoftwareApplication',
    name: 'Hold My Lemonade',
    url: 'https://holdmylemonade.com',
    applicationCategory: 'LifestyleApplication',
    operatingSystem: 'Web, iOS',
    description: 'Family goal-setting and rewards app for kids. Set chores, track habits, earn points.',
    offers: {
        '@type': 'Offer',
        price: '0',
        priceCurrency: 'EUR',
    },
    author: {
        '@type': 'Organization',
        name: 'Hold My Lemonade',
        url: 'https://holdmylemonade.com',
        logo: 'https://holdmylemonade.com/og-image.png',
        contactPoint: {
            '@type': 'ContactPoint',
            contactType: 'customer service',
            url: 'https://holdmylemonade.com/contact',
        },
    },
}

</script>

<template>
    <div v-if="isV3" class="hml-app-shell v3 v3-ground flex flex-col">
        <Head>
            <meta v-if="$page.props?.csrf_token" name="csrf-token" :content="$page.props.csrf_token" />
        </Head>
        <JsonLd :schema="localBusinessSchema" />

        <header class="hml-header v3-ground z-40">
            <nav ref="headerBar" class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3">
                <Logo :height="44" :to="isAuthenticated ? '/app' : '/'" />

                <!-- Wide: everything in one row -->
                <div class="hidden items-center gap-2 lg:flex">
                    <div class="v3-seg" role="group" :aria-label="t('dashboard.v3.language')">
                        <button
                            v-for="language in V3_LANGUAGES"
                            :key="language.code"
                            type="button"
                            class="v3-seg-item"
                            style="min-height: 36px; padding: 0 12px"
                            :class="{ 'v3-seg-on': locale === language.code }"
                            :aria-pressed="locale === language.code ? 'true' : 'false'"
                            :aria-label="language.name"
                            :title="language.name"
                            @click="setV3Lang(language.code)"
                        >
                            {{ language.label }}
                        </button>
                    </div>

                    <Link v-if="isAuthenticated" href="/app" class="v3-btn v3-btn-ink v3-btn-sm">{{ t('menu.goToApp') }}</Link>
                    <template v-else>
                        <Link href="/demo/start/parent" class="v3-btn v3-btn-soft v3-btn-sm" @click="() => trackDemoClick('parent')">
                            {{ t('home.tryDemo') }}
                        </Link>
                        <Link v-if="currentPath !== '/login'" href="/login" class="v3-btn v3-btn-line v3-btn-sm">{{ t('home.ctaLogin') }}</Link>
                        <Link v-if="currentPath !== '/register'" href="/register" class="v3-btn v3-btn-ink v3-btn-sm">{{ t('home.ctaRegister') }}</Link>
                    </template>
                </div>

                <!-- Narrow: the main action and a menu -->
                <div class="flex items-center gap-2 lg:hidden">
                    <Link v-if="isAuthenticated" href="/app" class="v3-btn v3-btn-ink v3-btn-sm">{{ t('menu.goToApp') }}</Link>
                    <Link v-else-if="currentPath !== '/register'" href="/register" class="v3-btn v3-btn-ink v3-btn-sm">{{ t('home.ctaRegister') }}</Link>
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round"
                        aria-controls="hml-mobile-menu"
                        :aria-expanded="mobileOpen ? 'true' : 'false'"
                        :aria-label="t('menu.navigation', 'Navigation')"
                        @click.stop="toggleMobile"
                    >
                        <PixelIcon :name="mobileOpen ? 'close' : 'bars'" :size="16" />
                    </button>
                </div>
            </nav>

            <div
                v-show="mobileOpen"
                id="hml-mobile-menu"
                class="hml-mobile-sheet v3-ground fixed inset-x-0 z-50 overflow-y-auto overscroll-contain lg:hidden"
                :style="mobileMenuStyle"
            >
                <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 pb-6 pt-2">
                    <div class="v3-seg" role="group" :aria-label="t('dashboard.v3.language')">
                        <button
                            v-for="language in V3_LANGUAGES"
                            :key="language.code"
                            type="button"
                            class="v3-seg-item"
                            :class="{ 'v3-seg-on': locale === language.code }"
                            :aria-pressed="locale === language.code ? 'true' : 'false'"
                            :aria-label="language.name"
                            @click="setV3Lang(language.code); closeMobile()"
                        >
                            {{ language.label }}
                        </button>
                    </div>
                    <div class="v3-card flex flex-col overflow-hidden" style="border-radius: 24px">
                        <template v-if="isAuthenticated">
                            <Link href="/app" class="v3-menu-item" @click="closeMobile">{{ t('menu.goToApp') }}</Link>
                            <Link href="/settings" class="v3-menu-item v3-li-top" @click="closeMobile">{{ t('menu.settings') }}</Link>
                            <button type="button" class="v3-menu-item v3-li-top" @click="logout">{{ t('menu.logout') }}</button>
                        </template>
                        <template v-else>
                            <Link href="/demo/start/parent" class="v3-menu-item" @click="() => { trackDemoClick('parent'); closeMobile() }">
                                <PixelIcon name="people" :size="14" />{{ t('home.tryDemo') }}
                            </Link>
                            <Link href="/login" class="v3-menu-item v3-li-top" @click="closeMobile">
                                <PixelIcon name="next" :size="14" />{{ t('home.ctaLogin') }}
                            </Link>
                            <Link href="/register" class="v3-menu-item v3-li-top" @click="closeMobile">
                                <PixelIcon name="plus" :size="14" />{{ t('home.ctaRegister') }}
                            </Link>
                        </template>
                    </div>
                </div>
            </div>
        </header>

        <main class="flex min-w-0 flex-1 justify-center px-4 pb-10 pt-6 md:pt-10">
            <div class="w-full" :class="props.narrow ? 'max-w-md' : 'max-w-7xl'">
                <Flash look="v3" />
                <slot />
            </div>
        </main>

        <CookieConsent v-if="!nativeApp" look="v3" />
        <AppFooter look="v3" />
    </div>

    <div v-else class="hml-app-shell flex flex-col bg-[#fdfdfb]">
        <!-- Head meta -->
        <Head>
            <meta v-if="$page.props?.csrf_token" name="csrf-token" :content="$page.props.csrf_token" />
        </Head>
        <JsonLd :schema="localBusinessSchema" />

        <!-- HEADER -->
        <header class="hml-header z-40 border-b bg-[#fdfdfb]">
            <nav ref="headerBar" class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 text-sm text-gray-700">
                <!-- Left: Logo -->
                <div class="flex items-center gap-3 min-w-0">
                    <Logo :height="40" to="/" />
                </div>

                <!-- Right (desktop ≥ lg) -->
                <div class="hidden xl:flex items-center gap-3 xl:gap-4" id="hml-user-menu">
                    <LanguageSwitcher />
                    <template v-if="isAuthenticated">
                        <LemoBadge v-if="user?.role === 'kid'" :value="balance" />
                        <span class="hidden md:inline-block font-medium text-gray-900 truncate max-w-[12rem]">
                            {{ user?.name }}
                        </span>
                        <div class="relative">
                            <button
                                type="button"
                                class="inline-flex items-center justify-center rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50"
                                @click.stop="toggleMenu"
                                aria-haspopup="menu"
                                :aria-expanded="menuOpen ? 'true' : 'false'"
                                title="Settings"
                            >⚙️</button>

                            <div
                                v-show="menuOpen"
                                class="absolute right-0 top-10 z-50 w-44 overflow-hidden rounded-xl border bg-white shadow-lg"
                                role="menu"
                            >
                                <Link href="/app" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" role="menuitem" @click="closeMenu">
                                    {{ t('menu.goToApp') }}
                                </Link>
                                <Link href="/settings" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" role="menuitem" @click="closeMenu">
                                    {{ t('menu.settings') }}
                                </Link>
                                <button class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" role="menuitem" @click="logout">
                                    {{ t('menu.logout') }}
                                </button>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <Link
                            href="/demo/start/parent"
                            class="rounded-xl border border-amber-400 text-amber-700 bg-amber-50 px-3 py-1.5 hover:bg-amber-100 inline-flex items-center gap-1"
                            @click="() => trackDemoClick('parent')"
                        >
                            {{ t('home.tryDemo') }}
                        </Link>
                        <Link href="/login" class="rounded-xl border px-3 py-1.5 hover:bg-gray-50">
                            {{ t('home.ctaLogin') }}
                        </Link>
                        <Link href="/register" class="rounded-xl border bg-indigo-600 text-white border-indigo-600 px-3 py-1.5 hover:bg-indigo-500">
                            {{ t('home.ctaRegister') }}
                        </Link>
                    </template>
                </div>

                <!-- Right (mobile/tablet < lg): hamburger -->
                <div class="flex xl:hidden items-center gap-2">
                    <LemoBadge v-if="isAuthenticated && user?.role === 'kid'" :value="balance" size="sm" />
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-xl border border-gray-200 bg-white px-3 py-2 text-gray-700 hover:bg-gray-50"
                        @click.stop="toggleMobile"
                        aria-label="Open menu"
                        aria-controls="hml-mobile-menu"
                        :aria-expanded="mobileOpen ? 'true' : 'false'"
                    >☰</button>
                </div>
            </nav>

            <!-- Mobile/tablet sheet (full width under header) -->
            <div
                v-show="mobileOpen"
                id="hml-mobile-menu"
                class="hml-mobile-sheet xl:hidden fixed inset-x-0 z-50 overflow-y-auto overscroll-contain border-t bg-white shadow-md"
                :style="mobileMenuStyle"
            >
                <div class="mx-auto max-w-7xl px-4 py-3">
                    <!-- compact language switcher -->
                    <div class="mb-3">
                        <LanguageSwitcher align="left" />
                    </div>

                    <template v-if="isAuthenticated">
                        <div class="flex items-center justify-between gap-3 mb-2">
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-gray-900 truncate">{{ user?.name }}</div>
                                <div class="text-xs text-gray-500 truncate">{{ user?.email }}</div>
                            </div>
                            <LemoBadge v-if="user?.role === 'kid'" :value="balance" />
                        </div>

                        <div class="grid gap-2">
                            <Link href="/app" class="block rounded-xl border px-3 py-2 hover:bg-gray-50" @click="closeMobile">
                                {{ t('menu.goToApp') }}
                            </Link>
                            <Link href="/settings" class="block rounded-xl border px-3 py-2 hover:bg-gray-50" @click="closeMobile">
                                {{ t('menu.settings') }}
                            </Link>
                            <button class="w-full rounded-xl border px-3 py-2 hover:bg-gray-50 text-left" @click="logout">
                                {{ t('menu.logout') }}
                            </button>
                        </div>
                    </template>

                    <template v-else>
                        <div class="grid gap-2">
                            <Link
                                href="/demo/start/parent"
                                class="flex items-center gap-2 rounded-xl border border-amber-400 bg-amber-50 text-amber-700 px-3 py-2 hover:bg-amber-100"
                                @click="() => { trackDemoClick('parent'); closeMobile() }"
                            >
                                <span>👨‍👩‍👧</span>
                                {{ t('home.tryDemo') }}
                            </Link>
                            <Link href="/login" class="block rounded-xl border px-3 py-2 hover:bg-gray-50" @click="closeMobile">
                                {{ t('home.ctaLogin') }}
                            </Link>
                            <Link href="/register" class="block rounded-xl border bg-indigo-600 text-white border-indigo-600 px-3 py-2 text-center hover:bg-indigo-500" @click="closeMobile">
                                {{ t('home.ctaRegister') }}
                            </Link>
                        </div>
                    </template>
                </div>
            </div>
        </header>

        <!-- CONTENT -->
        <main
            class="min-w-0 flex-1 px-4 pb-6 pt-4 md:pt-6"
            :class="props.narrow ? 'flex items-center justify-center' : ''"
        >
            <div :class="props.narrow ? 'w-full max-w-md py-10' : 'w-full max-w-7xl mx-auto py-8'">
                <Flash />
                <slot />
            </div>
        </main>

        <CookieConsent v-if="!nativeApp" />
        <AppFooter />
    </div>
</template>
