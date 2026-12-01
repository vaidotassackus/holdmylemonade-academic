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
const { breadcrumbSchema, webPageSchema } = buildSchemas('howItWorks')

// v3 look: the related pages for the shared foot.
const relatedLinks = computed(() => [
    { href: localizedUrl('for-parents'), label: t('static.forParents.title') },
    { href: localizedUrl('morning-routine'), label: t('static.morningRoutine.title') },
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.howItWorks.metaTitle')"
            :description="t('static.howItWorks.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.howItWorks.title')" :lead="t('static.howItWorks.lead')" />

            <PublicSection :title="t('static.howItWorks.goalsTitle')">
                <p>{{ t('static.howItWorks.goalsBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.howItWorks.lemoTitle')">
                <p>{{ t('static.howItWorks.lemoBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.howItWorks.rewardsTitle')">
                <p>{{ t('static.howItWorks.rewardsBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.howItWorks.streaksTitle')">
                <p>{{ t('static.howItWorks.streaksBody') }}</p>
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.howItWorks.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
