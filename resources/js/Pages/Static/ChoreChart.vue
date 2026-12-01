<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import PublicPage from '@/Components/V3/Public/PublicPage.vue'
import PublicHero from '@/Components/V3/Public/PublicHero.vue'
import PublicSection from '@/Components/V3/Public/PublicSection.vue'
import PublicRows from '@/Components/V3/Public/PublicRows.vue'
import PublicFaq from '@/Components/V3/Public/PublicFaq.vue'
import PublicCta from '@/Components/V3/Public/PublicCta.vue'
import PublicRelated from '@/Components/V3/Public/PublicRelated.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed } from 'vue'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'
import { useStaticPageSchema } from '@/composables/useStaticPageSchema'

const { t } = useI18n()
const page = usePage()
const seo = computed(() => page.props.seo || {})
const { localizedUrl } = useLocalizedRoutes()
const relatedArticles = computed(() => page.props.relatedArticles || [])
const { buildSchemas } = useStaticPageSchema()
const { webPageSchema } = buildSchemas('choreChart')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.choreChart.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.choreChart.faq${i}A`),
        },
    })),
}))

const breadcrumbSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: [
        {
            '@type': 'ListItem',
            position: 1,
            name: 'Hold My Lemonade',
            item: seo.value.locale === 'en'
                ? 'https://holdmylemonade.com/'
                : `https://holdmylemonade.com/${seo.value.locale}`,
        },
        {
            '@type': 'ListItem',
            position: 2,
            name: t('static.choreChart.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const listItems = computed(() => [1, 2, 3, 4, 5].map(i => t(`static.choreChart.feature${i}`)))
const ageItems = computed(() => [1, 2, 3].map(i => ({
    title: t(`static.choreChart.age${i}Title`),
    text: t(`static.choreChart.age${i}Body`),
})))
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.choreChart.faq${i}Q`),
    a: t(`static.choreChart.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.choreChart.metaTitle')"
            :description="t('static.choreChart.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.choreChart.title')" :lead="t('static.choreChart.lead')" />

            <PublicSection :title="t('static.choreChart.problemTitle')">
                <p>{{ t('static.choreChart.problemBody') }}</p>
                <p>{{ t('static.choreChart.problemBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreChart.solutionTitle')">
                <p>{{ t('static.choreChart.solutionBody') }}</p>
                <p>{{ t('static.choreChart.solutionBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreChart.featuresTitle')">
                <PublicRows :items="listItems" icon="check" tone="mint" />
            </PublicSection>

            <PublicSection :title="t('static.choreChart.ageTitle')">
                <PublicRows :items="ageItems" />
            </PublicSection>

            <PublicSection :title="t('static.choreChart.tipsTitle')">
                <p>{{ t('static.choreChart.tipsBody') }}</p>
                <p>{{ t('static.choreChart.tipsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreChart.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.choreChart.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
