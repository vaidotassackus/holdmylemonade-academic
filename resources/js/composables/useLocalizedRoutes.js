import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

/**
 * URL mapping configuration (mirrors backend config/static-pages.php)
 */
const pageUrlMap = {
    'home': { en: '/', lt: '/lt', de: '/de' },
    'privacy': { en: '/privacy', lt: '/lt/privatumas', de: '/de/datenschutz' },
    'terms': { en: '/terms', lt: '/lt/taisykles', de: '/de/agb' },
    'about': { en: '/about', lt: '/lt/apie', de: '/de/ueber-uns' },
    'contact': { en: '/contact', lt: '/lt/kontaktai', de: '/de/kontakt' },
    'cookies': { en: '/cookies', lt: '/lt/slapukai', de: '/de/cookies' },
    'how-it-works': { en: '/how-it-works', lt: '/lt/kaip-tai-veikia', de: '/de/so-funktionierts' },
    'for-parents': { en: '/for-parents', lt: '/lt/tevams', de: '/de/fuer-eltern' },
    'rewards-system': { en: '/rewards-system', lt: '/lt/atlygio-sistema', de: '/de/belohnungssystem' },
    'chore-rewards': { en: '/chore-rewards-for-kids', lt: '/lt/atlygis-uz-darbus-vaikams', de: '/de/belohnungen-fuer-aufgaben' },
    'habit-tracking': { en: '/habit-tracking-for-kids', lt: '/lt/iprociu-sekimas-vaikams', de: '/de/gewohnheiten-tracker' },
    'morning-routine': { en: '/morning-routine-for-kids', lt: '/lt/ryto-rutina-vaikams', de: '/de/morgenroutine-fuer-kinder' },
    'evening-routine': { en: '/evening-routine-for-kids', lt: '/lt/vakaro-rutina-vaikams', de: '/de/abendroutine-fuer-kinder' },
    'school-habits': { en: '/school-habits-for-kids', lt: '/lt/mokyklos-iprociai-vaikams', de: '/de/schulgewohnheiten-fuer-kinder' },
    'kids-savings': { en: '/kids-savings-app', lt: '/lt/vaiku-finansinis-ugdymas', de: '/de/kinder-spar-app' },
    'chore-chart': { en: '/chore-chart-for-kids', lt: '/lt/namu-darbu-lentele-vaikams', de: '/de/aufgabentafel-fuer-kinder' },
    'smart-goal-generator': { en: '/tools/smart-goal-generator-for-kids', lt: '/lt/irankiai/smart-tikslu-generatorius-vaikams', de: '/de/tools/smart-ziele-generator-fuer-kinder' },
    'articles': { en: '/learn', lt: '/lt/straipsniai', de: '/de/artikel' },
}

/**
 * Supported locales
 */
const supportedLocales = ['en', 'lt', 'de']

/**
 * Composable for handling localized routes
 */
export function useLocalizedRoutes() {
    const { locale } = useI18n()
    const page = usePage()

    const currentLocale = computed(() => locale.value)

    /**
     * Get the localized URL for a page
     * @param {string} pageKey - The page key (e.g., 'privacy', 'about')
     * @param {string|null} targetLocale - Target locale (defaults to current)
     * @returns {string} The localized URL
     */
    function localizedUrl(pageKey, targetLocale = null) {
        const lang = targetLocale || locale.value
        return pageUrlMap[pageKey]?.[lang] || pageUrlMap[pageKey]?.['en'] || '/'
    }

    /**
     * Get the alternate URL for switching language on the current page
     * @param {string} targetLocale - Target locale ('en', 'lt', or 'de')
     * @returns {string} The alternate URL
     */
    function getAlternateUrl(targetLocale) {
        // First, check if we have SEO props with alternates
        const seo = page.props?.seo
        if (seo?.alternates?.[targetLocale]) {
            // Extract just the path from the full URL
            try {
                const url = new URL(seo.alternates[targetLocale])
                return url.pathname
            } catch {
                return seo.alternates[targetLocale]
            }
        }

        // For article pages without a translation, go to articles index
        if (seo?.pageKey === 'article') {
            return pageUrlMap['articles']?.[targetLocale] || '/learn'
        }

        // Fallback: detect current page from URL and map
        const currentPath = window.location.pathname

        // Find current page key by URL
        for (const [key, urls] of Object.entries(pageUrlMap)) {
            if (urls.en === currentPath || urls.lt === currentPath || urls.de === currentPath) {
                return urls[targetLocale] || urls.en
            }
        }

        // Last resort: toggle locale prefix
        if (targetLocale === 'lt' && !currentPath.startsWith('/lt') && !currentPath.startsWith('/de')) {
            return '/lt' + (currentPath === '/' ? '' : currentPath)
        }
        if (targetLocale === 'de' && !currentPath.startsWith('/lt') && !currentPath.startsWith('/de')) {
            return '/de' + (currentPath === '/' ? '' : currentPath)
        }
        if (targetLocale === 'en' && (currentPath.startsWith('/lt') || currentPath.startsWith('/de'))) {
            const stripped = currentPath.replace(/^\/(lt|de)/, '')
            return stripped || '/'
        }

        return currentPath
    }

    /**
     * Check if current page is a localized static page
     * @returns {boolean}
     */
    function isLocalizedPage() {
        return !!page.props?.seo?.pageKey
    }

    return {
        currentLocale,
        localizedUrl,
        getAlternateUrl,
        isLocalizedPage,
        pageUrlMap,
        supportedLocales,
    }
}
