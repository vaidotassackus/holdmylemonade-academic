<script setup>
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'

const { t } = useI18n()
const { localizedUrl } = useLocalizedRoutes()

defineProps({
    // 'v3': on the page's own ground, with a hairline above.
    look: { type: String, default: '' },
})

const STORES = [
    {
        name: 'App Store',
        href: 'https://apps.apple.com/lt/app/hold-my-lemonade/id6755819137',
        icon: 'M16.37 1.98c.06.93-.27 1.84-.78 2.59-.63.91-1.68 1.6-2.68 1.52-.09-.93.3-1.9.88-2.64.58-.75 1.64-1.48 2.58-1.47zM21.5 17.08c-.46 1.06-.68 1.53-1.26 2.47-.81 1.27-1.95 2.86-3.36 2.87-1.26.01-1.58-.82-3.29-.82s-2.07.8-3.31.83c-1.4.02-2.47-1.44-3.28-2.71-2.27-3.6-2.5-7.82-1.11-9.96.99-1.55 2.58-2.47 4.08-2.49 1.27-.02 2.47.86 3.29.86.8 0 2.3-1.06 3.87-.91.66.03 2.52.27 3.71 2.02-.1.06-2.21 1.28-2.19 3.82.02 3.05 2.67 4.07 2.85 4.15z',
    },
    {
        name: 'Google Play',
        href: 'https://play.google.com/store/apps/details?id=com.holdmylemonade.app',
        icon: 'M3.6 2.4c-.46-.26-.98-.21-1.38.11L13.5 13.8l3.1-3.1-9.66-8.3-.34-.2zM14.6 12l2.89 2.9 3.2-1.85c.6-.35.6-1.23 0-1.58l-3.2-1.85L14.6 12zM13.5 13.8L2.22 3.49c-.2.2-.32.49-.32.81v15.4c0 .32.12.61.32.81L13.5 13.8zM14.6 12l3.1 3.1-9.66 8.3c.47.21 1 .17 1.45-.08l7.0-4.04 4.2-2.42c.6-.35.6-1.23 0-1.58l-4.2-2.42-7.0-4.04c-.45-.26-.98-.29-1.45-.08L14.6 12z',
    },
]
const LINKS = [
    ['how-it-works', 'footer.howItWorks'],
    ['for-parents', 'footer.forParents'],
    ['articles', 'footer.learn'],
    ['contact', 'footer.contact'],
    ['privacy', 'footer.privacy'],
    ['terms', 'footer.terms'],
]
</script>

<template>
    <footer v-if="look === 'v3'" class="v3 v3-foot">
        <div class="v3-foot-inner">
            <span class="v3-muted text-[13px]">
                © {{ new Date().getFullYear() }} Hold My Lemonade. {{ t('footer.rights') }}
            </span>

            <div class="flex flex-wrap items-center justify-center gap-2">
                <a
                    v-for="store in STORES"
                    :key="store.name"
                    :href="store.href"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="v3-btn v3-btn-soft v3-btn-sm"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path :d="store.icon" /></svg>
                    {{ store.name }}
                </a>
            </div>

            <nav class="flex flex-wrap items-center justify-center gap-x-5 gap-y-1">
                <Link v-for="[name, key] in LINKS" :key="name" :href="localizedUrl(name)" class="v3-foot-link">
                    {{ t(key) }}
                </Link>
            </nav>
        </div>
    </footer>

    <footer v-else class="border-t bg-gray-50/80 mt-10">
        <div
            class="mx-auto max-w-7xl px-4 py-8 flex flex-col md:flex-row items-center justify-between gap-6 text-xs md:text-sm text-gray-500"
        >
            <!-- LEFT SIDE -->
            <div class="text-center md:text-left space-y-1">
                <div class="text-[11px] md:text-xs text-gray-500">
                    © {{ new Date().getFullYear() }} Hold My Lemonade. {{ t('footer.rights') }}
                </div>
            </div>

            <!-- MIDDLE: DOWNLOAD APP -->
            <div class="flex flex-col items-center gap-2">
                <div class="flex items-center gap-3">
                    <!-- App Store Badge -->
                    <a
                        href="https://apps.apple.com/lt/app/hold-my-lemonade/id6755819137"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-2 justify-center h-9 px-4 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium bg-white hover:bg-gray-50 transition"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
                            <path d="M16.37 1.98c.06.93-.27 1.84-.78 2.59-.63.91-1.68 1.6-2.68 1.52-.09-.93.3-1.9.88-2.64.58-.75 1.64-1.48 2.58-1.47zM21.5 17.08c-.46 1.06-.68 1.53-1.26 2.47-.81 1.27-1.95 2.86-3.36 2.87-1.26.01-1.58-.82-3.29-.82s-2.07.8-3.31.83c-1.4.02-2.47-1.44-3.28-2.71-2.27-3.6-2.5-7.82-1.11-9.96.99-1.55 2.58-2.47 4.08-2.49 1.27-.02 2.47.86 3.29.86.8 0 2.3-1.06 3.87-.91.66.03 2.52.27 3.71 2.02-.1.06-2.21 1.28-2.19 3.82.02 3.05 2.67 4.07 2.85 4.15z"/>
                        </svg>
                        App Store
                    </a>
                    <!-- Google Play -->
                    <a
                        href="https://play.google.com/store/apps/details?id=com.holdmylemonade.app"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-2 justify-center h-9 px-4 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium bg-white hover:bg-gray-50 transition"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
                            <path d="M3.6 2.4c-.46-.26-.98-.21-1.38.11L13.5 13.8l3.1-3.1-9.66-8.3-.34-.2zM14.6 12l2.89 2.9 3.2-1.85c.6-.35.6-1.23 0-1.58l-3.2-1.85L14.6 12zM13.5 13.8L2.22 3.49c-.2.2-.32.49-.32.81v15.4c0 .32.12.61.32.81L13.5 13.8zM14.6 12l3.1 3.1-9.66 8.3c.47.21 1 .17 1.45-.08l7.0-4.04 4.2-2.42c.6-.35.6-1.23 0-1.58l-4.2-2.42-7.0-4.04c-.45-.26-.98-.29-1.45-.08L14.6 12z"/>
                        </svg>
                        Google Play
                    </a>
                </div>
            </div>

            <!-- RIGHT SIDE MENU -->
            <nav class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                <Link :href="localizedUrl('how-it-works')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.howItWorks') }}
                </Link>
                <Link :href="localizedUrl('for-parents')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.forParents') }}
                </Link>
                <Link :href="localizedUrl('articles')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.learn') }}
                </Link>
                <Link :href="localizedUrl('contact')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.contact') }}
                </Link>
                <Link :href="localizedUrl('privacy')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.privacy') }}
                </Link>
                <Link :href="localizedUrl('terms')" class="hover:text-gray-800 transition-colors">
                    {{ t('footer.terms') }}
                </Link>
            </nav>
        </div>
    </footer>
</template>

<style scoped>
.v3-foot { margin-top: 40px; border-top: 1px solid rgb(var(--v3-line)); }
.v3-foot-inner {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 16px 24px;
    max-width: 80rem;
    margin: 0 auto;
    padding: 24px 16px 32px;
}
.v3-foot-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    font-size: 14px;
    font-weight: 600;
    color: rgb(var(--v3-muted));
    text-decoration: none;
}
.v3-foot-link:hover { color: rgb(var(--v3-text)); }

@media (max-width: 767px) {
    .v3-foot-inner { flex-direction: column; text-align: center; }
}
</style>
