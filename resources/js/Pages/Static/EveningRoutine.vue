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
const { webPageSchema } = buildSchemas('eveningRoutine')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.eveningRoutine.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.eveningRoutine.faq${i}A`),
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
            name: t('static.eveningRoutine.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const listItems = computed(() => [1, 2, 3, 4, 5, 6].map(i => t(`static.eveningRoutine.example${i}`)))
const ageItems = computed(() => [1, 2, 3].map(i => ({
    title: t(`static.eveningRoutine.age${i}Title`),
    text: t(`static.eveningRoutine.age${i}Body`),
})))
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.eveningRoutine.faq${i}Q`),
    a: t(`static.eveningRoutine.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
    { href: localizedUrl('school-habits'), label: t('static.schoolHabits.title') },
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.eveningRoutine.metaTitle')"
            :description="t('static.eveningRoutine.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.eveningRoutine.title')" :lead="t('static.eveningRoutine.lead')" />

            <PublicSection :title="t('static.eveningRoutine.whyTitle')">
                <p>{{ t('static.eveningRoutine.whyBody') }}</p>
                <p>{{ t('static.eveningRoutine.whyBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.eveningRoutine.howTitle')">
                <p>{{ t('static.eveningRoutine.howBody') }}</p>
                <p>{{ t('static.eveningRoutine.howBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.eveningRoutine.examplesTitle')">
                <PublicRows :items="listItems" icon="loop" tone="mint" />
            </PublicSection>

            <PublicSection :title="t('static.eveningRoutine.ageTitle')">
                <PublicRows :items="ageItems" />
            </PublicSection>

            <PublicSection :title="t('static.eveningRoutine.tipsTitle')">
                <p>{{ t('static.eveningRoutine.tipsBody') }}</p>
                <p>{{ t('static.eveningRoutine.tipsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.eveningRoutine.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.eveningRoutine.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
