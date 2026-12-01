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
const { breadcrumbSchema, webPageSchema } = buildSchemas('rewardsSystem')

// v3 look: the related pages for the shared foot.
const relatedLinks = computed(() => [
    { href: localizedUrl('how-it-works'), label: t('static.howItWorks.title') },
    { href: localizedUrl('for-parents'), label: t('static.forParents.title') },
    { href: localizedUrl('chore-rewards'), label: t('static.choreRewards.title') },
])
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.rewardsSystem.metaTitle')"
            :description="t('static.rewardsSystem.metaDescription', '')"
            :seo="seo"
        />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.rewardsSystem.title')" :lead="t('static.rewardsSystem.lead')" />

            <PublicSection :title="t('static.rewardsSystem.earningTitle')">
                <p>{{ t('static.rewardsSystem.earningBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.rewardsSystem.creatingTitle')">
                <p>{{ t('static.rewardsSystem.creatingBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.rewardsSystem.redemptionTitle')">
                <p>{{ t('static.rewardsSystem.redemptionBody') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.rewardsSystem.infinityTitle')">
                <p>{{ t('static.rewardsSystem.infinityBody') }}</p>
                <div>
                    <span class="v3-pill v3-pill-card">Premium</span>
                </div>
            </PublicSection>

            <PublicCta>
                <Link href="/register" class="v3-btn v3-btn-ink">
                    {{ t('static.rewardsSystem.cta') }}
                </Link>
            </PublicCta>

            <PublicRelated :links="relatedLinks" />
        </PublicPage>
    </GuestLayout>
</template>
