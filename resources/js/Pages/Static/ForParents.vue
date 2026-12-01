<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import PublicPage from '@/Components/V3/Public/PublicPage.vue'
import PublicHero from '@/Components/V3/Public/PublicHero.vue'
import PublicSection from '@/Components/V3/Public/PublicSection.vue'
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
const { buildSchemas } = useStaticPageSchema()
const { breadcrumbSchema, webPageSchema } = buildSchemas('forParents')

// v3 look: the related pages for the shared foot.
const relatedLinks = computed(() => [
    { href: localizedUrl('how-it-works'), label: t('static.howItWorks.title') },
    { href: localizedUrl('rewards-system'), label: t('static.rewardsSystem.title') },
    { href: localizedUrl('habit-tracking'), label: t('static.habitTracking.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.forParents.metaTitle')"
            :description="t('static.forParents.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.forParents.title')" :lead="t('static.forParents.lead')" />

            <PublicSection :title="t('static.forParents.controlTitle')">
                <p>{{ t('static.forParents.controlBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.forParents.transparencyTitle')">
                <p>{{ t('static.forParents.transparencyBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.forParents.insightsTitle')">
                <p>{{ t('static.forParents.insightsBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.forParents.noArgumentsTitle')">
                <p>{{ t('static.forParents.noArgumentsBody') }}</p>
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.forParents.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
