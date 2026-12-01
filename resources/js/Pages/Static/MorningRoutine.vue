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
const { webPageSchema } = buildSchemas('morningRoutine')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.morningRoutine.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.morningRoutine.faq${i}A`),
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
            name: t('static.morningRoutine.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const listItems = computed(() => [1, 2, 3, 4, 5, 6].map(i => t(`static.morningRoutine.example${i}`)))
const ageItems = computed(() => [1, 2, 3].map(i => ({
    title: t(`static.morningRoutine.age${i}Title`),
    text: t(`static.morningRoutine.age${i}Body`),
})))
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.morningRoutine.faq${i}Q`),
    a: t(`static.morningRoutine.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('evening-routine'), label: t('static.eveningRoutine.title') },
    { href: localizedUrl('school-habits'), label: t('static.schoolHabits.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.morningRoutine.metaTitle')"
            :description="t('static.morningRoutine.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.morningRoutine.title')" :lead="t('static.morningRoutine.lead')" />

            <PublicSection :title="t('static.morningRoutine.whyTitle')">
                <p>{{ t('static.morningRoutine.whyBody') }}</p>
                <p>{{ t('static.morningRoutine.whyBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.morningRoutine.howTitle')">
                <p>{{ t('static.morningRoutine.howBody') }}</p>
                <p>{{ t('static.morningRoutine.howBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.morningRoutine.examplesTitle')">
                <PublicRows :items="listItems" icon="loop" tone="mint" />
            </PublicSection>

            <PublicSection :title="t('static.morningRoutine.ageTitle')">
                <PublicRows :items="ageItems" />
            </PublicSection>

            <PublicSection :title="t('static.morningRoutine.tipsTitle')">
                <p>{{ t('static.morningRoutine.tipsBody') }}</p>
                <p>{{ t('static.morningRoutine.tipsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.morningRoutine.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.morningRoutine.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
