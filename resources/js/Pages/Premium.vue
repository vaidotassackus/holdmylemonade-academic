<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { Head, usePage, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { useI18n } from 'vue-i18n'
import { usePremiumState } from '@/composables/usePremiumState'
import { trackEvent, trackPendingPremiumActivation } from '@/utils/analytics'

const { t } = useI18n()
const page = usePage()
const props = defineProps({
    stripeKey: { type: String, default: '' },
    pricingTableId: { type: String, default: '' },
    stripePortalEnabled: { type: Boolean, default: false },
    stripePriceIdMonthly: { type: String, default: '' },
    stripePriceIdYearly: { type: String, default: '' },
    isLocal: { type: Boolean, default: false },
    subscriptionEndsAt: { type: String, default: '' },
    subscription: { type: Object, default: null },
})
const user = computed(() => page.props.auth.user)
const { effectiveIsPremium, markPremiumActivated, clearPremiumActivated } = usePremiumState()
const isPremium = computed(() => effectiveIsPremium.value)
const showDevToggle = computed(() => props.isLocal)
const canToggle = computed(() => showDevToggle.value && user.value?.is_primary && user.value?.role === 'parent')
const isToggling = ref(false)
const isOpeningPortal = ref(false)
const stripeEnabled = computed(() => !!(props.stripePriceIdMonthly && props.stripePriceIdYearly))
const portalEnabled = computed(() => props.stripePortalEnabled)
const formattedSubscriptionEndsAt = computed(() => {
    if (!props.subscriptionEndsAt) {
        return ''
    }

    const date = new Date(props.subscriptionEndsAt)
    if (Number.isNaN(date.getTime())) {
        return ''
    }

    const locale = page.props.locale || 'en'
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }).format(date)
})
const isNativeApp = computed(() => {
    if (typeof window === 'undefined') {
        return false
    }

    if (typeof window.Capacitor?.isNativePlatform === 'function') {
        return window.Capacitor.isNativePlatform()
    }

    const platform = window.Capacitor?.getPlatform?.()
    return platform === 'ios' || platform === 'android'
})
const showStripe = computed(() => !isNativeApp.value)
const rcUnavailable = computed(() => isNativeApp.value && !window.HML_RC?.presentPaywall)
const rcError = ref('')
const isOpeningPaywall = ref(false)
const isOpeningCustomerCenter = ref(false)
const isOpeningCheckout = ref(false)
const selectedPlan = ref('monthly')
const purchaseStartedKey = 'hml_purchase_started'
const premiumEntryPoint = computed(() => {
    const currentUrl = typeof window !== 'undefined'
        ? window.location?.search || ''
        : (String(page.url || '').includes('?') ? `?${String(page.url || '').split('?')[1]}` : '')

    return new URLSearchParams(currentUrl).get('entry') || 'direct'
})

const subscription = computed(() => props.subscription)

const providerDisplayName = computed(() => {
    if (!subscription.value) return ''
    const provider = subscription.value.provider
    const store = subscription.value.store

    if (provider === 'stripe') return 'Stripe'
    if (provider === 'revenuecat') {
        if (store === 'APPLE') return t('premium.providerApple')
        if (store === 'GOOGLE') return t('premium.providerGoogle')
        return 'In-App Purchase'
    }
    if (provider === 'referral') return t('premium.providerReferral')
    return provider
})

const statusDisplayName = computed(() => {
    if (!subscription.value) return ''
    const status = subscription.value.status

    if (status === 'active') return t('premium.statusActive')
    if (status === 'trialing') return t('premium.statusTrialing')
    if (status === 'canceled') return t('premium.statusCanceled')
    return status
})

// The pastel of the status pill: mint is running, sky is a trial, peach is ending.
const statusTone = computed(() => {
    if (!subscription.value) return ''
    const status = subscription.value.status

    if (status === 'active') return 'v3-pastel v3-mint'
    if (status === 'trialing') return 'v3-pastel v3-sky'
    if (status === 'canceled') return 'v3-pastel v3-peach'
    return 'v3-pill-card'
})

const formattedStartDate = computed(() => {
    if (!subscription.value?.started_at) return ''
    const date = new Date(subscription.value.started_at)
    if (Number.isNaN(date.getTime())) return ''
    const locale = page.props.locale || 'en'
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }).format(date)
})

const formattedEndDate = computed(() => {
    if (!subscription.value?.ends_at) return ''
    const date = new Date(subscription.value.ends_at)
    if (Number.isNaN(date.getTime())) return ''
    const locale = page.props.locale || 'en'
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }).format(date)
})

const showCrossPlatformMessage = computed(() => {
    if (!subscription.value || isNativeApp.value) return false
    if (subscription.value.provider !== 'revenuecat') return false
    const store = subscription.value.store
    return store === 'APPLE' || store === 'GOOGLE'
})

const crossPlatformMessage = computed(() => {
    if (!subscription.value) return ''
    const store = subscription.value.store
    if (store === 'APPLE') return t('premium.managedByApple')
    if (store === 'GOOGLE') return t('premium.managedByGoogle')
    return ''
})

const renewsOrEndsLabel = computed(() => {
    if (!subscription.value) return ''
    if (subscription.value.status === 'canceled') return t('premium.subscriptionEnds')
    return t('premium.subscriptionRenews')
})

const heroPoints = computed(() => ([
    t('premium.heroPointAutomation'),
    t('premium.heroPointMotivation'),
    t('premium.heroPointInsights'),
]))

const outcomeCards = computed(() => ([
    {
        key: 'automation',
        icon: 'loop',
        title: t('premium.outcomeAutomationTitle'),
        body: t('premium.outcomeAutomationBody'),
    },
    {
        key: 'motivation',
        icon: 'gift',
        title: t('premium.outcomeMotivationTitle'),
        body: t('premium.outcomeMotivationBody'),
    },
    {
        key: 'insights',
        icon: 'bars',
        title: t('premium.outcomeInsightsTitle'),
        body: t('premium.outcomeInsightsBody'),
    },
]))

// The row of "what Premium does" that the visitor came for (the ?entry= query).
const highlightedOutcome = computed(() => ({
    scheduled_goals_lock: 'automation',
    goals_scheduled_goals_lock: 'automation',
    infinity_awards_lock: 'motivation',
    awards_infinity_lock: 'motivation',
    challenges_lock: 'motivation',
    goals_streak_bonus_lock: 'motivation',
    settings_streak_freeze_lock: 'motivation',
    insights_lock: 'insights',
})[premiumEntryPoint.value] || '')

// Web only: the checkout (or, with Premium, the billing portal) is not set up.
const stripeMissing = computed(() => showStripe.value
    && (isPremium.value ? !portalEnabled.value : !stripeEnabled.value))

const premiumEntryContext = computed(() => {
    const entry = premiumEntryPoint.value

    const map = {
        dashboard_upsell: {
            title: t('premium.entry.dashboard.title'),
            body: t('premium.entry.dashboard.body'),
            promise: t('premium.entry.dashboard.promise'),
            cta: t('premium.entry.dashboard.cta'),
            points: [
                t('premium.entry.dashboard.point1'),
                t('premium.entry.dashboard.point2'),
                t('premium.entry.dashboard.point3'),
            ],
        },
        scheduled_goals_lock: {
            title: t('premium.entry.automation.title'),
            body: t('premium.entry.automation.body'),
            promise: t('premium.entry.automation.promise'),
            cta: t('premium.entry.automation.cta'),
            points: [
                t('premium.entry.automation.point1'),
                t('premium.entry.automation.point2'),
                t('premium.entry.automation.point3'),
            ],
        },
        goals_scheduled_goals_lock: {
            title: t('premium.entry.automation.title'),
            body: t('premium.entry.automation.body'),
            promise: t('premium.entry.automation.promise'),
            cta: t('premium.entry.automation.cta'),
            points: [
                t('premium.entry.automation.point1'),
                t('premium.entry.automation.point2'),
                t('premium.entry.automation.point3'),
            ],
        },
        infinity_awards_lock: {
            title: t('premium.entry.motivation.title'),
            body: t('premium.entry.motivation.body'),
            promise: t('premium.entry.motivation.promise'),
            cta: t('premium.entry.motivation.cta'),
            points: [
                t('premium.entry.motivation.point1'),
                t('premium.entry.motivation.point2'),
                t('premium.entry.motivation.point3'),
            ],
        },
        awards_infinity_lock: {
            title: t('premium.entry.motivation.title'),
            body: t('premium.entry.motivation.body'),
            promise: t('premium.entry.motivation.promise'),
            cta: t('premium.entry.motivation.cta'),
            points: [
                t('premium.entry.motivation.point1'),
                t('premium.entry.motivation.point2'),
                t('premium.entry.motivation.point3'),
            ],
        },
        insights_lock: {
            title: t('premium.entry.insights.title'),
            body: t('premium.entry.insights.body'),
            promise: t('premium.entry.insights.promise'),
            cta: t('premium.entry.insights.cta'),
            points: [
                t('premium.entry.insights.point1'),
                t('premium.entry.insights.point2'),
                t('premium.entry.insights.point3'),
            ],
        },
        challenges_lock: {
            title: t('premium.entry.challenges.title'),
            body: t('premium.entry.challenges.body'),
            promise: t('premium.entry.challenges.promise'),
            cta: t('premium.entry.challenges.cta'),
            points: [
                t('premium.entry.challenges.point1'),
                t('premium.entry.challenges.point2'),
                t('premium.entry.challenges.point3'),
            ],
        },
        goals_streak_bonus_lock: {
            title: t('premium.entry.streak.title'),
            body: t('premium.entry.streak.body'),
            promise: t('premium.entry.streak.promise'),
            cta: t('premium.entry.streak.cta'),
            points: [
                t('premium.entry.streak.point1'),
                t('premium.entry.streak.point2'),
                t('premium.entry.streak.point3'),
            ],
        },
        settings_streak_freeze_lock: {
            title: t('premium.entry.streak.title'),
            body: t('premium.entry.streak.body'),
            promise: t('premium.entry.streak.promise'),
            cta: t('premium.entry.streak.cta'),
            points: [
                t('premium.entry.streak.point1'),
                t('premium.entry.streak.point2'),
                t('premium.entry.streak.point3'),
            ],
        },
        settings: {
            title: t('premium.entry.settings.title'),
            body: t('premium.entry.settings.body'),
            promise: t('premium.entry.settings.promise'),
            cta: t('premium.entry.settings.cta'),
            points: [
                t('premium.entry.settings.point1'),
                t('premium.entry.settings.point2'),
                t('premium.entry.settings.point3'),
            ],
        },
    }

    return map[entry] || null
})
const premiumHeroTitle = computed(() => premiumEntryContext.value?.title || t('premium.heroTitle'))
const premiumHeroLead = computed(() => premiumEntryContext.value?.body || t('premium.heroLead'))
const premiumHeroBullets = computed(() => premiumEntryContext.value?.points || heroPoints.value)
const premiumPrimaryCta = computed(() => premiumEntryContext.value?.cta || t('premium.stripeUpgradeTitle'))
const premiumFollowUp = computed(() => {
    if (!isPremium.value) return null

    const entry = premiumEntryPoint.value

    if (entry === 'scheduled_goals_lock' || entry === 'goals_scheduled_goals_lock') {
        return {
            title: t('premium.followUp.automation.title'),
            body: t('premium.followUp.automation.body'),
            cta: t('premium.followUp.automation.cta'),
            href: '/scheduled-goals',
        }
    }

    if (entry === 'infinity_awards_lock' || entry === 'awards_infinity_lock') {
        return {
            title: t('premium.followUp.motivation.title'),
            body: t('premium.followUp.motivation.body'),
            cta: t('premium.followUp.motivation.cta'),
            href: '/infinity-awards',
        }
    }

    if (entry === 'insights_lock') {
        return {
            title: t('premium.followUp.insights.title'),
            body: t('premium.followUp.insights.body'),
            cta: t('premium.followUp.insights.cta'),
            href: '/insights',
        }
    }

    if (entry === 'challenges_lock') {
        return {
            title: t('premium.followUp.challenges.title'),
            body: t('premium.followUp.challenges.body'),
            cta: t('premium.followUp.challenges.cta'),
            href: '/challenges',
        }
    }

    if (entry === 'goals_streak_bonus_lock' || entry === 'settings_streak_freeze_lock') {
        return {
            title: t('premium.followUp.streak.title'),
            body: t('premium.followUp.streak.body'),
            cta: t('premium.followUp.streak.cta'),
            href: '/settings',
        }
    }

    if (entry === 'settings') {
        return {
            title: t('premium.followUp.settings.title'),
            body: t('premium.followUp.settings.body'),
            cta: t('premium.followUp.settings.cta'),
            href: '/settings',
        }
    }

    if (entry === 'dashboard_upsell') {
        return {
            title: t('premium.followUp.dashboard.title'),
            body: t('premium.followUp.dashboard.body'),
            cta: t('premium.followUp.dashboard.cta'),
            href: '/dashboard',
        }
    }

    return null
})


function togglePremium() {
    if (!canToggle.value) {
        return
    }

    isToggling.value = true

    router.post('/premium/toggle', {}, {
        preserveScroll: false,
        preserveState: false,
        replace: false,
        onError: (errors) => {
            isToggling.value = false
        }
    })
}

function openBillingPortal() {
    if (!portalEnabled.value || !isPremium.value) {
        return
    }

    isOpeningPortal.value = true
    router.post('/premium/portal', {}, {
        preserveScroll: true,
        onFinish: () => {
            isOpeningPortal.value = false
        },
        onError: (errors) => {
            isOpeningPortal.value = false
        },
    })
}

function openStripeCheckout() {
    if (!stripeEnabled.value || isPremium.value) {
        return
    }

    const purchaseContext = {
        provider: 'stripe',
        started_at: Date.now(),
        entry_point: premiumEntryPoint.value,
    }

    trackEvent('purchase_start', purchaseContext)
    try { sessionStorage.setItem(purchaseStartedKey, JSON.stringify(purchaseContext)) } catch {}

    isOpeningCheckout.value = true
    const priceId = selectedPlan.value === 'yearly'
        ? props.stripePriceIdYearly
        : props.stripePriceIdMonthly

    router.post('/premium/checkout', { price_id: priceId }, {
        preserveScroll: true,
        onFinish: () => {
            isOpeningCheckout.value = false
        },
        onError: (errors) => {
            isOpeningCheckout.value = false
        },
    })
}
async function openRevenueCatPaywall() {
    if (!isNativeApp.value || !window.HML_RC?.presentPaywall) {
        rcError.value = 'RevenueCat not available in this app build.'
        return
    }

    const purchaseContext = {
        provider: 'revenuecat',
        started_at: Date.now(),
        entry_point: premiumEntryPoint.value,
    }

    trackEvent('purchase_start', purchaseContext)
    try { sessionStorage.setItem(purchaseStartedKey, JSON.stringify(purchaseContext)) } catch {}

    isOpeningPaywall.value = true
    try {
        await window.HML_RC.presentPaywall()
        rcError.value = ''
        router.reload({
            only: ['auth', 'family'],
            onError: () => {
                window.location.href = '/premium'
            },
        })
    } catch (err) {
        rcError.value = err?.message || 'Unable to open paywall.'
    } finally {
        isOpeningPaywall.value = false
    }
}

async function openRevenueCatCustomerCenter() {
    if (!isNativeApp.value || !window.HML_RC?.presentCustomerCenter) {
        rcError.value = 'RevenueCat not available in this app build.'
        return
    }

    isOpeningCustomerCenter.value = true
    try {
        await window.HML_RC.presentCustomerCenter()
        rcError.value = ''
    } catch (err) {
        rcError.value = err?.message || 'Unable to open customer center.'
    } finally {
        isOpeningCustomerCenter.value = false
    }
}

onMounted(() => {
    trackEvent('premium_page_viewed', {
        entry_point: premiumEntryPoint.value,
    })

    try {
        if (isPremium.value) {
            trackPendingPremiumActivation(purchaseStartedKey, {
                entry_point: premiumEntryPoint.value,
            })
        }
    } catch {}
})

watch(isPremium, (value, previousValue) => {
    if (value) {
        markPremiumActivated()
        if (previousValue === false) {
            if (!trackPendingPremiumActivation(purchaseStartedKey, {
                entry_point: premiumEntryPoint.value,
            })) {
                trackEvent('premium_access_enabled', {
                    provider: 'unknown',
                    entry_point: premiumEntryPoint.value,
                })
            }
        }
        return
    }

    if (previousValue) {
        clearPremiumActivated()
    }
}, { immediate: true })

</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('premium.headTitle')" />

        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="t('premium.headTitle')"
                :title="premiumHeroTitle"
                :description="premiumHeroLead"
            />

            <div class="v3-cols">
                <div class="v3-cols-main">
                    <!-- What stands in the way of buying or managing, said once -->
                    <div
                        v-if="isNativeApp && (rcUnavailable || rcError)"
                        class="v3-tile v3-pastel v3-peach v3-small"
                        role="alert"
                    >
                        {{ rcUnavailable ? t('premium.rcUnavailable') : rcError }}
                    </div>
                    <div v-if="stripeMissing" class="v3-tile v3-pastel v3-peach v3-small">
                        {{ t('premium.stripeNotConfigured') }}
                    </div>

                    <!-- The family's plan: Premium is on -->
                    <section v-if="isPremium" class="v3-block v3-pastel v3-mint flex flex-col items-start gap-4">
                        <div class="flex items-center gap-3">
                            <span class="v3-icon-tile premium-ink-tile"><PixelIcon name="crown" :size="22" /></span>
                            <h2 class="v3-h2">{{ t('premium.stripeActiveTitle') }}</h2>
                        </div>
                        <p class="m-0">
                            <strong class="font-bold">{{ t('premium.familyWideNoticeStrong') }}</strong>
                            {{ t('premium.familyWideNoticeTail') }}
                        </p>
                        <ul class="m-0 flex list-none flex-col gap-2 p-0">
                            <li v-for="point in premiumHeroBullets" :key="point" class="v3-label flex items-center gap-2.5">
                                <PixelIcon name="check" :size="14" class="shrink-0" />
                                <span>{{ point }}</span>
                            </li>
                        </ul>

                        <template v-if="showStripe && portalEnabled">
                            <p class="v3-small m-0">
                                <span v-if="formattedSubscriptionEndsAt">
                                    {{ t('premium.portalActiveUntil', { date: formattedSubscriptionEndsAt }) }}
                                </span>
                                <span v-else>
                                    {{ t('premium.portalActiveText') }}
                                </span>
                            </p>
                            <button
                                type="button"
                                class="v3-btn v3-btn-ink"
                                :disabled="isOpeningPortal"
                                @click="openBillingPortal"
                            >
                                <span v-if="isOpeningPortal">{{ t('premium.portalOpening') }}</span>
                                <span v-else>{{ t('premium.portalButton') }}</span>
                            </button>
                        </template>
                        <template v-if="isNativeApp">
                            <p class="v3-small m-0">
                                <span v-if="formattedSubscriptionEndsAt">
                                    {{ t('premium.portalActiveUntil', { date: formattedSubscriptionEndsAt }) }}
                                </span>
                                <span v-else>
                                    {{ t('premium.portalActiveText') }}
                                </span>
                            </p>
                            <button
                                type="button"
                                class="v3-btn v3-btn-ink"
                                :disabled="isOpeningCustomerCenter || rcUnavailable"
                                @click="openRevenueCatCustomerCenter"
                            >
                                <span v-if="isOpeningCustomerCenter">{{ t('premium.portalOpening') }}</span>
                                <span v-else>{{ t('premium.portalButton') }}</span>
                            </button>
                        </template>
                    </section>

                    <!-- The family's plan: still free -->
                    <section v-else class="v3-card v3-block flex flex-col gap-1.5">
                        <h2 class="v3-h3">{{ t('premium.statusFree') }}</h2>
                        <p class="v3-muted m-0">
                            <strong class="font-bold">{{ t('premium.familyWideNoticeStrong') }}</strong>
                            {{ t('premium.familyWideNoticeTail') }}
                        </p>
                    </section>

                    <!-- Start Premium: the web checkout, or the app's own paywall -->
                    <section v-if="!isPremium" class="flex flex-col items-start gap-5">
                        <div class="flex flex-col gap-2">
                            <h2 class="v3-h2">{{ t('premium.stripeUpgradeTitle') }}</h2>
                            <p class="v3-muted m-0">{{ t('premium.stripeUpgradeBody') }}</p>
                        </div>
                        <ul class="m-0 flex list-none flex-col gap-2 p-0">
                            <li v-for="point in premiumHeroBullets" :key="point" class="v3-label flex items-center gap-2.5">
                                <PixelIcon name="check" :size="14" class="shrink-0" />
                                <span>{{ point }}</span>
                            </li>
                        </ul>

                        <template v-if="showStripe && stripeEnabled">
                            <div class="grid w-full gap-3 sm:grid-cols-2">
                                <button
                                    type="button"
                                    class="premium-plan v3-block"
                                    :class="selectedPlan === 'monthly' ? 'premium-plan-on v3-pastel v3-lemon' : 'v3-card'"
                                    :aria-pressed="selectedPlan === 'monthly'"
                                    @click="selectedPlan = 'monthly'"
                                >
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="v3-h3">{{ t('v3.premium.planMonthly') }}</span>
                                        <PixelIcon v-if="selectedPlan === 'monthly'" name="check" :size="18" />
                                    </span>
                                    <span class="v3-muted v3-small">{{ t('v3.premium.planMonthlyHint') }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="premium-plan v3-block"
                                    :class="selectedPlan === 'yearly' ? 'premium-plan-on v3-pastel v3-lemon' : 'v3-card'"
                                    :aria-pressed="selectedPlan === 'yearly'"
                                    @click="selectedPlan = 'yearly'"
                                >
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="v3-h3">{{ t('v3.premium.planYearly') }}</span>
                                        <PixelIcon v-if="selectedPlan === 'yearly'" name="check" :size="18" />
                                    </span>
                                    <span class="v3-muted v3-small">{{ t('v3.premium.planYearlyHint') }}</span>
                                </button>
                            </div>
                            <button
                                type="button"
                                class="v3-btn v3-btn-ink v3-btn-wrap"
                                :disabled="isOpeningCheckout"
                                @click="openStripeCheckout"
                            >
                                <span v-if="isOpeningCheckout">{{ t('premium.portalOpening') }}</span>
                                <span v-else>{{ premiumPrimaryCta }}</span>
                            </button>
                        </template>
                        <button
                            v-if="isNativeApp"
                            type="button"
                            class="v3-btn v3-btn-ink v3-btn-wrap"
                            :disabled="isOpeningPaywall || rcUnavailable"
                            @click="openRevenueCatPaywall"
                        >
                            <span v-if="isOpeningPaywall">{{ t('premium.portalOpening') }}</span>
                            <span v-else>{{ premiumPrimaryCta }}</span>
                        </button>
                    </section>

                    <!-- With Premium on: where the visitor was headed -->
                    <section v-if="premiumFollowUp" class="v3-card v3-block flex flex-col items-start gap-3">
                        <span class="v3-eyebrow">{{ t('premium.followUp.badge') }}</span>
                        <h2 class="v3-h3">{{ premiumFollowUp.title }}</h2>
                        <p class="v3-muted m-0">{{ premiumFollowUp.body }}</p>
                        <a :href="premiumFollowUp.href" class="v3-btn v3-btn-ink v3-btn-wrap">
                            {{ premiumFollowUp.cta }}
                            <PixelIcon name="next" :size="14" />
                        </a>
                    </section>

                    <!-- Subscription details (when premium) -->
                    <section v-if="isPremium && subscription" class="v3-card">
                        <h2 class="v3-h3 px-4 pb-2 pt-4">{{ t('premium.subscriptionDetails') }}</h2>
                        <div class="v3-li justify-between">
                            <span class="v3-muted v3-small">{{ t('premium.subscriptionProvider') }}</span>
                            <span class="v3-label text-right">{{ providerDisplayName }}</span>
                        </div>
                        <div class="v3-li v3-li-top justify-between">
                            <span class="v3-muted v3-small">{{ t('premium.subscriptionStatus') }}</span>
                            <span class="v3-pill" :class="statusTone">{{ statusDisplayName }}</span>
                        </div>
                        <div v-if="subscription.started_at" class="v3-li v3-li-top justify-between">
                            <span class="v3-muted v3-small">{{ t('premium.subscriptionStarted') }}</span>
                            <span class="v3-label v3-num text-right">{{ formattedStartDate }}</span>
                        </div>
                        <div v-if="subscription.ends_at" class="v3-li v3-li-top justify-between">
                            <span class="v3-muted v3-small">{{ renewsOrEndsLabel }}</span>
                            <span class="v3-label v3-num text-right">{{ formattedEndDate }}</span>
                        </div>

                        <!-- Cross-platform message -->
                        <p v-if="showCrossPlatformMessage" class="v3-li v3-li-top v3-muted v3-small m-0">
                            {{ crossPlatformMessage }}
                        </p>
                    </section>
                </div>

                <aside class="v3-cols-side">
                    <section class="v3-card pb-2">
                        <h2 class="v3-h3 px-4 pb-2 pt-4">{{ t('premium.featuresTitle') }}</h2>
                        <div
                            v-for="(card, index) in outcomeCards"
                            :key="card.key"
                            class="v3-li"
                            :class="{ 'v3-li-top': index > 0 }"
                            :data-highlighted="card.key === highlightedOutcome ? 'true' : undefined"
                        >
                            <span
                                class="v3-icon-tile"
                                :class="card.key === highlightedOutcome ? 'v3-pastel v3-lemon' : 'v3-ground'"
                            >
                                <PixelIcon :name="card.icon" :size="22" />
                            </span>
                            <span class="flex min-w-0 flex-col">
                                <span class="v3-label">{{ card.title }}</span>
                                <span class="v3-muted v3-small">{{ card.body }}</span>
                            </span>
                        </div>
                    </section>

                    <!-- Localhost only: the warning and the switch -->
                    <section v-if="showDevToggle" class="v3-card v3-block flex flex-col gap-4">
                        <div class="flex flex-col gap-1">
                            <h2 class="v3-h3">{{ t('premium.devOnlyTitle') }}</h2>
                            <p class="v3-muted v3-small m-0">{{ t('premium.devOnlyBody') }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <div class="flex min-w-0 flex-col gap-1">
                                <span class="v3-label">{{ t('premium.devToggleTitle') }}</span>
                                <span class="v3-muted v3-small">
                                    {{ canToggle ? t('premium.devToggleBodyOn') : t('premium.devToggleBodyOff') }}
                                </span>
                            </div>
                            <button
                                type="button"
                                class="premium-switch"
                                role="switch"
                                :aria-checked="isPremium"
                                :aria-label="t('premium.devToggleTitle')"
                                :disabled="isToggling || !canToggle"
                                @click="togglePremium"
                            >
                                <span />
                            </button>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* A plan to pick: a whole card that is a button. */
.premium-plan {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-height: 44px;
    font-family: inherit;
    text-align: left;
    cursor: pointer;
}

/* Keeps the picked plan the size of the bordered one next to it. */
.premium-plan-on { border: 1px solid transparent; }

/* An ink tile for the crown on mint. */
.premium-ink-tile { background-color: #151515; color: #BFEBD2; }

.premium-switch {
    position: relative;
    flex: none;
    width: 64px;
    height: 44px;
    border: 0;
    border-radius: 999px;
    background-color: rgb(var(--v3-line));
    cursor: pointer;
}

.premium-switch[aria-checked='true'] { background-color: #BFEBD2; }
.premium-switch:disabled { opacity: 0.5; cursor: not-allowed; }

.premium-switch > span {
    position: absolute;
    top: 8px;
    left: 8px;
    width: 28px;
    height: 28px;
    border-radius: 999px;
    background-color: rgb(var(--v3-text));
    transition: transform 0.15s;
}

.premium-switch[aria-checked='true'] > span { transform: translateX(20px); background-color: #151515; }

@media (prefers-reduced-motion: reduce) {
    .premium-switch > span { transition: none; }
}
</style>
