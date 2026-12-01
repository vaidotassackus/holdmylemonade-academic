<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import SeoHead from '@/Components/SeoHead.vue'
import JsonLd from '@/Components/JsonLd.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'
import appStoreBadge from '../../../images/badges/app-store.svg'
import googlePlayBadge from '../../../images/badges/google-play.png'

const page = usePage()
const campaign = computed(() => page.props.campaign || {})
const seo = computed(() => page.props.seo || {})

const softwareSchema = computed(() => ({
    '@context': 'https://schema.org',
    '@type': 'SoftwareApplication',
    name: 'Hold My Lemonade',
    applicationCategory: 'LifestyleApplication',
    operatingSystem: 'Web, iOS, Android',
    url: 'https://holdmylemonade.com',
    description: campaign.value.metaDescription,
    offers: {
        '@type': 'Offer',
        price: '0',
        priceCurrency: 'EUR',
    },
}))

// v3 look: a pixel icon on a pastel for each step of the flow, by meaning
// (lemon the goal, mint done, berry the praise and reward).
const STEP_MARKS = [
    { icon: 'plus', tone: 'lemon' },
    { icon: 'check', tone: 'mint' },
    { icon: 'heart', tone: 'berry' },
]
const stepMark = (index) => STEP_MARKS[index % STEP_MARKS.length]
</script>

<template>
    <GuestLayout :narrow="false" look="v3">
        <SeoHead
            :title="campaign.metaTitle"
            :description="campaign.metaDescription"
            :seo="seo"
        />
        <JsonLd :schema="softwareSchema" />

        <main class="v3 flex flex-col gap-16 pb-10 md:gap-20">
            <section class="grid gap-10 lg:grid-cols-[minmax(0,1fr)_420px] lg:items-center">
                <div class="flex min-w-0 max-w-3xl flex-col gap-6">
                    <p class="v3-eyebrow m-0">
                        {{ campaign.eyebrow }}
                    </p>
                    <div class="flex flex-col gap-5">
                        <h1 class="v3-h1 max-w-3xl">
                            {{ campaign.title }}
                        </h1>
                        <p class="v3-muted m-0 max-w-2xl text-[19px] leading-relaxed">
                            {{ campaign.lead }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <Link
                            :href="campaign.registerUrl"
                            class="v3-btn v3-btn-ink v3-btn-wrap"
                            style="min-height: 52px; padding-left: 26px; padding-right: 26px; font-size: 16px"
                        >
                            {{ campaign.primaryCta }}
                        </Link>
                        <Link
                            :href="campaign.demoUrl"
                            class="v3-btn v3-btn-line v3-btn-wrap"
                            style="min-height: 52px; padding-left: 26px; padding-right: 26px; font-size: 16px"
                        >
                            {{ campaign.secondaryCta }}
                        </Link>
                    </div>

                    <p class="v3-muted m-0 max-w-xl text-[15px]">
                        {{ campaign.proof }}
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <a :href="campaign.appStoreUrl" target="_blank" rel="noopener noreferrer" class="inline-flex">
                            <img :src="appStoreBadge" alt="Download on the App Store" class="h-10 w-auto" />
                        </a>
                        <a :href="campaign.googlePlayUrl" target="_blank" rel="noopener noreferrer" class="inline-flex">
                            <img :src="googlePlayBadge" alt="Get it on Google Play" class="h-10 w-auto" />
                        </a>
                    </div>
                </div>

                <!-- A picture of the app's today: plain card, three pastel blocks. -->
                <div class="mx-auto w-full max-w-[420px]">
                    <div class="v3-card flex flex-col gap-3 p-4" style="border-radius: 32px">
                        <p class="v3-eyebrow m-0 px-2 pt-1">
                            {{ campaign.screenTitle }}
                        </p>
                        <div class="v3-tile v3-pastel v3-lemon" style="border-radius: 24px; gap: 4px">
                            <p class="v3-eyebrow m-0" style="font-size: 11px">{{ campaign.steps?.[0]?.label }}</p>
                            <h2 class="v3-h3">{{ campaign.goalTitle }}</h2>
                            <p class="m-0 text-[15px] font-medium">{{ campaign.goalMeta }}</p>
                            <PixelProgress :value="66" class="mt-2" />
                        </div>
                        <div class="v3-tile v3-pastel v3-peach" style="border-radius: 24px; gap: 4px">
                            <p class="v3-eyebrow m-0" style="font-size: 11px">{{ campaign.steps?.[1]?.label }}</p>
                            <h2 class="v3-h3">{{ campaign.streakTitle }}</h2>
                            <p class="m-0 text-[15px] font-medium">{{ campaign.streakMeta }}</p>
                        </div>
                        <div class="v3-tile v3-pastel v3-berry" style="border-radius: 24px; gap: 4px">
                            <p class="v3-eyebrow m-0" style="font-size: 11px">{{ campaign.steps?.[2]?.label }}</p>
                            <h2 class="v3-h3">{{ campaign.rewardTitle }}</h2>
                            <p class="m-0 text-[15px] font-medium">{{ campaign.rewardMeta }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="flex flex-col gap-6">
                <h2 class="v3-h2">
                    {{ campaign.flowTitle }}
                </h2>
                <div class="v3-card grid gap-x-8 gap-y-2 p-3 sm:p-5 md:grid-cols-3">
                    <article
                        v-for="(step, index) in campaign.steps"
                        :key="step.label"
                        class="flex items-start gap-3.5 p-3"
                    >
                        <span class="v3-icon-tile v3-pastel" :class="`v3-${stepMark(index).tone}`">
                            <PixelIcon :name="stepMark(index).icon" :size="24" />
                        </span>
                        <div class="flex min-w-0 flex-col gap-1">
                            <p class="v3-eyebrow m-0" style="font-size: 11px">{{ step.label }}</p>
                            <h3 class="m-0 text-[17px] font-bold leading-snug">{{ step.title }}</h3>
                            <p class="v3-muted m-0 text-[15px] leading-relaxed">{{ step.body }}</p>
                        </div>
                    </article>
                </div>
            </section>

            <section class="grid gap-6 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start">
                <div>
                    <h2 class="v3-h2">
                        {{ campaign.outcomeTitle }}
                    </h2>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="outcome in campaign.outcomes"
                        :key="outcome"
                        class="v3-card px-5 py-4 text-[16px] font-semibold"
                        style="border-radius: 20px"
                    >
                        {{ outcome }}
                    </div>
                </div>
            </section>
        </main>
    </GuestLayout>
</template>
