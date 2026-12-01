<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import Breadcrumbs from '@/Components/Breadcrumbs.vue'
import EmptyState from '@/Components/EmptyState.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed } from 'vue'

const { t } = useI18n()
const page = usePage()
const seo = computed(() => page.props.seo || {})
const articles = computed(() => page.props.articles || { data: [] })
const activeCategory = computed(() => page.props.activeCategory || null)
const pageTitle = computed(() => page.props.indexTitle || t('articles.title'))
const pageLead = computed(() => page.props.indexLead || t('articles.lead'))
const metaTitle = computed(() => seo.value.metaTitle || t('articles.metaTitle'))
const metaDescription = computed(() => seo.value.metaDescription || t('articles.metaDescription', ''))
const activeCategoryLabel = computed(() => activeCategory.value ? t(`articles.category.${activeCategory.value}`) : '')
const articleIndexPaths = {
    en: '/learn',
    lt: '/lt/straipsniai',
    de: '/de/artikel',
}
const articlesIndexUrl = computed(() => articleIndexPaths[seo.value.locale] || articleIndexPaths.en)
const categoryHubLabels = {
    en: {
        heading: 'Explore by parenting moment',
        lead: 'Start with the situation you are trying to improve, then choose the guide that fits your child best.',
        cta: 'Open topic',
    },
    lt: {
        heading: 'Naršykite pagal situaciją šeimoje',
        lead: 'Pradėkite nuo temos, kurią norite pagerinti namuose, tada pasirinkite tinkamiausią straipsnį.',
        cta: 'Atidaryti temą',
    },
    de: {
        heading: 'Nach Familiensituation stöbern',
        lead: 'Beginnen Sie mit dem Thema, das Sie zu Hause verbessern möchten, und wählen Sie dann den passenden Leitfaden.',
        cta: 'Thema öffnen',
    },
}
const categoryHubDescriptions = {
    en: {
        chores: 'Practical ways to turn chores into visible routines without constant reminders.',
        routines: 'Morning, evening, and school-day routines that feel lighter for everyone.',
        rewards: 'Reward systems that stay motivating without becoming bribes.',
        habits: 'Small repeatable habits that help children build confidence over time.',
        'screen-time': 'Clearer screen-time boundaries without turning every evening into a debate.',
        finances: 'Simple money lessons, saving habits, and child-friendly responsibility.',
        independence: 'Ideas that help children do more for themselves step by step.',
        school: 'School-year structure, preparation, and calmer transitions.',
        motivation: 'Ways to help kids start, continue, and finish tasks with less friction.',
    },
    lt: {
        chores: 'Praktiški būdai namų darbus paversti matoma rutina be nuolatinių priminimų.',
        routines: 'Ryto, vakaro ir mokyklos dienos rutinos, kurios šeimai tampa lengvesnės.',
        rewards: 'Apdovanojimų sistema, kuri motyvuoja, bet netampa paprastu papirkinėjimu.',
        habits: 'Maži pasikartojantys įpročiai, padedantys vaikui auginti pasitikėjimą savimi.',
        'screen-time': 'Aiškesnės ekranų ribos be kasvakarinės kovos dėl dar penkių minučių.',
        finances: 'Paprastos pinigų, taupymo ir atsakomybės pamokos vaikams.',
        independence: 'Idėjos, kaip vaikui po truputį daugiau padaryti savarankiškai.',
        school: 'Mokslo metų struktūra, pasiruošimas ir ramesni perėjimai.',
        motivation: 'Būdai padėti vaikui pradėti, tęsti ir užbaigti užduotis su mažiau trinties.',
    },
    de: {
        chores: 'Praktische Wege, Aufgaben zu sichtbaren Routinen zu machen, ohne ständig zu erinnern.',
        routines: 'Morgen-, Abend- und Schultagsroutinen, die sich für alle leichter anfühlen.',
        rewards: 'Belohnungssysteme, die motivieren, ohne wie Bestechung zu wirken.',
        habits: 'Kleine wiederholbare Gewohnheiten, die Kindern Schritt für Schritt Sicherheit geben.',
        'screen-time': 'Klarere Bildschirmzeit-Grenzen, ohne jeden Abend neu zu verhandeln.',
        finances: 'Einfache Geldlektionen, Spargewohnheiten und kindgerechte Verantwortung.',
        independence: 'Ideen, die Kindern helfen, Schritt für Schritt selbstständiger zu werden.',
        school: 'Struktur für das Schuljahr, Vorbereitung und ruhigere Übergänge.',
        motivation: 'Wege, Kindern den Start, das Dranbleiben und das Abschließen zu erleichtern.',
    },
}
const categoryStarterLabels = {
    en: {
        heading: 'Start here',
        lead: 'These guides are the best first steps for this topic.',
        cta: 'Read guide',
    },
    lt: {
        heading: 'Nuo ko pradėti?',
        lead: 'Šie gidai yra geriausi pirmi žingsniai šioje temoje.',
        cta: 'Skaityti gidą',
    },
    de: {
        heading: 'Hier starten',
        lead: 'Diese Ratgeber sind die besten ersten Schritte zu diesem Thema.',
        cta: 'Ratgeber lesen',
    },
}

function formatDate(iso) {
    if (!iso) return ''
    return new Date(iso).toLocaleDateString(seo.value.locale === 'lt' ? 'lt-LT' : seo.value.locale === 'de' ? 'de-DE' : 'en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    })
}

function absoluteUrl(url) {
    try {
        return new URL(url, 'https://holdmylemonade.com').href
    } catch {
        return url
    }
}

function internalUrl(url) {
    if (!url) return '#'
    try {
        const parsed = new URL(url, 'https://holdmylemonade.com')
        return `${parsed.pathname}${parsed.search}${parsed.hash}`
    } catch {
        return url
    }
}

/* ---------- JSON-LD Structured Data ---------- */
const breadcrumbSchema = computed(() => {
    const itemListElement = [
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
            name: t('articles.title'),
            item: absoluteUrl(articlesIndexUrl.value),
        },
    ]

    if (activeCategory.value) {
        itemListElement.push({
            '@type': 'ListItem',
            position: 3,
            name: activeCategoryLabel.value,
            item: seo.value.canonical,
        })
    }

    return {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement,
    }
})

const collectionSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'CollectionPage',
    name: metaTitle.value,
    description: metaDescription.value,
    url: seo.value.canonical,
    inLanguage: seo.value.locale === 'lt' ? 'lt-LT' : seo.value.locale === 'de' ? 'de-DE' : 'en-US',
    isPartOf: {
        '@type': 'WebSite',
        name: 'Hold My Lemonade',
        url: 'https://holdmylemonade.com',
    },
    ...(!activeCategory.value && categoryHub.value.items.length > 1 ? {
        hasPart: categoryHub.value.items.map(cat => ({
            '@type': 'CollectionPage',
            name: t(`articles.category.${cat.key}`),
            description: cat.description,
            url: absoluteUrl(cat.href),
        })),
    } : {}),
}))

const itemListSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'ItemList',
    name: pageTitle.value,
    description: pageLead.value,
    itemListOrder: 'https://schema.org/ItemListOrderAscending',
    numberOfItems: articles.value.data.length,
    itemListElement: articles.value.data.map((article, index) => ({
        '@type': 'ListItem',
        position: index + 1,
        item: {
            '@type': 'Article',
            headline: article.title,
            description: article.excerpt || undefined,
            url: absoluteUrl(article.url),
            ...(article.featured_image ? { image: absoluteUrl(article.featured_image) } : {}),
        },
    })),
}))

const breadcrumbItems = computed(() => {
    const homeUrl = seo.value.locale === 'en' ? '/' : `/${seo.value.locale}`
    const items = [
        { label: 'Hold My Lemonade', href: homeUrl },
        activeCategory.value
            ? { label: t('articles.title'), href: articlesIndexUrl.value }
            : { label: t('articles.title') },
    ]

    if (activeCategory.value) {
        items.push({ label: activeCategoryLabel.value })
    }

    return items
})

const categories = computed(() => {
    if (Array.isArray(page.props.categories) && page.props.categories.length) {
        return page.props.categories
    }

    const cats = new Set()
    articles.value.data.forEach(a => { if (a.category) cats.add(a.category) })
    return [...cats].sort().map(cat => ({ key: cat, url: articlesIndexUrl.value }))
})

const categoryHub = computed(() => {
    const locale = seo.value.locale || 'en'
    const labels = categoryHubLabels[locale] || categoryHubLabels.en
    const descriptions = categoryHubDescriptions[locale] || categoryHubDescriptions.en

    return {
        heading: labels.heading,
        lead: labels.lead,
        cta: labels.cta,
        items: categories.value.map(cat => ({
            ...cat,
            description: descriptions[cat.key] || descriptions.motivation,
            href: internalUrl(cat.url),
        })),
    }
})

const categoryListSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'ItemList',
    name: categoryHub.value.heading,
    description: categoryHub.value.lead,
    itemListElement: categoryHub.value.items.map((cat, index) => ({
        '@type': 'ListItem',
        position: index + 1,
        name: t(`articles.category.${cat.key}`),
        description: cat.description,
        url: absoluteUrl(cat.href),
    })),
}))

const filteredArticles = computed(() => {
    return articles.value.data
})

const categoryStarter = computed(() => {
    const locale = seo.value.locale || 'en'
    const labels = categoryStarterLabels[locale] || categoryStarterLabels.en

    return {
        ...labels,
        items: filteredArticles.value.slice(0, 3),
    }
})
</script>

<template>
    <GuestLayout look="v3" :narrow="false">
        <SeoHead
            :title="metaTitle"
            :description="metaDescription"
            :seo="seo"
        />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="collectionSchema" />
        <JsonLd :schema="itemListSchema" />
        <JsonLd
            v-if="!activeCategory && categoryHub.items.length > 1"
            :schema="categoryListSchema"
        />

        <main class="v3 flex flex-col gap-8 pb-4">
            <Breadcrumbs :items="breadcrumbItems" />
            <header class="flex max-w-4xl flex-col gap-4">
                <h1 class="v3-h1">
                    {{ pageTitle }}
                </h1>
                <p class="v3-muted lead m-0">
                    {{ pageLead }}
                </p>
            </header>

            <!-- Category filter -->
            <nav
                v-if="activeCategory && categories.length > 1"
                class="v3-seg"
                :aria-label="t('articles.allCategories')"
            >
                <Link
                    :href="articlesIndexUrl"
                    class="v3-seg-item"
                    :class="{ 'v3-seg-on': !activeCategory }"
                    :aria-current="!activeCategory ? 'page' : undefined"
                >
                    {{ t('articles.allCategories') }}
                </Link>
                <Link
                    v-for="cat in categories"
                    :key="cat.key"
                    :href="internalUrl(cat.url)"
                    class="v3-seg-item"
                    :class="{ 'v3-seg-on': activeCategory === cat.key }"
                    :aria-current="activeCategory === cat.key ? 'page' : undefined"
                >
                    {{ t(`articles.category.${cat.key}`) }}
                </Link>
            </nav>

            <!-- Category starter -->
            <section
                v-if="activeCategory && categoryStarter.items.length"
                class="flex flex-col gap-5"
                aria-labelledby="article-category-starter-heading"
            >
                <div class="flex max-w-2xl flex-col gap-2">
                    <p class="v3-eyebrow m-0">
                        {{ activeCategoryLabel }}
                    </p>
                    <h2 id="article-category-starter-heading" class="v3-h2">
                        {{ categoryStarter.heading }}
                    </h2>
                    <p class="v3-muted m-0">
                        {{ categoryStarter.lead }}
                    </p>
                </div>

                <div class="grid gap-3 lg:grid-cols-3">
                    <Link
                        v-for="article in categoryStarter.items"
                        :key="article.url"
                        :href="article.url"
                        class="v3-card card-link flex flex-col gap-2 p-5"
                    >
                        <p v-if="article.published_at || article.reading_time" class="v3-small v3-muted m-0 flex flex-wrap items-center gap-2">
                            <time v-if="article.published_at">
                                {{ formatDate(article.published_at) }}
                            </time>
                            <span v-if="article.published_at && article.reading_time" aria-hidden="true">·</span>
                            <span v-if="article.reading_time">
                                {{ article.reading_time }} {{ t('articles.readingTimeUnit') }}
                            </span>
                        </p>
                        <h3 class="v3-h3">
                            {{ article.title }}
                        </h3>
                        <p v-if="article.excerpt" class="v3-muted m-0 line-clamp-2 text-[15px]">
                            {{ article.excerpt }}
                        </p>
                        <span class="card-cta v3-label mt-auto pt-1">
                            {{ categoryStarter.cta }}
                        </span>
                    </Link>
                </div>
            </section>

            <!-- Category hub -->
            <section
                v-if="!activeCategory && categoryHub.items.length > 1"
                class="flex flex-col gap-5"
                aria-labelledby="article-category-hub-heading"
            >
                <div class="flex max-w-3xl flex-col gap-2">
                    <h2 id="article-category-hub-heading" class="v3-h2">
                        {{ categoryHub.heading }}
                    </h2>
                    <p class="v3-muted m-0">
                        {{ categoryHub.lead }}
                    </p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Link
                        v-for="cat in categoryHub.items"
                        :key="cat.key"
                        :href="cat.href"
                        class="v3-card card-link flex flex-col gap-2 p-5"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="v3-h3">
                                {{ t(`articles.category.${cat.key}`) }}
                            </h3>
                            <PixelIcon name="next" :size="16" class="mt-1" />
                        </div>
                        <p class="v3-muted m-0 text-[15px]">
                            {{ cat.description }}
                        </p>
                        <span class="card-cta v3-label mt-auto pt-1">
                            {{ categoryHub.cta }}
                        </span>
                    </Link>
                </div>
            </section>

            <!-- Articles grid -->
            <div v-if="filteredArticles.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Link
                    v-for="article in filteredArticles"
                    :key="article.url"
                    :href="article.url"
                    class="v3-card card-link flex flex-col overflow-hidden"
                >
                    <div v-if="article.featured_image" class="aspect-[16/9] overflow-hidden">
                        <img
                            :src="article.featured_image"
                            :alt="article.title"
                            class="h-full w-full object-cover"
                        />
                    </div>
                    <div class="flex flex-col gap-2 p-5">
                        <p v-if="article.published_at || article.reading_time" class="v3-small v3-muted m-0 flex flex-wrap items-center gap-2">
                            <time v-if="article.published_at">
                                {{ formatDate(article.published_at) }}
                            </time>
                            <span v-if="article.published_at && article.reading_time" aria-hidden="true">·</span>
                            <span v-if="article.reading_time">
                                {{ article.reading_time }} {{ t('articles.readingTimeUnit') }}
                            </span>
                        </p>
                        <h2 class="v3-h3">
                            {{ article.title }}
                        </h2>
                        <p v-if="article.excerpt" class="v3-muted m-0 line-clamp-3 text-[15px]">
                            {{ article.excerpt }}
                        </p>
                    </div>
                </Link>
            </div>

            <!-- Empty state -->
            <EmptyState
                v-else
                look="v3"
                icon="bulb"
                tone="lilac"
                :description="t('articles.empty')"
            />

            <!-- Pagination -->
            <nav
                v-if="articles.links && articles.last_page > 1"
                class="v3-card flex flex-wrap items-center justify-center gap-1.5 p-4"
                style="border-radius: 24px"
            >
                <!-- "Previous" on the first page, "Next" on the last and "..." have
                     no URL. Inertia 2's Link throws on a null href, so those are spans. -->
                <template v-for="(link, index) in articles.links" :key="index">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        v-html="link.label"
                        class="v3-btn v3-btn-sm v3-num"
                        :class="link.active ? 'v3-btn-ink' : 'v3-btn-soft'"
                        :aria-current="link.active ? 'page' : undefined"
                    />
                    <span
                        v-else
                        v-html="link.label"
                        aria-disabled="true"
                        class="v3-btn v3-btn-soft v3-btn-sm v3-num"
                        style="opacity: 0.5; cursor: default"
                    />
                </template>
            </nav>
        </main>
    </GuestLayout>
</template>

<style scoped>
.lead {
    font-size: 18px;
    line-height: 1.55;
    max-width: 68ch;
}

/* A whole card is the link: no underline, a darker hairline on hover. */
.card-link {
    color: rgb(var(--v3-text));
    text-decoration: none;
}

.card-link:hover {
    border-color: rgb(var(--v3-text) / 0.35);
}

/* The filter chips are links here, not buttons. */
.v3-seg-item {
    text-decoration: none;
}

.card-link:hover .card-cta {
    text-decoration: underline;
    text-underline-offset: 3px;
}
</style>
