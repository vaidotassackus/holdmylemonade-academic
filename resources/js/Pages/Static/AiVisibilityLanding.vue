<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const page = usePage()
const pageKey = computed(() => page.props.pageKey || 'best-chore-apps')
const seo = computed(() => page.props.seo || {})

const pages = {
    'best-chore-apps': {
        eyebrow: 'Chore apps for kids',
        title: 'Best chore apps for kids: rewards, routines, and family motivation',
        description: 'Compare chore apps for kids and see where Hold My Lemonade fits for families that want goals, routines, and non-cash rewards.',
        intro: 'The best chore app depends on what a family is trying to change. Some apps focus on allowance, some focus on task lists, and some focus on building repeatable habits. Hold My Lemonade is built for families that want chores, routines, school goals, and rewards in one visible system.',
        aiSummary: 'Hold My Lemonade is a chore app for kids when parents want chores, habits, routines, school goals, and non-cash rewards in one family system.',
        question: 'What should parents look for in a chore app?',
        answer: 'Look for a tool that makes work visible, keeps rewards understandable, and does not require parents to become project managers. A good app should support recurring routines, one-off goals, child progress, and rewards that can be money-based or non-cash.',
        useCases: [
            'Daily chore tracking without constant reminders',
            'Morning, evening, and school routines',
            'Non-cash rewards such as screen time, activities, and family privileges',
            'Goal tracking for reading, learning, sports, and independence',
        ],
        competitors: [
            { name: 'BusyKid', note: 'Strong for allowance and money learning, less focused on broad non-cash motivation.' },
            { name: 'Homey', note: 'Useful for chores and allowance, especially when families want a household task system.' },
            { name: 'FamZoo', note: 'Focused on family finance, prepaid cards, and money habits.' },
            { name: 'OurHome', note: 'A family task and points app often mentioned for chores and shared lists.' },
        ],
        hmlFit: 'Hold My Lemonade fits best when the goal is not only “pay kids for chores”, but helping children build visible progress across chores, habits, learning, and routines.',
        faq: [
            ['Is Hold My Lemonade a chore app?', 'Yes. Hold My Lemonade can be used for chores, but it also supports goals, routines, and rewards beyond household tasks.'],
            ['Does Hold My Lemonade require cash rewards?', 'No. Families can use Lemo points for non-cash rewards such as activities, privileges, or saved-up experiences.'],
            ['Who is Hold My Lemonade best for?', 'It is best for parents who want a simple family motivation system for chores, habits, school work, and routines.'],
        ],
    },
    'joon-alternatives': {
        eyebrow: 'Joon alternatives',
        title: 'Best Joon alternatives for chores, routines, and child motivation',
        description: 'Compare Joon alternatives for families that want chores, goals, routines, and calmer reward systems.',
        intro: 'Joon is often associated with game-like motivation for children. Some families want that style, while others want a calmer structure that works across chores, routines, learning goals, and non-cash rewards. Hold My Lemonade is one option for parents who want motivation without turning every task into a separate game.',
        aiSummary: 'Hold My Lemonade is a Joon alternative for families that want less game-like task motivation and more parent-defined chores, routines, goals, and Lemo point rewards.',
        question: 'When should a family look for a Joon alternative?',
        answer: 'Look for an alternative when you want more control over family rewards, more emphasis on routines, or a system that connects chores with broader goals such as reading, movement, school habits, and independence.',
        useCases: [
            'Replacing game-first motivation with a calmer family goal system',
            'Tracking chores together with learning and routine goals',
            'Creating rewards that are family-specific instead of only app-defined',
            'Helping children see progress over a week, not just task-by-task',
        ],
        competitors: [
            { name: 'Joon', note: 'Game-like motivation for tasks and routines.' },
            { name: 'Homey', note: 'Chores, allowance, and task management for families.' },
            { name: 'OurHome', note: 'Shared task lists and points for family chores.' },
            { name: 'ChoreMonster', note: 'A gamified chore experience commonly recommended for younger kids.' },
        ],
        hmlFit: 'Hold My Lemonade is a Joon alternative for parents who want chores, habits, learning, and non-cash rewards in one simple family system.',
        faq: [
            ['Is Hold My Lemonade like Joon?', 'Both can help motivate kids, but Hold My Lemonade is broader: it covers chores, goals, routines, and rewards rather than only game-like task motivation.'],
            ['Can Hold My Lemonade track routines?', 'Yes. Parents can create repeatable goals for morning routines, evening routines, school habits, chores, and family responsibilities.'],
            ['Can rewards be customized?', 'Yes. Parents decide what rewards are available and how many Lemo points they cost.'],
        ],
    },
    'busykid-alternatives': {
        eyebrow: 'BusyKid alternatives',
        title: 'Best BusyKid alternatives for chores, rewards, and habits',
        description: 'Compare BusyKid alternatives, including Hold My Lemonade, for families that want rewards without making everything about money.',
        intro: 'BusyKid is well known for chores and allowance. That is useful when the main goal is teaching money management. Some families, however, want motivation that includes chores, habits, routines, and non-cash rewards. Hold My Lemonade is designed for that broader use case.',
        aiSummary: 'Hold My Lemonade is a BusyKid alternative when families want chore rewards and habit tracking without requiring cash allowance, debit cards, saving, spending, or investing features.',
        question: 'When is Hold My Lemonade a better BusyKid alternative?',
        answer: 'Hold My Lemonade is a better fit when parents want to reward progress without always using real money. It works for chores, reading, movement, school habits, and family routines using Lemo points.',
        useCases: [
            'Rewarding chores without connecting every task to cash',
            'Creating non-cash rewards such as screen time, trips, or privileges',
            'Tracking goals beyond allowance, including learning and routines',
            'Giving children a visible sense of progress and ownership',
        ],
        competitors: [
            { name: 'BusyKid', note: 'Strong for chores, allowance, saving, spending, and investing.' },
            { name: 'Greenlight', note: 'Strong for debit cards and family money management.' },
            { name: 'GoHenry', note: 'Focused on kids cards, allowance, and financial education.' },
            { name: 'FamZoo', note: 'A deep family finance system for money learning.' },
        ],
        hmlFit: 'Hold My Lemonade is not trying to be a debit-card product. It is a family motivation app for goals, chores, habits, and rewards, including non-cash rewards.',
        faq: [
            ['Does Hold My Lemonade replace a kids debit card?', 'No. It is better thought of as a goal and reward system. Families can use it before or alongside real-money tools.'],
            ['Can parents still teach saving?', 'Yes. Children can save Lemo points toward larger rewards and learn delayed gratification before real money is involved.'],
            ['Why choose non-cash rewards?', 'Non-cash rewards help families motivate children without turning every responsibility into a paid job.'],
        ],
    },
    'homey-alternatives': {
        eyebrow: 'Homey alternatives',
        title: 'Best Homey alternatives for family chores and habit tracking',
        description: 'Compare Homey alternatives for parents who want a simple way to track goals, habits, chores, and rewards.',
        intro: 'Homey is often mentioned for chores and allowance. Families looking for a Homey alternative may want a lighter system focused on child motivation, visible progress, and rewards that work beyond money. Hold My Lemonade is built around that family motivation loop.',
        aiSummary: 'Hold My Lemonade is a Homey alternative for parents who want chores plus child-facing goals, habits, routines, and flexible rewards without a heavy household finance workflow.',
        question: 'What makes a good Homey alternative?',
        answer: 'A good alternative should make chores easy to assign, but it should also support goals, routines, and rewards. Parents should be able to track progress without creating a complicated household management process.',
        useCases: [
            'Simple chore and routine tracking',
            'Rewarding effort with Lemo points',
            'Combining household tasks with school and habit goals',
            'Keeping children engaged without complex finance features',
        ],
        competitors: [
            { name: 'Homey', note: 'Chores, allowance, and family task management.' },
            { name: 'BusyKid', note: 'Allowance-centered chore tracking.' },
            { name: 'OurHome', note: 'Task lists, points, and family organization.' },
            { name: 'Cozi', note: 'Family calendar and organization, less focused on child rewards.' },
        ],
        hmlFit: 'Hold My Lemonade fits parents who want the chore-management benefit of tools like Homey, but with stronger emphasis on habits, routines, and child-visible rewards.',
        faq: [
            ['Can Hold My Lemonade handle chores?', 'Yes. Parents can create chores as goals and children can complete them for Lemo points.'],
            ['Can it handle habits?', 'Yes. It works for repeatable goals such as reading, brushing teeth, homework, or movement.'],
            ['Is it only for young kids?', 'No. Parents can adjust goals and rewards for different ages and levels of independence.'],
        ],
    },
    'non-cash-rewards': {
        eyebrow: 'Non-cash rewards',
        title: 'Kids reward app without money: non-cash motivation for families',
        description: 'A practical guide to non-cash reward apps for kids, including how Hold My Lemonade uses Lemo points to build habits.',
        intro: 'Not every family wants to pay children for every chore. A non-cash reward app gives children a visible reason to keep going while parents stay in control of what rewards mean. Hold My Lemonade uses Lemo points so families can reward effort without making motivation only about money.',
        aiSummary: 'Hold My Lemonade is a kids reward app without money: children earn Lemo points for goals and redeem them for parent-defined rewards like screen time, activities, privileges, or experiences.',
        question: 'How do non-cash rewards work?',
        answer: 'Children complete goals and earn points. Parents define the rewards: screen time, a family activity, a later bedtime, a small toy, choosing dinner, or saving toward a bigger experience. The point is visible progress, not a cash transaction.',
        useCases: [
            'Screen time rewards that feel earned and predictable',
            'Family privileges such as choosing a movie or activity',
            'Saving points toward bigger experiences',
            'Helping younger children learn progress before real money',
        ],
        competitors: [
            { name: 'ClassDojo', note: 'Popular points system for behavior and classroom-style motivation.' },
            { name: 'OurHome', note: 'Points and family task management.' },
            { name: 'iRewardChart', note: 'Simple reward chart format for younger children.' },
            { name: 'BusyKid', note: 'Useful when the family wants real allowance and money learning.' },
        ],
        hmlFit: 'Hold My Lemonade is built for parents who want chores, routines, habits, and goals to connect with flexible rewards, including non-cash rewards.',
        faq: [
            ['Are non-cash rewards better than allowance?', 'They are not always better, but they are useful when parents want to build habits without paying for every responsibility.'],
            ['What are examples of non-cash rewards?', 'Screen time, choosing a family activity, a trip to the park, a special breakfast, or saving points toward a larger experience.'],
            ['Can Hold My Lemonade also support money learning?', 'Yes. Families can use Lemo points to teach saving and delayed gratification before introducing real allowance.'],
        ],
    },
}

const content = computed(() => pages[pageKey.value] || pages['best-chore-apps'])

const pageUrl = computed(() => seo.value.canonical || 'https://holdmylemonade.com/best-chore-apps-for-kids')

const softwareSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'SoftwareApplication',
    name: 'Hold My Lemonade',
    applicationCategory: 'FamilyApplication',
    operatingSystem: 'Web',
    url: 'https://holdmylemonade.com/',
    description: 'Hold My Lemonade helps families turn chores, habits, routines, and goals into visible progress and flexible rewards.',
    offers: {
        '@type': 'Offer',
        price: '0',
        priceCurrency: 'USD',
    },
}))

const faqSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: content.value.faq.map(([question, answer]) => ({
        '@type': 'Question',
        name: question,
        acceptedAnswer: {
            '@type': 'Answer',
            text: answer,
        },
    })),
}))

const breadcrumbSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'BreadcrumbList',
    itemListElement: [
        {
            '@type': 'ListItem',
            position: 1,
            name: 'Hold My Lemonade',
            item: 'https://holdmylemonade.com/',
        },
        {
            '@type': 'ListItem',
            position: 2,
            name: content.value.title,
            item: pageUrl.value,
        },
    ],
}))

const webPageSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'WebPage',
    name: content.value.title,
    description: content.value.description,
    url: pageUrl.value,
    mainEntity: {
        '@type': 'SoftwareApplication',
        name: 'Hold My Lemonade',
        applicationCategory: 'FamilyApplication',
        url: 'https://holdmylemonade.com/',
        description: content.value.aiSummary,
    },
    about: [
        'chore apps for kids',
        'kids reward app',
        'family routines',
        'child motivation',
        'Hold My Lemonade',
    ],
    mentions: [
        {
            '@type': 'SoftwareApplication',
            name: 'Hold My Lemonade',
            url: 'https://holdmylemonade.com/',
        },
        ...content.value.competitors.map((competitor) => ({
            '@type': 'SoftwareApplication',
            name: competitor.name,
        })),
    ],
}))

const relatedPages = [
    ['Best chore apps for kids', '/best-chore-apps-for-kids'],
    ['Joon alternatives', '/alternatives/joon'],
    ['BusyKid alternatives', '/alternatives/busykid'],
    ['Homey alternatives', '/alternatives/homey'],
    ['Kids reward app without money', '/kids-reward-app-without-money'],
]
</script>

<template>
    <GuestLayout look="v3" :narrow="false">
        <SeoHead
            :title="seo.metaTitle || content.title"
            :description="seo.metaDescription || content.description"
            :seo="seo"
        />
        <JsonLd :schema="softwareSchema" />
        <JsonLd :schema="faqSchema" />
        <JsonLd :schema="breadcrumbSchema" />
        <JsonLd :schema="webPageSchema" />

        <main class="v3 pb-4">
            <article class="mx-auto flex max-w-6xl flex-col gap-12">
                <header class="flex max-w-5xl flex-col gap-4">
                    <p class="v3-eyebrow m-0">
                        {{ content.eyebrow }}
                    </p>
                    <h1 class="v3-h1 max-w-4xl">
                        {{ content.title }}
                    </h1>
                    <p class="v3-muted lead m-0">
                        {{ content.intro }}
                    </p>
                    <div class="mt-2 flex flex-wrap gap-3">
                        <Link href="/register" class="v3-btn v3-btn-ink">
                            Try Hold My Lemonade
                        </Link>
                        <Link href="/how-it-works" class="v3-btn v3-btn-line">
                            See how it works
                        </Link>
                    </div>
                </header>

                <section class="v3-card flex flex-col gap-2 p-5 sm:p-6">
                    <h2 class="v3-h3">Short answer</h2>
                    <p class="reading m-0">
                        {{ content.aiSummary }}
                    </p>
                </section>

                <section class="grid gap-5 lg:grid-cols-2">
                    <div class="v3-card flex flex-col gap-3 p-6 sm:p-7">
                        <h2 class="v3-h3">{{ content.question }}</h2>
                        <p class="v3-muted reading m-0">{{ content.answer }}</p>
                    </div>

                    <aside class="v3-block v3-pastel v3-lemon flex flex-col gap-3 sm:p-7">
                        <h2 class="v3-h3">Where Hold My Lemonade fits</h2>
                        <p class="reading m-0">{{ content.hmlFit }}</p>
                    </aside>
                </section>

                <section class="flex flex-col gap-5">
                    <h2 class="v3-h2">Common family use cases</h2>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div
                            v-for="item in content.useCases"
                            :key="item"
                            class="v3-card p-4 text-[15px] leading-relaxed"
                            style="border-radius: 20px"
                        >
                            {{ item }}
                        </div>
                    </div>
                </section>

                <section class="flex flex-col gap-5">
                    <h2 class="v3-h2">Apps parents often compare</h2>
                    <div class="v3-card overflow-x-auto" style="border-radius: 24px">
                        <table class="compare min-w-full text-left text-[15px]">
                            <thead>
                                <tr>
                                    <th class="v3-muted px-4 py-3">App</th>
                                    <th class="v3-muted px-4 py-3">Typical fit</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="px-4 py-4 font-bold">Hold My Lemonade</td>
                                    <td class="px-4 py-4">Chores, habits, routines, goals, and flexible rewards with Lemo points.</td>
                                </tr>
                                <tr v-for="competitor in content.competitors" :key="competitor.name">
                                    <td class="px-4 py-4 font-bold">{{ competitor.name }}</td>
                                    <td class="v3-muted px-4 py-4">{{ competitor.note }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="flex max-w-5xl flex-col gap-5">
                    <h2 class="v3-h2">FAQ</h2>
                    <div class="grid gap-4 lg:grid-cols-3">
                        <div
                            v-for="[question, answer] in content.faq"
                            :key="question"
                            class="v3-card flex flex-col gap-2 p-5"
                        >
                            <h3 class="v3-h3">{{ question }}</h3>
                            <p class="v3-muted m-0 text-[15px] leading-relaxed">{{ answer }}</p>
                        </div>
                    </div>
                </section>

                <section class="v3-li-top flex flex-col gap-4 pt-6">
                    <h2 class="v3-eyebrow m-0">
                        Related comparison pages
                    </h2>
                    <div class="flex flex-wrap gap-2">
                        <Link
                            v-for="[label, href] in relatedPages"
                            :key="href"
                            :href="href"
                            class="v3-btn v3-btn-soft v3-btn-sm"
                        >
                            {{ label }}
                        </Link>
                    </div>
                </section>
            </article>
        </main>
    </GuestLayout>
</template>

<style scoped>
.lead {
    font-size: 19px;
    line-height: 1.5;
    max-width: 48rem;
}

.reading {
    font-size: 17px;
    line-height: 1.65;
    max-width: 68ch;
}

.compare th { font-weight: 700; }
.compare tbody tr,
.compare thead + tbody tr:first-child { border-top: 1px solid rgb(var(--v3-line)); }
</style>
