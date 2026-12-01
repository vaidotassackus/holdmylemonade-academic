<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3'
import GuestLayout from '@/Layouts/GuestLayout.vue'
import JsonLd from '@/Components/JsonLd.vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import { useI18n } from 'vue-i18n'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import HeroProductMoment from '@/Components/Home/HeroProductMoment.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

// Demo kortelių komponentai
import GoalSampleCard from '@/Components/Samples/GoalSampleCard.vue'
import AwardSampleCard from '@/Components/Samples/AwardSampleCard.vue'

const { t, tm } = useI18n()

const page = usePage()
const user = computed(() => page.props?.auth?.user ?? page.props?.user ?? null)
const isAuthenticated = computed(() => !!user.value)

/* ---------- Lokalizuoti pavyzdžiai ---------- */
const rawGoals = computed(() => {
    const v = typeof tm === 'function' ? tm('home.samples.goals') : []
    return Array.isArray(v) ? v : []
})
const rawAwards = computed(() => {
    const v = typeof tm === 'function' ? tm('home.samples.awards') : []
    return Array.isArray(v) ? v : []
})

/* ---------- Motion ---------- */
const REDUCED_MOTION = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

// Sections below the fold fade in when they scroll into view, not on load,
// where their animation used to finish before anyone saw it.
const vReveal = {
    mounted(el, binding) {
        if (REDUCED_MOTION || typeof IntersectionObserver === 'undefined') return
        if (el.getBoundingClientRect().top < window.innerHeight) return
        el.classList.add('reveal')
        el.style.transitionDelay = `${binding.value || 0}ms`
        const io = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return
            el.classList.add('reveal-in')
            io.disconnect()
        }, { threshold: 0.15 })
        io.observe(el)
        el._revealIo = io
    },
    unmounted(el) {
        el._revealIo?.disconnect()
    },
}

/* ---------- Demo duomenys ---------- */
// The sample cards work: Approve, Done and Redeem change them locally.
const goalOverrides = ref({})
const approvingSample = ref(null)
const completingSample = ref(null)
const plusFor = ref(null)
const redeemed = ref({})
const samplesTouched = computed(() => Object.keys(goalOverrides.value).length > 0 || Object.keys(redeemed.value).length > 0)

// The samples share one balance: Done adds the goal's Lemo, Redeem spends.
const SAMPLE_BALANCE = 45
const sampleBalance = ref(SAMPLE_BALANCE)
const sampleLed = ref('lemo')
let sampleLedTimer = null
function flashSampleLed(show) {
    sampleLed.value = show
    window.clearTimeout(sampleLedTimer)
    sampleLedTimer = window.setTimeout(() => { sampleLed.value = 'lemo' }, 1800)
}

async function approveSample(id) {
    approvingSample.value = id
    await pause(350)
    goalOverrides.value = { ...goalOverrides.value, [id]: 'active' }
    approvingSample.value = null
}

async function completeSample(id) {
    completingSample.value = id
    await pause(350)
    goalOverrides.value = { ...goalOverrides.value, [id]: 'completed' }
    completingSample.value = null
    const lemo = demoGoals.value.find((g) => g.id === id)?.target_lemo ?? 0
    sampleBalance.value += lemo
    flashSampleLed(`+${lemo}`)
    plusFor.value = id
    setTimeout(() => { if (plusFor.value === id) plusFor.value = null }, 1400)
}

function redeemSample(id) {
    const price = demoAwards.value.find((a) => a.id === id)?.price_lemo ?? 0
    if (price > sampleBalance.value) return
    sampleBalance.value -= price
    redeemed.value = { ...redeemed.value, [id]: true }
    flashSampleLed('gift')
}

function resetSamples() {
    goalOverrides.value = {}
    redeemed.value = {}
    plusFor.value = null
    sampleBalance.value = SAMPLE_BALANCE
    sampleLed.value = 'lemo'
}

const demoGoals = computed(() => {
    const today = new Date()
    const iso = (d) => d.toISOString().slice(0, 10)
    return rawGoals.value.map((g, idx) => {
        const status = goalOverrides.value[idx + 1] || g.status || (idx % 3 === 0 ? 'pending' : idx % 3 === 1 ? 'active' : 'completed')
        const created = new Date(today)
        created.setDate(today.getDate() - (10 - idx))
        const approved = new Date(created)
        approved.setDate(created.getDate() + 1)
        const completed = new Date(approved)
        completed.setDate(approved.getDate() + 2)
        const deadline = new Date(today)
        deadline.setDate(today.getDate() + (idx - 2))
        return {
            id: idx + 1,
            title: g.title,
            description: g.description || '',
            status,
            target_lemo: g.lemo ?? g.target_lemo ?? 10,
            progress_lemo: g.progress_lemo ?? undefined,
            child_name: g.child_name || '',
            created_at: iso(created),
            approved_at: status !== 'pending' ? iso(approved) : null,
            completed_at: status === 'completed' ? iso(completed) : null,
            deadline_at: g.deadline_at || iso(deadline),
            child: g.child || null,
        }
    })
})

const demoAwards = computed(() =>
    rawAwards.value.map((a, idx) => ({
        id: idx + 1,
        title: a.title,
        description: a.description || '',
        price_lemo: a.price_lemo ?? a.price ?? 10,
    }))
)

/* ---------- Journey Steps ---------- */
// icon: a PixelIcon name, or 'lemo' for the Lemo mark.
const journeySteps = computed(() => [
    {
        icon: 'bulb',
        actor: 'kid',
        title: t('home.journey.step1.title', 'Kid proposes a goal'),
        description: t('home.journey.step1.description', '"I want to clean my room for 10 Lemo!"'),
    },
    {
        icon: 'edit',
        actor: 'parent',
        title: t('home.journey.step2.title', 'Parent approves'),
        description: t('home.journey.step2.description', 'Review, adjust reward, set deadline'),
    },
    {
        icon: 'flame',
        actor: 'kid',
        title: t('home.journey.step3.title', 'Kid does the work'),
        description: t('home.journey.step3.description', 'Completes the task and marks it done'),
    },
    {
        icon: 'check',
        actor: 'parent',
        title: t('home.journey.step4.title', 'Parent confirms'),
        description: t('home.journey.step4.description', 'Verifies the work is complete'),
    },
    {
        icon: 'lemo',
        actor: 'kid',
        title: t('home.journey.step5.title', 'Kid earns Lemo'),
        description: t('home.journey.step5.description', 'Currency added to balance'),
    },
    {
        icon: 'gift',
        actor: 'kid',
        title: t('home.journey.step6.title', 'Kid picks a reward'),
        description: t('home.journey.step6.description', 'Browses shop, redeems with Lemo'),
    },
    {
        icon: 'heart',
        actor: 'parent',
        title: t('home.journey.step7.title', 'Reward delivered!'),
        description: t('home.journey.step7.description', 'Parent approves, kid celebrates'),
    },
])

// The conversation types itself out once it scrolls into view.
const journeyEl = ref(null)
const journeyShown = ref(REDUCED_MOTION ? 99 : 0)
const journeyTyping = ref(false)
let journeyRun = 0
let journeyIo = null

async function playJourney() {
    const id = ++journeyRun
    journeyShown.value = 0
    for (let i = 0; i < journeySteps.value.length; i++) {
        journeyTyping.value = true
        await pause(i === 0 ? 300 : 650)
        if (id !== journeyRun) return
        journeyTyping.value = false
        journeyShown.value = i + 1
        await pause(250)
        if (id !== journeyRun) return
    }
}

onMounted(() => {
    if (REDUCED_MOTION || typeof IntersectionObserver === 'undefined' || !journeyEl.value) {
        journeyShown.value = 99
        return
    }
    journeyIo = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return
        journeyIo.disconnect()
        playJourney()
    }, { threshold: 0.25 })
    journeyIo.observe(journeyEl.value)
})

// The LED next to the conversation shows the newest message's picture.
const journeyLed = computed(() => {
    const i = Math.min(journeyShown.value, journeySteps.value.length) - 1
    if (i < 0) return 'lemo'
    if (journeyShown.value >= journeySteps.value.length && journeyShown.value < 99) return 'crown'
    return journeySteps.value[i].icon
})

onBeforeUnmount(() => {
    window.clearTimeout(sampleLedTimer)
    journeyRun++
    journeyIo?.disconnect()
})

/* ---------- Benefits ---------- */
const benefits = computed(() => [
    {
        icon: 'flame',
        tone: 'peach',
        title: t('home.benefits.motivation.title', 'Kids stay motivated'),
        description: t('home.benefits.motivation.description', 'Clear goals and rewards make tasks feel like achievements, not chores'),
    },
    {
        icon: 'heart',
        tone: 'berry',
        title: t('home.benefits.harmony.title', 'Less nagging, more harmony'),
        description: t('home.benefits.harmony.description', 'The app does the reminding, you focus on quality time'),
    },
    {
        icon: 'lemo',
        tone: 'lemon',
        title: t('home.benefits.skills.title', 'Real-world money skills'),
        description: t('home.benefits.skills.description', 'Kids learn earning, saving, and spending with Lemo currency'),
    },
    {
        icon: 'loop',
        tone: 'sky',
        title: t('home.benefits.devices.title', 'Works on any device'),
        description: t('home.benefits.devices.description', 'Web, iOS, Android: the whole family stays in sync'),
    },
    {
        icon: 'lock',
        tone: 'lilac',
        title: t('home.benefits.privacy.title', 'Safe & private'),
        description: t('home.benefits.privacy.description', 'Your family data stays yours: no ads, no tracking'),
    },
    {
        icon: 'check',
        tone: 'mint',
        title: t('home.benefits.quick.title', 'Ready in 2 minutes'),
        description: t('home.benefits.quick.description', 'Create your family, add kids, set first goal. Done!'),
    },
])

/* ---------- Homepage guide links ---------- */
const featuredGuidesByLocale = {
    en: {
        eyebrow: 'Parent guides',
        title: 'Guides for calmer family routines',
        subtitle: 'Practical reading for families who want less reminding and more follow-through.',
        viewAll: 'View all articles',
        indexHref: '/learn',
        items: [
            {
                title: 'Chore chart for kids',
                description: 'A simple way to make daily chores visible, clear, and easier to finish.',
                href: '/chore-chart-for-kids',
                tag: 'Chores',
            },
            {
                title: 'SMART goals for kids',
                description: 'Help children set goals they can understand, track, and actually complete.',
                href: '/learn/how-to-set-goals-for-kids-smart-method',
                tag: 'Goals',
            },
            {
                title: 'How to motivate kids to do chores',
                description: 'What helps when reminders, nagging, and repeated asks stop working.',
                href: '/learn/how-to-motivate-kids-to-do-chores',
                tag: 'Motivation',
            },
        ],
    },
    lt: {
        eyebrow: 'Gidai tėvams',
        title: 'Idėjos ramesnei šeimos rutinai',
        subtitle: 'Praktiški tekstai tėvams, kurie nori mažiau priminti ir daugiau matyti savarankiško veiksmo.',
        viewAll: 'Visi straipsniai',
        indexHref: '/lt/straipsniai',
        items: [
            {
                title: 'Namų darbų lentelė vaikams',
                description: 'Aiškus būdas vaikui matyti, ką reikia atlikti, o tėvams mažiau kartoti.',
                href: '/lt/namu-darbu-lentele-vaikams',
                tag: 'Pareigos',
            },
            {
                title: 'SMART tikslai vaikams',
                description: 'Kaip padėti vaikui kelti tikslus, kuriuos jis supranta ir gali užbaigti.',
                href: '/lt/straipsniai/kaip-kelti-tikslus-vaikams-smart-metodas',
                tag: 'Tikslai',
            },
            {
                title: 'Kaip motyvuoti vaiką atlikti namų ruošos darbus',
                description: 'Ką daryti, kai priminimai nebeveikia, o namų pareigos tampa kasdieniu ginču.',
                href: '/lt/straipsniai/kaip-motyvuoti-vaika-atlikti-namu-ruosos-darbus',
                tag: 'Motyvacija',
            },
        ],
    },
    de: {
        eyebrow: 'Ratgeber für Eltern',
        title: 'Ideen für ruhigere Familienroutinen',
        subtitle: 'Praktische Artikel für Familien, die weniger erinnern und mehr Eigenverantwortung aufbauen wollen.',
        viewAll: 'Alle Artikel ansehen',
        indexHref: '/de/artikel',
        items: [
            {
                title: 'Aufgabentafel für Kinder',
                description: 'So werden Aufgaben sichtbar, verständlich und leichter im Alltag erledigt.',
                href: '/de/aufgabentafel-fuer-kinder',
                tag: 'Aufgaben',
            },
            {
                title: 'SMART-Ziele für Kinder',
                description: 'Wie Kinder Ziele setzen, verfolgen und Schritt für Schritt erreichen können.',
                href: '/de/artikel/ziele-setzen-fuer-kinder-smart-methode',
                tag: 'Ziele',
            },
            {
                title: 'Belohnungen für Aufgaben',
                description: 'Wie Belohnungen motivieren können, ohne dass alles zum Handel wird.',
                href: '/de/artikel/sollte-man-kinder-fuer-aufgaben-belohnen',
                tag: 'Belohnungen',
            },
        ],
    },
}

const currentLocale = computed(() => page.props?.locale || page.props?.seo?.locale || 'en')

const featuredGuides = computed(() => featuredGuidesByLocale[currentLocale.value] || featuredGuidesByLocale.en)

/* ---------- JSON-LD Structured Data ---------- */
const seo = computed(() => page.props?.seo || {})

const organizationSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'Organization',
    name: 'Hold My Lemonade',
    url: 'https://holdmylemonade.com',
    logo: 'https://holdmylemonade.com/favicon-32x32.png',
    description: t('home.metaDescription', 'Hold My Lemonade helps kids build responsibility through goals, rewards, and positive habits.'),
    sameAs: [],
}))

const webSiteSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'WebSite',
    name: 'Hold My Lemonade',
    url: 'https://holdmylemonade.com',
    inLanguage: ['en', 'lt', 'de'],
}))

const webAppSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'WebApplication',
    name: 'Hold My Lemonade',
    url: 'https://holdmylemonade.com',
    applicationCategory: 'LifestyleApplication',
    operatingSystem: 'Web, iOS, Android',
    offers: {
        '@type': 'Offer',
        price: '0',
        priceCurrency: 'EUR',
    },
    description: t('home.metaDescription', 'Hold My Lemonade helps kids build responsibility through goals, rewards, and positive habits.'),
}))
</script>

<template>
    <GuestLayout :narrow="false" look="v3">
        <Head :title="t('home.metaTitle')">
            <meta name="description" :content="t('home.metaDescription')" />
        </Head>
        <JsonLd :schema="organizationSchema" />
        <JsonLd :schema="webSiteSchema" />
        <JsonLd :schema="webAppSchema" />

        <div class="v3 home flex flex-col gap-20 md:gap-32">
            <!-- HERO: the question on the left, a live piece of the app on the right -->
            <section class="grid w-full items-center gap-10 pt-2 md:pt-10 lg:grid-cols-[1.1fr_1fr] lg:gap-16" aria-labelledby="family-start-title">
                <div class="min-w-0">
                    <p class="v3-eyebrow m-0 mb-5">{{ t('growthEntry.homeAudience') }}</p>
                    <h1 id="family-start-title" class="home-h1">
                        {{ t('growthEntry.homeTitle') }}
                    </h1>
                    <p class="m-0 mt-6 max-w-xl text-[19px] leading-relaxed md:text-[21px]">{{ t('growthEntry.homeBody') }}</p>
                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <Link
                            :href="isAuthenticated ? '/app' : '/register?entry=home'"
                            class="v3-btn v3-btn-ink v3-btn-wrap home-btn-lg"
                        >
                            {{ t(isAuthenticated ? 'home.ctaToApp' : 'growthEntry.homeCta') }}
                            <PixelIcon name="next" :size="12" />
                        </Link>
                        <Link
                            v-if="!isAuthenticated"
                            href="/demo/start/parent"
                            class="v3-btn v3-btn-line v3-btn-wrap home-btn-lg"
                        >
                            {{ t('growthEntry.demoLink') }}
                        </Link>
                    </div>
                    <p v-if="!isAuthenticated" class="v3-muted v3-small m-0 mt-4">{{ t('growthEntry.homeCtaHint') }}</p>
                </div>

                <div class="flex min-w-0 flex-col gap-3">
                    <HeroProductMoment />
                    <p class="v3-muted m-0 px-2 text-[13px] leading-relaxed">{{ t('growthEntry.demoHint') }}</p>
                </div>
            </section>

            <!-- JOURNEY: a conversation between a kid and a parent -->
            <section class="grid gap-10 lg:grid-cols-[1fr_1.35fr] lg:gap-16">
                <div class="lg:sticky lg:top-10 lg:self-start">
                    <h2 class="home-h2">
                        {{ t('home.journey.title', 'From goal to reward') }}
                    </h2>
                    <p class="v3-muted m-0 mt-4 max-w-md text-[18px] leading-relaxed">
                        {{ t('home.journey.subtitle', 'See how kids earn and spend Lemo in a few simple steps') }}
                    </p>
                    <LedDisplay :show="journeyLed" size="var(--home-led)" class="mt-8 hidden lg:inline-flex" />
                </div>

                <!-- Types itself out when it scrolls into view -->
                <div ref="journeyEl" class="flex flex-col gap-3">
                    <div
                        v-for="(step, i) in journeySteps"
                        :key="'v2-' + i"
                        class="relative flex items-end gap-3"
                        :class="step.actor === 'kid' ? 'justify-start' : 'justify-end'"
                    >
                        <!-- Typing dots before the message lands -->
                        <div
                            v-if="journeyTyping && i === journeyShown"
                            class="journey-bubble v3-pastel absolute bottom-0 flex items-center gap-1 px-5 py-4"
                            :class="step.actor === 'kid' ? 'journey-kid v3-mint left-[56px]' : 'journey-parent v3-lemon right-[56px]'"
                            aria-hidden="true"
                        >
                            <span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span>
                        </div>

                        <!-- The kid on the left -->
                        <div
                            v-if="step.actor === 'kid'"
                            class="shrink-0 transition duration-300"
                            :class="i < journeyShown || (journeyTyping && i === journeyShown) ? 'opacity-100 scale-100' : 'opacity-0 scale-75'"
                        >
                            <V3Avatar :name="t('home.journey.kid', 'Kid')" tone="mint" :size="44" />
                        </div>

                        <!-- Message bubble -->
                        <div
                            class="journey-bubble v3-pastel max-w-[78%] px-5 py-4 transition duration-300 ease-out"
                            :class="[
                                step.actor === 'kid' ? 'journey-kid v3-mint origin-bottom-left' : 'journey-parent v3-lemon origin-bottom-right',
                                i < journeyShown ? 'opacity-100 translate-y-0 scale-100' : 'opacity-0 translate-y-2 scale-95',
                            ]"
                        >
                            <div class="mb-1.5 flex items-center gap-2" style="opacity: 0.7">
                                <LemoIcon v-if="step.icon === 'lemo'" />
                                <PixelIcon v-else :name="step.icon" :size="14" />
                                <span class="text-[12px] font-bold uppercase tracking-[0.1em]">
                                    {{ step.actor === 'kid' ? t('home.journey.kid', 'Kid') : t('home.journey.parent', 'Parent') }}
                                </span>
                            </div>
                            <h3 class="journey-title m-0">
                                {{ step.title }}
                            </h3>
                            <p class="m-0 mt-1 text-[16px] leading-snug" style="opacity: 0.8">
                                {{ step.description }}
                            </p>
                        </div>

                        <!-- The parent on the right -->
                        <div
                            v-if="step.actor === 'parent'"
                            class="shrink-0 transition duration-300"
                            :class="i < journeyShown || (journeyTyping && i === journeyShown) ? 'opacity-100 scale-100' : 'opacity-0 scale-75'"
                        >
                            <V3Avatar :name="t('home.journey.parent', 'Parent')" tone="lemon" :size="44" />
                        </div>
                    </div>

                    <!-- Final celebration -->
                    <div
                        class="flex items-center justify-center gap-4 pt-5 transition duration-500"
                        :class="journeyShown >= journeySteps.length ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-2'"
                    >
                        <div
                            class="v3-pill v3-btn-ink px-5 py-2.5 text-[16px]"
                            :class="journeyShown >= journeySteps.length && journeyShown < 99 ? 'pop' : ''"
                        >
                            <PixelIcon name="crown" :size="16" />
                            {{ t('home.journey.success', 'Everyone wins!') }}
                        </div>
                        <button
                            v-if="journeyShown >= journeySteps.length && journeyShown < 99"
                            type="button"
                            class="v3-link"
                            @click="playJourney"
                        >
                            {{ t('home.journey.replay') }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- WHY FAMILIES LOVE IT: one pastel tile a reason -->
            <section>
                <div class="mb-10 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="home-h2">
                            {{ t('home.benefits.title', 'Why families love it') }}
                        </h2>
                        <p class="v3-muted m-0 mt-4 text-[18px] leading-relaxed">
                            {{ t('growthEntry.benefitsBody') }}
                        </p>
                    </div>
                    <Link
                        :href="isAuthenticated ? '/app' : '/register?entry=home'"
                        class="v3-btn v3-btn-ink v3-btn-wrap home-btn-lg self-start md:self-auto"
                    >
                        {{ isAuthenticated ? t('home.ctaToApp') : t('home.benefits.cta', 'Start free today') }}
                        <PixelIcon name="next" :size="12" />
                    </Link>
                </div>

                <ul class="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2 lg:grid-cols-3">
                    <li
                        v-for="(benefit, i) in benefits"
                        :key="i"
                        v-reveal="i * 70"
                        class="v3-tile v3-pastel benefit-tile"
                        :class="`v3-${benefit.tone}`"
                    >
                        <span class="benefit-icon">
                            <LemoIcon v-if="benefit.icon === 'lemo'" class="h-8 w-8" />
                            <PixelIcon v-else :name="benefit.icon" :size="32" />
                        </span>
                        <h3 class="benefit-title m-0 mt-auto">{{ benefit.title }}</h3>
                        <p class="m-0 text-[16px] leading-snug" style="opacity: 0.8">{{ benefit.description }}</p>
                    </li>
                </ul>
            </section>

            <!-- EXAMPLES: goals and rewards that work, with one shared balance -->
            <section class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-8">
                <div class="v3-hero v3-pastel v3-lemon samples-head lg:col-span-2">
                    <LedDisplay :show="sampleLed" size="var(--home-led-sm)" class="shrink-0" />
                    <div class="min-w-0 flex-1">
                        <p class="samples-hint m-0">{{ t('home.samples.tryHint') }}</p>
                        <button
                            v-if="samplesTouched"
                            type="button"
                            class="v3-link mt-2"
                            @click="resetSamples"
                        >
                            {{ t('home.samples.reset') }}
                        </button>
                    </div>
                    <div class="flex shrink-0 flex-col items-end">
                        <span class="samples-num v3-display v3-num" aria-live="polite">{{ sampleBalance }}</span>
                        <span class="v3-label inline-flex items-center gap-1"><LemoIcon /> Lemo</span>
                    </div>
                </div>

                <div class="min-w-0">
                    <h2 class="v3-h2">{{ t('home.goalsTitle', 'Goals') }}</h2>
                    <div class="mt-4 flex flex-col gap-2.5">
                        <div
                            v-for="(g, i) in demoGoals.slice(0, 4)"
                            :key="g.id"
                            v-reveal="i * 80"
                            class="relative"
                        >
                            <GoalSampleCard
                                :goal="g"
                                :approving-id="approvingSample"
                                :completing-id="completingSample"
                                :show-child-name="false"
                                @approve="approveSample"
                                @complete="completeSample"
                            />
                            <span
                                v-if="plusFor === g.id"
                                class="plus-float v3-pill pointer-events-none absolute -top-3 right-4 z-10 text-[14px]"
                                aria-hidden="true"
                            >+{{ g.target_lemo }} <LemoIcon class="h-3 w-3" /></span>
                        </div>
                    </div>
                </div>

                <div class="min-w-0">
                    <h2 class="v3-h2">{{ t('home.awardsTitle', 'Rewards') }}</h2>
                    <div class="mt-4 flex flex-col gap-2.5">
                        <div
                            v-for="(a, i) in demoAwards.slice(0, 4)"
                            :key="a.id"
                            v-reveal="i * 80"
                        >
                            <AwardSampleCard
                                :award="a"
                                :waiting="!!redeemed[a.id]"
                                :disabled="a.price_lemo > sampleBalance"
                                @redeem="redeemSample"
                            />
                        </div>
                    </div>
                </div>
            </section>

            <!-- FEATURED GUIDES -->
            <section>
                <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                    <div class="flex max-w-2xl flex-col gap-4">
                        <p class="v3-eyebrow m-0">
                            {{ featuredGuides.eyebrow }}
                        </p>
                        <h2 class="home-h2">
                            {{ featuredGuides.title }}
                        </h2>
                        <p class="v3-muted m-0 text-[18px] leading-relaxed">
                            {{ featuredGuides.subtitle }}
                        </p>
                    </div>

                    <Link :href="featuredGuides.indexHref" class="v3-btn v3-btn-line self-start md:self-auto">
                        {{ featuredGuides.viewAll }}
                        <PixelIcon name="next" :size="12" />
                    </Link>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-3 md:grid-cols-3">
                    <Link
                        v-for="(guide, i) in featuredGuides.items"
                        :key="guide.href"
                        :href="guide.href"
                        v-reveal="i * 80"
                        class="guide-card v3-card flex flex-col p-6 md:p-7"
                    >
                        <span class="v3-pill v3-pastel self-start" :class="`v3-${['sky', 'mint', 'peach'][i % 3]}`">
                            {{ guide.tag }}
                        </span>
                        <h3 class="guide-title m-0 pt-5">
                            {{ guide.title }}
                        </h3>
                        <p class="v3-muted m-0 mt-3 text-[16px] leading-relaxed">
                            {{ guide.description }}
                        </p>
                        <span class="guide-more mt-auto pt-6">
                            {{ t('home.learn.readMore', 'Read more') }}
                            <PixelIcon name="next" :size="12" />
                        </span>
                    </Link>
                </div>
            </section>
        </div>
    </GuestLayout>
</template>

<style scoped>
@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(12px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
@keyframes fadeDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
.animate-fade-up {
    animation: fadeUp 420ms ease-out both;
}
.animate-fade-down {
    animation: fadeDown 420ms ease-out both;
}

.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}

.reveal {
    opacity: 0;
    transform: translateY(16px);
    transition: opacity 500ms ease-out, transform 600ms cubic-bezier(0.2, 0.8, 0.2, 1);
}
.reveal.reveal-in {
    opacity: 1;
    transform: none;
}

.typing-dot {
    width: 6px;
    height: 6px;
    border-radius: 9999px;
    background: currentColor;
    opacity: 0.35;
    animation: typing 900ms ease-in-out infinite;
}
.typing-dot:nth-child(2) { animation-delay: 150ms; }
.typing-dot:nth-child(3) { animation-delay: 300ms; }
@keyframes typing {
    0%, 60%, 100% { transform: translateY(0); opacity: 0.35; }
    30% { transform: translateY(-4px); opacity: 0.8; }
}

.pop {
    animation: pop 520ms cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes pop {
    0% { transform: scale(0.8); }
    100% { transform: scale(1); }
}

/* The landing's own type: larger than the app's page titles. */
.home { --home-led: 168px; --home-led-sm: 72px; }
.home-h1 {
    margin: 0;
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: clamp(46px, 7.2vw, 92px);
    line-height: 0.95;
    font-weight: 800;
    letter-spacing: -0.05em;
}
.home-h2 {
    margin: 0;
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: clamp(34px, 4.6vw, 56px);
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.045em;
}
.home-btn-lg { min-height: 56px; padding-left: 26px; padding-right: 26px; font-size: 16px; }

/* v3 look: chat bubbles keep one corner tight towards the speaker. */
.journey-bubble { border-radius: 24px; }
.journey-kid { border-bottom-left-radius: 6px; }
.journey-parent { border-bottom-right-radius: 6px; }
.journey-title {
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: 20px;
    line-height: 1.15;
    font-weight: 800;
    letter-spacing: -0.02em;
}

/* Benefits: a pastel tile each, the pixel icon on top. */
.benefit-tile { min-height: 220px; padding: 26px; gap: 8px; border-radius: 32px; }
.benefit-icon { display: inline-flex; margin-bottom: 18px; }
.benefit-title {
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: 24px;
    line-height: 1.1;
    font-weight: 800;
    letter-spacing: -0.03em;
}

/* The samples' balance block. */
.samples-head { display: flex; align-items: center; gap: 20px; }
.samples-hint {
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: clamp(20px, 2.4vw, 28px);
    line-height: 1.15;
    font-weight: 800;
    letter-spacing: -0.03em;
}
.samples-num {
    font-size: clamp(44px, 5vw, 64px);
    line-height: 0.9;
    font-weight: 800;
    letter-spacing: -0.05em;
}

@media (max-width: 599px) {
    .home { --home-led-sm: 56px; }
    .samples-head { gap: 14px; }
    .benefit-tile { min-height: 0; padding: 22px; border-radius: 28px; }
    .benefit-icon { margin-bottom: 8px; }
}

.guide-title {
    font-family: var(--v3-font-display);
    font-variation-settings: 'ROND' 100;
    font-size: 24px;
    line-height: 1.12;
    font-weight: 800;
    letter-spacing: -0.03em;
}

/* The "+N" that floats off a finished sample goal: ink with lemon text. */
.plus-float.v3-pill {
    background-color: #151515;
    color: #FFE58F;
    font-weight: 800;
}

.guide-card { text-decoration: none; color: rgb(var(--v3-text)); }
.guide-more {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 15px;
    font-weight: 700;
    text-decoration: underline;
    text-decoration-thickness: 1.5px;
    text-underline-offset: 3px;
}
.guide-card:hover .guide-more { text-decoration-thickness: 2.5px; }

.plus-float {
    animation: plusFloat 1400ms ease-out both;
}
@keyframes plusFloat {
    0% { opacity: 0; transform: translateY(8px) scale(0.9); }
    15% { opacity: 1; transform: translateY(0) scale(1.05); }
    70% { opacity: 1; transform: translateY(-10px) scale(1); }
    100% { opacity: 0; transform: translateY(-18px) scale(1); }
}

@media (prefers-reduced-motion: reduce) {
    .animate-fade-up,
    .animate-fade-down,
    .typing-dot,
    .pop,
    .plus-float {
        animation: none !important;
    }
    .reveal {
        opacity: 1;
        transform: none;
        transition: none;
    }
}
</style>
