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
const { webPageSchema } = buildSchemas('kidsSavings')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.kidsSavings.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.kidsSavings.faq${i}A`),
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
            name: t('static.kidsSavings.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const listItems = computed(() => [1, 2, 3, 4].map(i => t(`static.kidsSavings.step${i}`)))
const ageItems = computed(() => [1, 2, 3].map(i => ({
    title: t(`static.kidsSavings.age${i}Title`),
    text: t(`static.kidsSavings.age${i}Body`),
})))
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.kidsSavings.faq${i}Q`),
    a: t(`static.kidsSavings.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.kidsSavings.metaTitle')"
            :description="t('static.kidsSavings.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.kidsSavings.title')" :lead="t('static.kidsSavings.lead')" />

            <PublicSection :title="t('static.kidsSavings.problemTitle')">
                <p>{{ t('static.kidsSavings.problemBody') }}</p>
                <p>{{ t('static.kidsSavings.problemBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.kidsSavings.solutionTitle')">
                <p>{{ t('static.kidsSavings.solutionBody') }}</p>
                <p>{{ t('static.kidsSavings.solutionBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.kidsSavings.howItWorksTitle')">
                <PublicRows :items="listItems" icon="star" tone="lemon" />
            </PublicSection>

            <PublicSection :title="t('static.kidsSavings.ageTitle')">
                <PublicRows :items="ageItems" />
            </PublicSection>

            <PublicSection :title="t('static.kidsSavings.tipsTitle')">
                <p>{{ t('static.kidsSavings.tipsBody') }}</p>
                <p>{{ t('static.kidsSavings.tipsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.kidsSavings.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.kidsSavings.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
