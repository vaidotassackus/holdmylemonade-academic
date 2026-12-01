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
            :title="t('static.cookies.metaTitle')"
            :description="t('static.cookies.metaDescription', '')"
            :seo="seo"
        />

        <PublicPage>
            <PublicHero :title="t('static.cookies.title')" :lead="t('static.cookies.lead')" />

            <PublicSection :title="t('static.cookies.section1Title')">
                <p>{{ t('static.cookies.section1Body') }}</p>
            </PublicSection>

            <p class="v3-muted m-0 max-w-[68ch] text-[13px] leading-normal">
                {{ t('static.cookies.disclaimer') }}
            </p>
        </PublicPage>
    </GuestLayout>
</template>
