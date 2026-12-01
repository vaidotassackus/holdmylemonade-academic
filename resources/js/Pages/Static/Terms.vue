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
            :title="t('static.terms.metaTitle')"
            :description="t('static.terms.metaDescription', '')"
            :seo="seo"
        />

        <PublicPage width="44rem">
            <PublicHero :title="t('static.terms.title')" :lead="t('static.terms.lead')" />

            <PublicSection :title="t('static.terms.sectionIntroTitle')">
                <p>{{ t('static.terms.sectionIntroBody1') }}</p>
                <p>{{ t('static.terms.sectionIntroBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionAccountsTitle')">
                <p>{{ t('static.terms.sectionAccountsBody1') }}</p>
                <ul>
                    <li>{{ t('static.terms.sectionAccountsList1') }}</li>
                    <li>{{ t('static.terms.sectionAccountsList2') }}</li>
                    <li>{{ t('static.terms.sectionAccountsList3') }}</li>
                </ul>
                <p>{{ t('static.terms.sectionAccountsBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionUsageTitle')">
                <p>{{ t('static.terms.sectionUsageBody1') }}</p>
                <ul>
                    <li>{{ t('static.terms.sectionUsageList1') }}</li>
                    <li>{{ t('static.terms.sectionUsageList2') }}</li>
                    <li>{{ t('static.terms.sectionUsageList3') }}</li>
                    <li>{{ t('static.terms.sectionUsageList4') }}</li>
                </ul>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionContentTitle')">
                <p>{{ t('static.terms.sectionContentBody1') }}</p>
                <p>{{ t('static.terms.sectionContentBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionPrivacyTitle')">
                <p>{{ t('static.terms.sectionPrivacyBody1') }}</p>
                <p>{{ t('static.terms.sectionPrivacyBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionChangesTitle')">
                <p>{{ t('static.terms.sectionChangesBody1') }}</p>
                <p>{{ t('static.terms.sectionChangesBody2') }}</p>
            </PublicSection>

            <PublicSection :title="t('static.terms.sectionContactTitle')">
                <p>
                    {{ t('static.terms.sectionContactBody', {
                    email: 'support@example.test',
                }) }}
                </p>
            </PublicSection>

            <p class="v3-muted m-0 max-w-[68ch] text-[13px] leading-normal">
                {{ t('static.terms.disclaimer') }}
            </p>
        </PublicPage>
    </GuestLayout>
</template>
