<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import Breadcrumbs from '@/Components/Breadcrumbs.vue'
import SmartGoalGenerator from '@/Components/Articles/SmartGoalGenerator.vue'
import SmartGoalWorksheet from '@/Components/Articles/SmartGoalWorksheet.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useLocalizedRoutes } from '@/composables/useLocalizedRoutes'
import { trackEvent } from '@/utils/analytics'
import { writeArticleRoutineDraft } from '@/utils/articleRoutineDraft'
import { familyStarterRoutine } from '@/utils/familyStarterPlans'

const { t } = useI18n()
const page = usePage()
const seo = computed(() => page.props.seo || {})
const article = computed(() => page.props.article || {})
const relatedArticles = computed(() => page.props.relatedArticles || [])
const smartGoalArticleSlugs = new Set([
    'kaip-kelti-tikslus-vaikams-smart-metodas',
    'how-to-set-goals-for-kids-smart-method',
    'ziele-setzen-fuer-kinder-smart-methode',
    'smart-tikslu-vaikams-pavyzdziai',
    'smart-goals-for-kids-examples',
    'smart-ziele-fuer-kinder-beispiele',
    'tikslu-kelimo-veiklos-vaikams',
    'goal-setting-activities-for-kids',
    'ziele-setzen-mit-kindern-uebungen',
    'smart-tikslu-darbo-lapas-vaikams',
    'goal-setting-worksheet-for-kids',
    'smart-ziele-arbeitsblatt-fuer-kinder',
])
const isSmartGoalArticle = computed(() => smartGoalArticleSlugs.has(article.value.slug))
const smartGoalWorksheetSlugs = new Set([
    'smart-tikslu-darbo-lapas-vaikams',
    'goal-setting-worksheet-for-kids',
    'smart-ziele-arbeitsblatt-fuer-kinder',
])
const isSmartGoalWorksheet = computed(() => smartGoalWorksheetSlugs.has(article.value.slug))
const { localizedUrl } = useLocalizedRoutes()
const articleCategoryLabel = computed(() => article.value.category ? t(`articles.category.${article.value.category}`) : '')
const articleCategoryUrl = computed(() => article.value.category_url || null)

const seoTitle = computed(() =>
    seo.value.metaTitle || article.value.title || t('articles.metaTitle')
)
const seoDescription = computed(() =>
    seo.value.metaDescription || article.value.excerpt || ''
)

function formatDate(iso) {
    if (!iso) return ''
    const locale = seo.value.locale === 'lt' ? 'lt-LT' : seo.value.locale === 'de' ? 'de-DE' : 'en-US'
    return new Date(iso).toLocaleDateString(locale, {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    })
}

function absoluteUrl(url) {
    if (!url) return undefined

    try {
        return new URL(url, 'https://holdmylemonade.com').href
    } catch {
        return url
    }
}

/* ---------- JSON-LD Structured Data ---------- */
const indexLabel = computed(() => {
    const labels = { lt: 'Straipsniai', de: 'Artikel', en: 'Learn' }
    return labels[seo.value.locale] || labels.en
})

const faqs = computed(() => article.value.faqs || [])
const openFaq = ref(null)
function toggleFaq(index) {
    openFaq.value = openFaq.value === index ? null : index
}

const breadcrumbItems = computed(() => {
    const homeUrl = seo.value.locale === 'en'
        ? '/'
        : `/${seo.value.locale}`
    return [
        { label: 'Hold My Lemonade', href: homeUrl },
        { label: indexLabel.value, href: localizedUrl('articles') },
        ...(articleCategoryUrl.value ? [{ label: articleCategoryLabel.value, href: articleCategoryUrl.value }] : []),
        { label: article.value.title },
    ]
})

const ctaCopyByLocale = {
    lt: {
        eyebrow: 'Pritaikykite praktiškai',
        primaryLabel: 'Išbandyti nemokamai',
        secondaryLabel: 'Susijęs įrankis',
        default: {
            title: 'Paverskite idėją vaiko tikslu',
            body: 'Sukurkite pirmą tikslą, sekite progresą ir leiskite vaikui matyti, ką jau pavyko padaryti.',
        },
        categories: {
            chores: {
                title: 'Paverskite pareigas aiškiais tikslais',
                body: 'Vaikas mato, ką reikia atlikti, už ką gauna Lemo ir kiek progreso jau sukaupė.',
            },
            rewards: {
                title: 'Sukurkite atlygio sistemą be chaoso',
                body: 'Tėvai valdo apdovanojimus, o vaikas aiškiai mato, kiek Lemo dar reikia norimam pasirinkimui.',
            },
            routines: {
                title: 'Paverskite rutiną mažais laimėjimais',
                body: 'Ryto ar vakaro žingsniai tampa matomais tikslais, o ne dar vienu priminimu.',
            },
            habits: {
                title: 'Padėkite įpročiui tapti matomu',
                body: 'Kai vaikas mato dienos progresą, nuoseklumas tampa lengviau suprantamas ir lengviau išlaikomas.',
            },
            school: {
                title: 'Sukurkite mokyklos tikslus be spaudimo',
                body: 'Skaitymas, namų darbai ar pasiruošimas rytojui gali tapti aiškiais mažais žingsniais.',
            },
            finances: {
                title: 'Leiskite vaikui mokytis taupyti praktiškai',
                body: 'Lemo padeda vaikui suprasti pasirinkimus, kaupimą ir atidėtą norą saugioje šeimos sistemoje.',
            },
            independence: {
                title: 'Duokite daugiau savarankiškumo be chaoso',
                body: 'Vaikas turi aiškią struktūrą, o tėvai mato, kas vyksta, neprimindami kiekvieno žingsnio.',
            },
            motivation: {
                title: 'Mažiau priminimų, daugiau aiškumo',
                body: 'Tikslai, progresas ir apdovanojimai padeda vaikui suprasti, kodėl verta pradėti ir užbaigti.',
            },
            'screen-time': {
                title: 'Paverskite taisykles matomais susitarimais',
                body: 'Aiškūs tikslai ir apdovanojimai padeda kalbėti apie ekranus ramiau ir konkrečiau.',
            },
        },
    },
    en: {
        eyebrow: 'Put it into practice',
        primaryLabel: 'Try it free',
        secondaryLabel: 'Related tool',
        default: {
            title: 'Turn this idea into a child-sized goal',
            body: 'Create a first goal, track progress, and help your child see what they have already finished.',
        },
        categories: {
            chores: {
                title: 'Turn chores into clear goals',
                body: 'Kids see what needs to be done, what earns Lemo, and how much progress they have made.',
            },
            rewards: {
                title: 'Build a reward system without chaos',
                body: 'Parents stay in control while kids understand exactly what they are saving toward.',
            },
            routines: {
                title: 'Turn routines into small wins',
                body: 'Morning and evening steps become visible goals instead of another reminder.',
            },
            habits: {
                title: 'Make habits visible enough to stick',
                body: 'Daily progress helps kids understand consistency and notice the small wins that keep them going.',
            },
            school: {
                title: 'Create school goals without pressure',
                body: 'Reading, homework, and tomorrow prep can become clear steps instead of another daily negotiation.',
            },
            finances: {
                title: 'Let kids practice saving safely',
                body: 'Lemo helps children understand choices, saving, and delayed rewards inside a family-controlled system.',
            },
            independence: {
                title: 'Give more independence with structure',
                body: 'Kids get a clear plan, while parents can see progress without reminding every single step.',
            },
            motivation: {
                title: 'Less nagging, more clarity',
                body: 'Goals, progress, and rewards help kids understand why starting and finishing matters.',
            },
            'screen-time': {
                title: 'Turn rules into visible agreements',
                body: 'Clear goals and rewards make screen-time conversations calmer and more concrete.',
            },
        },
    },
    de: {
        eyebrow: 'Praktisch anwenden',
        primaryLabel: 'Kostenlos testen',
        secondaryLabel: 'Passendes Werkzeug',
        default: {
            title: 'Macht aus der Idee ein klares Kinderziel',
            body: 'Erstellt ein erstes Ziel, verfolgt den Fortschritt und zeigt eurem Kind, was schon geschafft ist.',
        },
        categories: {
            chores: {
                title: 'Macht Aufgaben zu klaren Zielen',
                body: 'Kinder sehen, was zu tun ist, wofuer sie Lemo bekommen und wie weit sie schon sind.',
            },
            rewards: {
                title: 'Ein Belohnungssystem ohne Chaos',
                body: 'Eltern behalten die Kontrolle, waehrend Kinder genau sehen, worauf sie sparen.',
            },
            routines: {
                title: 'Macht Routinen zu kleinen Erfolgen',
                body: 'Morgen- und Abendroutinen werden sichtbare Ziele statt weiterer Erinnerungen.',
            },
            habits: {
                title: 'Macht Gewohnheiten sichtbar',
                body: 'Wenn Kinder täglichen Fortschritt sehen, wird Dranbleiben konkreter und leichter verständlich.',
            },
            school: {
                title: 'Schulziele ohne Druck',
                body: 'Lesen, Hausaufgaben und Vorbereitung für morgen werden klare kleine Schritte statt täglicher Diskussion.',
            },
            finances: {
                title: 'Sparen praktisch üben',
                body: 'Lemo hilft Kindern, Entscheidungen, Sparen und spätere Belohnungen in einem sicheren Familiensystem zu verstehen.',
            },
            independence: {
                title: 'Mehr Selbstständigkeit mit Struktur',
                body: 'Kinder bekommen einen klaren Plan, während Eltern den Fortschritt sehen, ohne jeden Schritt zu erinnern.',
            },
            motivation: {
                title: 'Weniger Erinnern, mehr Klarheit',
                body: 'Ziele, Fortschritt und Belohnungen helfen Kindern zu verstehen, warum Anfangen und Fertigmachen wichtig ist.',
            },
            'screen-time': {
                title: 'Regeln sichtbar machen',
                body: 'Klare Ziele und Belohnungen machen Gespräche über Bildschirmzeit ruhiger und konkreter.',
            },
        },
    },
}

const ctaLandingHrefs = {
    lt: {
        chores: '/lt/namu-darbu-lentele-vaikams',
        rewards: '/lt/atlygis-uz-darbus-vaikams',
        routines: '/lt/ryto-rutina-vaikams',
        habits: '/lt/iprociu-sekimas-vaikams',
        school: '/lt/mokyklos-iprociai-vaikams',
        finances: '/lt/vaiku-finansinis-ugdymas',
        independence: '/lt/kaip-tai-veikia',
        motivation: '/lt/kaip-tai-veikia',
        'screen-time': '/lt/iprociu-sekimas-vaikams',
        default: '/lt/kaip-tai-veikia',
    },
    en: {
        chores: '/chore-chart-for-kids',
        rewards: '/chore-rewards-for-kids',
        routines: '/morning-routine-for-kids',
        habits: '/habit-tracking-for-kids',
        school: '/school-habits-for-kids',
        finances: '/kids-savings-app',
        default: '/how-it-works',
    },
    de: {
        chores: '/de/aufgabentafel-fuer-kinder',
        rewards: '/de/belohnungen-fuer-aufgaben',
        routines: '/de/morgenroutine-fuer-kinder',
        habits: '/de/gewohnheiten-tracker',
        school: '/de/schulgewohnheiten-fuer-kinder',
        finances: '/de/kinder-spar-app',
        default: '/de',
    },
}

const articleCta = computed(() => {
    const locale = seo.value.locale || 'en'
    const copy = ctaCopyByLocale[locale] || ctaCopyByLocale.en
    const category = article.value.category || 'default'
    const categoryCopy = copy.categories?.[category] || copy.default
    const landingHref = ctaLandingHrefs[locale]?.[category] || ctaLandingHrefs[locale]?.default || '/how-it-works'

    return {
        ...copy,
        ...categoryCopy,
        secondaryHref: landingHref,
    }
})

const routineAgeGroup = ref('7-9')
const routineTimeOfDay = ref('morning')
const routineError = ref('')
const articleRoutine = computed(() => familyStarterRoutine({
    locale: seo.value.locale || 'en',
    category: article.value.category || 'routines',
    ageGroup: routineAgeGroup.value,
    timeOfDay: routineTimeOfDay.value,
}))
const selectedRoutineGoalIndexes = ref([0, 1, 2])
const routineSection = ref(null)
let routineObserver = null
let routineViewed = false

function toggleRoutineGoal(index) {
    const selected = new Set(selectedRoutineGoalIndexes.value)
    if (selected.has(index)) {
        if (selected.size === 1) return
        selected.delete(index)
    } else {
        selected.add(index)
    }

    selectedRoutineGoalIndexes.value = [...selected].sort()
}

function startArticleRoutine() {
    routineError.value = ''
    const locale = seo.value.locale || 'en'
    const category = article.value.category || 'default'
    const goals = articleRoutine.value.goals.filter((_, index) => selectedRoutineGoalIndexes.value.includes(index))
    const draft = writeArticleRoutineDraft({
        source: 'article_routine',
        origin: article.value.slug,
        locale,
        category,
        goals,
        reward: articleRoutine.value.reward,
    })

    if (!draft) {
        routineError.value = t('articles.smartGoal.saveError')
        return
    }

    trackEvent('article_routine_started', {
        category,
        locale,
        goal_count: goals.length,
    })

    router.visit(`/register?entry=article_routine&category=${encodeURIComponent(category)}`)
}

onMounted(() => {
    if (!routineSection.value || typeof IntersectionObserver === 'undefined') return

    routineObserver = new IntersectionObserver((entries) => {
        if (routineViewed || !entries.some(entry => entry.isIntersecting)) return
        routineViewed = true
        trackEvent('article_routine_viewed', {
            category: article.value.category || 'default',
            locale: seo.value.locale || 'en',
        }, { serverFallback: false })
        routineObserver?.disconnect()
    }, { threshold: 0.35 })

    routineObserver.observe(routineSection.value)
})

onBeforeUnmount(() => routineObserver?.disconnect())
</script>

<template>
    <GuestLayout look="v3" :narrow="false">
        <SeoHead
            :title="seoTitle"
            :description="seoDescription"
            :seo="seo"
        />
        <!-- Structured data is rendered server side by app.blade.php. -->

        <main class="v3 pb-4">
            <!-- Breadcrumbs -->
            <div class="mb-6">
                <Breadcrumbs :items="breadcrumbItems" />
            </div>

            <!-- Featured image -->
            <div v-if="article.featured_image" class="article-image mx-auto mb-8 max-w-5xl overflow-hidden">
                <img
                    :src="article.featured_image"
                    :alt="article.title"
                    class="aspect-[16/7] w-full object-cover"
                />
            </div>

            <!-- Article header -->
            <header class="mx-auto mb-8 flex max-w-3xl flex-col gap-4">
                <div class="v3-small v3-muted flex flex-wrap items-center gap-x-3 gap-y-1">
                    <time v-if="article.published_at">
                        {{ formatDate(article.published_at) }}
                    </time>
                    <span v-if="article.published_at && article.reading_time" aria-hidden="true">·</span>
                    <span v-if="article.reading_time">
                        {{ article.reading_time }} {{ t('articles.readingTimeUnit') }}
                    </span>
                    <span v-if="article.category && article.reading_time" aria-hidden="true">·</span>
                    <Link
                        v-if="articleCategoryUrl"
                        :href="articleCategoryUrl"
                        class="v3-link v3-small"
                    >
                        {{ articleCategoryLabel }}
                    </Link>
                    <span v-else-if="article.category">
                        {{ articleCategoryLabel }}
                    </span>
                </div>
                <h1 class="v3-h1">
                    {{ article.title }}
                </h1>
                <p v-if="article.excerpt" class="v3-muted lead m-0">
                    {{ article.excerpt }}
                </p>
            </header>

            <aside class="v3-block v3-pastel v3-lemon mx-auto mb-10 flex max-w-3xl flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="v3-h3">{{ t('growthEntry.articleTitle') }}</p>
                    <p class="m-0 text-[15px]">{{ t('growthEntry.articleBody') }}</p>
                </div>
                <a
                    href="#article-family-tool"
                    class="v3-btn v3-btn-ink v3-btn-wrap shrink-0"
                    @click="trackEvent('article_tool_cta_clicked', { article_slug: article.slug, tool: isSmartGoalArticle ? 'smart_goal_generator' : 'article_routine' })"
                >
                    {{ t(isSmartGoalArticle ? 'growthEntry.tryGoal' : 'growthEntry.tryRoutine') }} <span aria-hidden="true">↓</span>
                </a>
            </aside>

            <!-- Article body (rendered markdown). The "prose" class stays only
                 as a hook for the browser tests; the look comes from the
                 scoped rules below. -->
            <article
                class="prose article-body mx-auto"
                v-html="article.body"
            />

            <div id="article-family-tool" class="scroll-mt-6">
                <SmartGoalWorksheet
                    v-if="isSmartGoalWorksheet"
                    :locale="seo.locale || 'en'"
                    :article-slug="article.slug"
                />

                <SmartGoalGenerator
                    v-if="isSmartGoalArticle"
                    :locale="seo.locale || 'en'"
                    :article-slug="article.slug"
                />

                <!-- Practical CTA -->
                <section
                    v-else
                    ref="routineSection"
                    class="v3-card mx-auto mt-12 max-w-3xl overflow-hidden"
                    aria-labelledby="article-routine-title"
                >
                    <div class="flex flex-col gap-2 p-5 sm:p-6">
                        <p class="v3-eyebrow m-0">
                            {{ articleCta.eyebrow }}
                        </p>
                        <h2 id="article-routine-title" class="v3-h2">
                            {{ articleCta.title }}
                        </h2>
                        <p class="v3-muted m-0">
                            {{ articleCta.body }}
                        </p>
                    </div>

                    <div class="v3-li-top grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                        <div class="v3-field">
                            <label for="article-routine-age">{{ t('growthEntry.ageLabel') }}</label>
                            <select id="article-routine-age" v-model="routineAgeGroup" :aria-label="t('growthEntry.ageLabel')" class="v3-input">
                                <option value="7-9">{{ t('growthEntry.ageYounger') }}</option>
                                <option value="10-12">{{ t('growthEntry.ageOlder') }}</option>
                            </select>
                        </div>
                        <div class="v3-field">
                            <label for="article-routine-time">{{ t('growthEntry.timeLabel') }}</label>
                            <select id="article-routine-time" v-model="routineTimeOfDay" :aria-label="t('growthEntry.timeLabel')" class="v3-input">
                                <option value="morning">{{ t('growthEntry.morning') }}</option>
                                <option value="evening">{{ t('growthEntry.evening') }}</option>
                            </select>
                        </div>
                        <p class="v3-field-hint m-0 sm:col-span-2">{{ t('growthEntry.routineHint') }}</p>
                    </div>

                    <div class="v3-li-top grid lg:grid-cols-[minmax(0,1fr)_15rem]">
                        <div>
                            <label
                                v-for="(goal, index) in articleRoutine.goals"
                                :key="goal.title"
                                class="v3-li cursor-pointer"
                            >
                                <span class="check-box">
                                    <input
                                        type="checkbox"
                                        class="check-input"
                                        :checked="selectedRoutineGoalIndexes.includes(index)"
                                        @change="toggleRoutineGoal(index)"
                                    />
                                    <PixelIcon v-if="selectedRoutineGoalIndexes.includes(index)" name="check" :size="18" class="check-mark" />
                                </span>
                                <span class="v3-label min-w-0 flex-1">
                                    {{ goal.title }}
                                </span>
                                <span class="v3-amt v3-small shrink-0">+{{ goal.target_lemo }}<LemoIcon label="Lemo" /></span>
                            </label>
                        </div>

                        <div class="p-4 pt-0 lg:pl-0 lg:pt-4">
                            <div class="v3-tile v3-pastel v3-berry h-full">
                                <p class="v3-eyebrow m-0">
                                    {{ t('articles.routine.reward') }}
                                </p>
                                <p class="v3-label m-0">
                                    {{ articleRoutine.reward.title }}
                                </p>
                                <p class="v3-amt v3-small m-0">{{ articleRoutine.reward.price_lemo }}<LemoIcon label="Lemo" /></p>
                            </div>
                        </div>
                    </div>

                    <div class="v3-li-top flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <button
                            type="button"
                            class="v3-btn v3-btn-ink"
                            @click="startArticleRoutine"
                        >
                            {{ t('articles.routine.usePlan') }}
                        </button>
                        <Link
                            :href="articleCta.secondaryHref"
                            class="v3-link justify-center"
                        >
                            {{ articleCta.secondaryLabel }}
                        </Link>
                    </div>
                    <p v-if="routineError" role="alert" class="v3-field-error m-0 px-5 pb-4 sm:px-6">{{ routineError }}</p>
                </section>
            </div>

            <!-- FAQ section -->
            <div v-if="faqs.length" class="mx-auto mt-14 flex max-w-3xl flex-col gap-5">
                <h2 class="v3-h2">
                    {{ t('articles.faqTitle') }}
                </h2>
                <div class="flex flex-col gap-3">
                    <div
                        v-for="(faq, index) in faqs"
                        :key="index"
                        class="v3-card overflow-hidden"
                        style="border-radius: 24px"
                    >
                        <button
                            type="button"
                            class="faq-question v3-label"
                            :aria-expanded="openFaq === index ? 'true' : 'false'"
                            @click="toggleFaq(index)"
                        >
                            <span>{{ faq.question }}</span>
                            <PixelIcon
                                name="next"
                                :size="16"
                                class="shrink-0"
                                :class="openFaq === index ? '-rotate-90' : 'rotate-90'"
                            />
                        </button>
                        <div
                            v-show="openFaq === index"
                            class="v3-muted px-5 pb-5 text-[16px] leading-relaxed"
                        >
                            {{ faq.answer }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Related articles -->
            <div v-if="relatedArticles.length" class="mx-auto mt-14 flex max-w-5xl flex-col gap-5">
                <h2 class="v3-h2">
                    {{ t('articles.relatedTitle') }}
                </h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <Link
                        v-for="related in relatedArticles"
                        :key="related.url"
                        :href="related.url"
                        class="v3-card card-link flex flex-col gap-2 p-5"
                    >
                        <h3 class="v3-h3">
                            {{ related.title }}
                        </h3>
                        <p class="v3-muted m-0 line-clamp-2 text-[15px]">
                            {{ related.excerpt }}
                        </p>
                    </Link>
                </div>
            </div>

            <!-- Back link bottom -->
            <div class="v3-li-top mx-auto mt-10 max-w-3xl pt-4">
                <Link
                    :href="localizedUrl('articles')"
                    class="v3-link"
                >
                    <PixelIcon name="back" :size="14" />
                    {{ t('articles.backToList') }}
                </Link>
            </div>
        </main>
    </GuestLayout>
</template>

<style scoped>
.lead {
    font-size: 19px;
    line-height: 1.5;
}

.article-image {
    border-radius: 28px;
    border: 1px solid rgb(var(--v3-line));
}

/* The article body comes as HTML from markdown. Typography's "prose" rules
   are low in specificity (:where), so these win. */
.article-body {
    max-width: 68ch;
    color: rgb(var(--v3-text));
    font-size: 17px;
    line-height: 1.65;
}

.article-body > :deep(:first-child) { margin-top: 0; }

.article-body :deep(h2),
.article-body :deep(h3),
.article-body :deep(h4) {
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-weight: 800;
    color: rgb(var(--v3-text));
}

.article-body :deep(h2) {
    margin: 2.4em 0 0.6em;
    font-size: 28px;
    line-height: 1.1;
    letter-spacing: -0.03em;
}

.article-body :deep(h3) {
    margin: 2em 0 0.5em;
    font-size: 21px;
    line-height: 1.2;
    letter-spacing: -0.02em;
}

.article-body :deep(h4) {
    margin: 1.6em 0 0.4em;
    font-size: 18px;
    line-height: 1.25;
}

.article-body :deep(p) { margin: 0 0 1.1em; color: rgb(var(--v3-text)); }

.article-body :deep(strong) { font-weight: 700; color: rgb(var(--v3-text)); }

.article-body :deep(a) {
    color: rgb(var(--v3-text));
    font-weight: 600;
    text-decoration: underline;
    text-decoration-thickness: 1.5px;
    text-underline-offset: 3px;
}

.article-body :deep(ul),
.article-body :deep(ol) { margin: 0 0 1.2em; padding-left: 1.4em; }

.article-body :deep(li) { margin: 0.35em 0; padding-left: 0.2em; color: rgb(var(--v3-text)); }
.article-body :deep(li::marker) { color: rgb(var(--v3-muted)); }

.article-body :deep(blockquote) {
    margin: 1.6em 0;
    padding: 2px 0 2px 18px;
    border-left: 3px solid rgb(var(--v3-text));
    color: rgb(var(--v3-muted));
    font-style: normal;
    quotes: none;
}

.article-body :deep(blockquote p::before),
.article-body :deep(blockquote p::after) { content: none; }

.article-body :deep(hr) {
    margin: 2.4em 0;
    border: 0;
    border-top: 1px solid rgb(var(--v3-line));
}

.article-body :deep(img) {
    max-width: 100%;
    height: auto;
    margin: 1.6em 0;
    border-radius: 20px;
}

.article-body :deep(code) {
    font-size: 0.9em;
    padding: 1px 6px;
    border-radius: 6px;
    background-color: rgb(var(--v3-text) / 0.06);
}

.article-body :deep(code::before),
.article-body :deep(code::after) { content: none; }

.article-body :deep(table) {
    width: 100%;
    margin: 1.6em 0;
    border-collapse: collapse;
    font-size: 15px;
    line-height: 1.45;
    display: block;
    overflow-x: auto;
}

.article-body :deep(th),
.article-body :deep(td) {
    padding: 10px 12px;
    border-bottom: 1px solid rgb(var(--v3-line));
    text-align: left;
    vertical-align: top;
    color: rgb(var(--v3-text));
}

.article-body :deep(th) { font-weight: 700; }

/* A routine row's checkbox: a real input, drawn as the v3 checkbox. */
.check-box {
    position: relative;
    flex: none;
    display: inline-flex;
    width: 28px;
    height: 28px;
}

.check-input {
    appearance: none;
    -webkit-appearance: none;
    margin: 0;
    width: 28px;
    height: 28px;
    border-radius: 9px;
    border: 2px solid rgb(var(--v3-text));
    background-color: transparent;
    background-image: none;
    box-shadow: none;
    cursor: pointer;
}

.check-input:checked {
    background-color: rgb(var(--v3-button));
    border-color: rgb(var(--v3-button));
    background-image: none;
}

.check-input:focus { box-shadow: none; }

.check-mark {
    position: absolute;
    top: 5px;
    left: 5px;
    color: rgb(var(--v3-check));
    pointer-events: none;
}

.faq-question {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    min-height: 56px;
    padding: 14px 20px;
    border: 0;
    background: transparent;
    color: rgb(var(--v3-text));
    font-family: inherit;
    text-align: left;
    cursor: pointer;
}

.card-link {
    color: rgb(var(--v3-text));
    text-decoration: none;
}

.card-link:hover { border-color: rgb(var(--v3-text) / 0.35); }
</style>
