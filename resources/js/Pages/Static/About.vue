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
            :title="t('static.about.metaTitle')"
            :description="t('static.about.metaDescription', '')"
            :seo="seo"
        />

        <PublicPage>
            <PublicHero :title="t('static.about.title')" :lead="t('static.about.lead')" />

            <PublicSection :title="t('static.about.section1Title')">
                <p>{{ t('static.about.section1Body') }}</p>
            </PublicSection>
        </PublicPage>
    </GuestLayout>
</template>
