<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import PublicPage from '@/Components/V3/Public/PublicPage.vue'
import PublicHero from '@/Components/V3/Public/PublicHero.vue'
import PublicSection from '@/Components/V3/Public/PublicSection.vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed } from 'vue'

const { t } = useI18n()
const page = usePage()
const seo = computed(() => page.props.seo || {})
</script>

<template>
    <GuestLayout look="v3">
        <SeoHead
            :title="t('static.privacy.metaTitle')"
            :description="t('static.privacy.metaDescription', '')"
            :seo="seo"
        />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.privacy.title')" :lead="t('static.privacy.lead')" />

            <PublicSection :title="t('static.privacy.section1Title')">
                <p>{{ t('static.privacy.section1Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section2Title')">
                <p>{{ t('static.privacy.section2Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section3Title')">
                <p>{{ t('static.privacy.section3Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section4Title')">
                <p>{{ t('static.privacy.section4Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section5Title')">
                <p>{{ t('static.privacy.section5Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section6Title')">
                <p>{{ t('static.privacy.section6Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section7Title')">
                <p>{{ t('static.privacy.section7Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section8Title')">
                <p>{{ t('static.privacy.section8Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.section9Title')">
                <p>{{ t('static.privacy.section9Body') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.privacy.sectionContactTitle')">
                <p>
                    {{ t('static.privacy.sectionContactBody', {
                    email: 'support@example.test',
                }) }}
                </p>
            </PublicSection>

            <p class="v3-muted m-0 max-w-[68ch] text-[13px] leading-normal">
                {{ t('static.privacy.disclaimer') }}
            </p>
        </PublicPage>
    </GuestLayout>
</template>
