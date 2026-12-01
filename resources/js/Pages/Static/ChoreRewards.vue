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
const { webPageSchema } = buildSchemas('choreRewards')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.choreRewards.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.choreRewards.faq${i}A`),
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
            name: t('static.choreRewards.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const listItems = computed(() => [1, 2, 3, 4, 5].map(i => t(`static.choreRewards.example${i}`)))
const ageItems = computed(() => [1, 2, 3].map(i => ({
    title: t(`static.choreRewards.age${i}Title`),
    text: t(`static.choreRewards.age${i}Body`),
})))
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.choreRewards.faq${i}Q`),
    a: t(`static.choreRewards.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
    { href: localizedUrl('evening-routine'), label: t('static.eveningRoutine.title') },
    { href: localizedUrl('school-habits'), label: t('static.schoolHabits.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.choreRewards.metaTitle')"
            :description="t('static.choreRewards.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.choreRewards.title')" :lead="t('static.choreRewards.lead')" />

            <PublicSection :title="t('static.choreRewards.problemTitle')">
                <p>{{ t('static.choreRewards.problemBody') }}</p>
                <p>{{ t('static.choreRewards.problemBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreRewards.solutionTitle')">
                <p>{{ t('static.choreRewards.solutionBody') }}</p>
                <p>{{ t('static.choreRewards.solutionBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreRewards.examplesTitle')">
                <PublicRows :items="listItems" icon="gift" tone="berry" />
            </PublicSection>

            <PublicSection :title="t('static.choreRewards.ageTitle')">
                <PublicRows :items="ageItems" />
            </PublicSection>

            <PublicSection :title="t('static.choreRewards.tipsTitle')">
                <p>{{ t('static.choreRewards.tipsBody') }}</p>
                <p>{{ t('static.choreRewards.tipsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.choreRewards.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.choreRewards.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
