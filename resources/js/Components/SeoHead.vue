<script setup>
import { Head, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    seo: { type: Object, default: () => ({}) },
})

const alternates = computed(() => props.seo?.alternates || {})
const canonical = computed(() => props.seo?.canonical || '')
// The link preview image in the page's language (scripts/render-share-images.mjs).
const page = usePage()
const ogImage = computed(() => {
    if (props.seo?.ogImage) return props.seo.ogImage
    const lang = ['lt', 'en', 'de'].includes(page.props?.locale) ? page.props.locale : 'en'
    return `https://holdmylemonade.com/og-image-${lang}.png`
})
const ogType = computed(() => props.seo?.ogType || 'website')
</script>

<template>
    <Head :title="title">
        <!-- Canonical URL -->
        <link v-if="canonical" rel="canonical" :href="canonical" />

        <!-- Meta description -->
        <meta v-if="description" name="description" :content="description" />

        <!-- hreflang alternates -->
        <link
            v-for="(url, lang) in alternates"
            :key="lang"
            rel="alternate"
            :hreflang="lang"
            :href="url"
        />

        <!-- Open Graph -->
        <meta property="og:title" :content="title" />
        <meta v-if="description" property="og:description" :content="description" />
        <meta property="og:type" :content="ogType" />
        <meta v-if="canonical" property="og:url" :content="canonical" />
        <meta property="og:image" :content="ogImage" />
        <meta property="og:site_name" content="Hold My Lemonade" />

        <!-- Twitter Card -->
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" :content="title" />
        <meta v-if="description" name="twitter:description" :content="description" />
        <meta name="twitter:image" :content="ogImage" />
    </Head>
</template>
