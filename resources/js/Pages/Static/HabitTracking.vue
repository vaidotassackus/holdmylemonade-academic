<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import PublicPage from '@/Components/V3/Public/PublicPage.vue'
import PublicHero from '@/Components/V3/Public/PublicHero.vue'
import PublicSection from '@/Components/V3/Public/PublicSection.vue'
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
const { webPageSchema } = buildSchemas('habitTracking')

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: [1, 2, 3].map(i => ({
        '@type': 'Question',
        name: t(`static.habitTracking.faq${i}Q`),
        acceptedAnswer: {
            '@type': 'Answer',
            text: t(`static.habitTracking.faq${i}A`),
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
            name: t('static.habitTracking.metaTitle'),
        },
    ],
}))

// v3 look: what the shared parts of the page show.
const badgeDays = [7, 14, 30, 100, 365]
const faqItems = computed(() => [1, 2, 3].map(i => ({
    q: t(`static.habitTracking.faq${i}Q`),
    a: t(`static.habitTracking.faq${i}A`),
})))
const relatedLinks = computed(() => [
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
    { href: localizedUrl('evening-routine'), label: t('static.eveningRoutine.title') },
    { href: localizedUrl('school-habits'), label: t('static.schoolHabits.title') },
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.habitTracking.metaTitle')"
            :description="t('static.habitTracking.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.habitTracking.title')" :lead="t('static.habitTracking.lead')" />

            <PublicSection :title="t('static.habitTracking.whyTitle')">
                <p>{{ t('static.habitTracking.whyBody') }}</p>
                <p>{{ t('static.habitTracking.whyBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.habitTracking.streaksTitle')">
                <p>{{ t('static.habitTracking.streaksBody') }}</p>
                <p>{{ t('static.habitTracking.streaksBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.habitTracking.badgesTitle')">
                <p>{{ t('static.habitTracking.badgesBody') }}</p>
                <div class="flex flex-wrap gap-2">
                    <span
                        v-for="days in badgeDays"
                        :key="days"
                        class="v3-pill v3-pastel v3-peach"
                        style="font-size: 14px; padding: 6px 12px"
                    >
                        {{ days }} {{ t('static.habitTracking.days') }}
                    </span>
                </div>
            </PublicSection>

            <PublicSection :title="t('static.habitTracking.whatTitle')">
                <p>{{ t('static.habitTracking.whatBody') }}</p>
                <p>{{ t('static.habitTracking.whatBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.habitTracking.bonusTitle')">
                <p>{{ t('static.habitTracking.bonusBody') }}</p>
                <div>
                    <span class="v3-pill v3-pill-card">Premium</span>
                </div>
            </PublicSection>

            <PublicSection :title="t('static.habitTracking.faqTitle')">
                <PublicFaq :items="faqItems" />
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.habitTracking.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :articles="relatedArticles" :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
