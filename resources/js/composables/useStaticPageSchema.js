import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

/**
 * Composable for generating WebPage + BreadcrumbList structured data
 * on static pillar pages.
 */
export function useStaticPageSchema() {
    const { t } = useI18n()
    const page = usePage()
    const seo = computed(() => page.props.seo || {})

    const locale = computed(() => seo.value.locale || 'en')
    const inLanguage = computed(() => {
        const map = { lt: 'lt-LT', de: 'de-DE', en: 'en-US' }
        return map[locale.value] || 'en-US'
    })

    const homeUrl = computed(() =>
        locale.value === 'en' ? 'https://holdmylemonade.com/' : `https://holdmylemonade.com/${locale.value}`
    )

    function buildSchemas(pageKey) {
        const metaTitle = computed(() => t(`static.${pageKey}.metaTitle`))
        const metaDescription = computed(() => t(`static.${pageKey}.metaDescription`, ''))
        const pageName = computed(() => t(`static.${pageKey}.title`))

        const breadcrumbSchema = computed(() => ({
            '@context': 'https://schema.org',
            '@type': 'BreadcrumbList',
            itemListElement: [
                {
                    '@type': 'ListItem',
                    position: 1,
                    name: 'Hold My Lemonade',
                    item: homeUrl.value,
                },
                {
                    '@type': 'ListItem',
                    position: 2,
                    name: pageName.value,
                },
            ],
        }))

        const webPageSchema = computed(() => ({
            '@context': 'https://schema.org',
            '@type': 'WebPage',
            name: metaTitle.value,
            description: metaDescription.value,
            url: seo.value.canonical,
            inLanguage: inLanguage.value,
            isPartOf: {
                '@type': 'WebSite',
                name: 'Hold My Lemonade',
                url: 'https://holdmylemonade.com',
            },
            publisher: {
                '@type': 'Organization',
                name: 'Hold My Lemonade',
                url: 'https://holdmylemonade.com',
            },
        }))

        return { breadcrumbSchema, webPageSchema }
    }

    return { buildSchemas }
}
