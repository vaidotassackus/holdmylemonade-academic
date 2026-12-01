<script setup>
// The foot of an SEO page: related articles (when the server sends any) and
// links to the related pages.
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

defineProps({
    articles: { type: Array, default: () => [] },
    // { href, label }
    links: { type: Array, default: () => [] },
})

const { t } = useI18n()
</script>

<template>
    <section v-if="articles.length" class="pub-related">
        <h3 class="v3-h3">{{ t('static.relatedArticles') }}</h3>
        <div class="grid gap-4 sm:grid-cols-3">
            <Link
                v-for="article in articles"
                :key="article.url"
                :href="article.url"
                class="v3-card pub-article"
            >
                <div v-if="article.featured_image" class="aspect-[16/9] overflow-hidden">
                    <img :src="article.featured_image" :alt="article.title" class="h-full w-full object-cover" loading="lazy" />
                </div>
                <div class="p-4">
                    <h4 class="m-0 line-clamp-2 text-[15px] font-bold leading-snug">{{ article.title }}</h4>
                </div>
            </Link>
        </div>
    </section>

    <section v-if="links.length" class="pub-related">
        <h3 class="v3-h3">{{ t('static.relatedPages') }}</h3>
        <div class="flex flex-wrap gap-x-6 gap-y-1">
            <Link v-for="link in links" :key="link.href" :href="link.href" class="v3-link">
                {{ link.label }}
            </Link>
        </div>
    </section>
</template>

<style scoped>
.pub-related {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding-top: 28px;
    border-top: 1px solid rgb(var(--v3-line));
}

.pub-article {
    display: block;
    overflow: hidden;
    border-radius: 24px;
    text-decoration: none;
}

.pub-article:hover h4 { text-decoration: underline; text-underline-offset: 3px; }
</style>
