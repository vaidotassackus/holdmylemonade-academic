<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import V3PageHeader from '@/Components/V3/V3PageHeader.vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { providePageKidTones } from '@/composables/useKidTones'
import { usePremiumState } from '@/composables/usePremiumState'
import { isIosInApp } from '@/utils/isIosInApp'
import { isNativeApp } from '@/utils/isNativeApp'
import { trackEvent, trackPendingPremiumActivation } from '@/utils/analytics'
import { createPasskeyCredential, isBrowserPasskeySupported, isNativePasskeySupported } from '@/utils/passkeys'
import { setNativeAnalyticsEnabled } from '@/utils/nativeAnalytics'

const { t } = useI18n()

const page  = usePage()
const user  = computed(() => page.props?.auth?.user ?? page.props?.user ?? null)
const family = computed(() => page.props?.auth?.family ?? null)
const flash = computed(() => page.props?.flash ?? {})
const isParent = computed(() => user.value?.role === 'parent')
const profileAvatarUrl = computed(() => user.value?.avatar_url ?? null)
const kidTone = providePageKidTones()
const userTone = computed(() => kidTone({ id: user.value?.id, name: user.value?.name }))

// The eye of a password field, open and crossed out.
const EYE_OPEN = 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z'
const EYE_OFF = 'M3 3l18 18M10.7 10.7a3 3 0 004.24 4.24M6.5 6.5A10.6 10.6 0 002 12s3.5 7 10 7a10.9 10.9 0 005.5-1.5M9.9 4.2A10.6 10.6 0 0112 5c6.5 0 10 7 10 7a18.6 18.6 0 01-3.2 4.5'
const showPremiumLink = computed(() => isParent.value)
const { effectiveIsPremium, markPremiumActivated, clearPremiumActivated } = usePremiumState()
const isPremium = computed(() => effectiveIsPremium.value)
const freezeWeeklyLimit = computed(() => (isPremium.value ? 2 : 1))
const canManageStreak = computed(() => user.value?.role === 'parent' && user.value?.is_primary)
const passkeys = computed(() => (Array.isArray(page.props?.passkeys) ? page.props.passkeys : []))
const profileDetails = computed(() => {
    const details = [
        { label: t('settings.name'), value: user.value?.name },
        { label: t('settings.role'), value: user.value?.role, class: 'capitalize' },
        { label: t('settings.email'), value: user.value?.email ?? t('settings.emailUnknown') },
    ]

    if (user.value?.username) {
        details.push({ label: t('settings.username'), value: `@${user.value.username}` })
    }

    return details
})
const referralLink = computed(() => {
    if (!family.value?.referral_code) return ''
    return `${page.props?.baseUrl ?? ''}/register?ref=${family.value.referral_code}`
})
const referralCooldownUntil = computed(() => {
    if (!family.value?.referral_cooldown_until) return null
    return new Date(family.value.referral_cooldown_until)
})

const themePreference = ref('light')
const themeOptions = computed(() => ([
    { value: 'light', label: t('settings.themeLight') },
    { value: 'dark', label: t('settings.themeDark') },
]))
const soundsEnabled = ref(true)
const nativeAnalyticsEnabled = ref(family.value?.native_analytics_enabled !== false)
const nativeAnalyticsBusy = ref(false)
const purchaseStartedKey = 'hml_purchase_started'

const pushNotificationItems = computed(() => ([
    { key: 'push_goal_created', label: t('settings.pushGoalCreated') },
    { key: 'push_goal_completed', label: t('settings.pushGoalCompleted') },
    { key: 'push_goal_approved', label: t('settings.pushGoalApproved') },
    { key: 'push_goal_deadline_reminder', label: t('settings.pushGoalDeadline') },
    { key: 'push_reward_redeemed', label: t('settings.pushRewardRedeemed') },
    { key: 'push_reward_suggested', label: t('settings.pushRewardSuggested') },
    { key: 'push_weekly_summary', label: t('settings.pushWeeklySummary') },
    { key: 'push_streak_reminder', label: t('settings.pushStreakReminder') },
    { key: 'push_parent_streak_risk', label: t('settings.pushParentStreakRisk') },
    { key: 'push_pending_approvals', label: t('settings.pushPendingApprovals') },
    { key: 'push_onboarding_nudge', label: t('settings.pushOnboardingNudge') },
    { key: 'push_near_reward', label: t('settings.pushNearReward') },
]))

const emailNotificationItems = computed(() => ([
    { key: 'goal_created', label: t('settings.notificationsGoalCreated') },
    { key: 'goal_completed', label: t('settings.notificationsGoalCompleted') },
    { key: 'reward_redeemed', label: t('settings.notificationsRewardRedeemed') },
    { key: 'reward_suggested', label: t('settings.notificationsRewardSuggested') },
    { key: 'reward_approved', label: t('settings.notificationsRewardApproved') },
    { key: 'family_member_added', label: t('settings.notificationsFamilyMember') },
    { key: 'weekly_summary', label: t('settings.notificationsWeeklySummary') },
    { key: 'weekly_challenge_rewarded', label: t('settings.notificationsWeeklyChallenges') },
    { key: 'general_news', label: t('settings.notificationsGeneralNews') },
    { key: 'onboarding_nudge', label: t('settings.notificationsOnboardingNudge') },
    { key: 'pending_approvals', label: t('settings.notificationsPendingApprovals') },
    { key: 'near_reward', label: t('settings.notificationsNearReward') },
]))

const notificationDefaults = {
    // Email notifications
    goal_created: true,
    goal_completed: true,
    reward_redeemed: true,
    reward_suggested: true,
    reward_approved: true,
    family_member_added: true,
    weekly_summary: true,
    weekly_challenge_rewarded: true,
    general_news: true,
    // Push notifications
    push_enabled: true,
    push_goal_created: true,
    push_goal_completed: true,
    push_goal_approved: true,
    push_goal_deadline_reminder: true,
    push_reward_redeemed: true,
    push_reward_suggested: true,
    push_weekly_summary: true,
    push_streak_reminder: true,
    push_parent_streak_risk: true,
    push_pending_approvals: true,
    push_onboarding_nudge: true,
    onboarding_nudge: true,
    push_near_reward: true,
    pending_approvals: true,
    near_reward: true,
}

const notificationPrefs = computed(() => {
    const prefs = user.value?.notification_prefs ?? {}
    return Object.keys(notificationDefaults).reduce((acc, key) => {
        acc[key] = Boolean(prefs[key] ?? notificationDefaults[key])
        return acc
    }, {})
})

const notificationsForm = useForm({
    notifications: { ...notificationPrefs.value },
})

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})

const avatarInputRef = ref(null)
const avatarBusy = ref(false)
const avatarError = ref('')

const showCurrentPassword = ref(false)
const showNewPassword = ref(false)
const showNewPasswordConfirm = ref(false)

// NAUJAS: forma account ištrynimui
const deleteForm = useForm({})

const streakForm = useForm({
    enabled: family.value?.streak_bonus_enabled ?? false,
    type: family.value?.streak_bonus_type ?? 'percent',
    value: family.value?.streak_bonus_value ?? 10,
})
const passkeyLabel = ref('')
const passkeyBusy = ref(false)
const passkeyError = ref('')
const passkeySuccess = ref('')
const isIosApp = typeof window !== 'undefined' ? isIosInApp() : false
const isNative = typeof window !== 'undefined' ? isNativeApp() : false
const hasNativePasskey = ref(false)
const hasBrowserPasskey = ref(false)
let passkeySupportRetryTimer = null

const isPasskeyAvailable = computed(() => hasNativePasskey.value || hasBrowserPasskey.value)
const passkeyUnavailableMessage = computed(() => {
    if ((isIosApp || isNative) && !hasNativePasskey.value && !hasBrowserPasskey.value) {
        return t(
            'settings.passkeysOpenInBrowser',
            'Passkey setup is not available inside the app. Open holdmylemonade.com in Safari and try again.',
        )
    }

    return t(
        'settings.passkeysUnsupported',
        'Passkeys are not supported on this device or browser.',
    )
})

function submit() {
    form.post('/settings/password', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('current_password', 'password', 'password_confirmation')
        },
    })
}

async function updateNativeAnalytics(enabled) {
    if (!isNative || !isParent.value || nativeAnalyticsBusy.value) return

    nativeAnalyticsBusy.value = true
    try {
        await axios.patch('/settings/native-analytics', { enabled })
        await setNativeAnalyticsEnabled(enabled)
        nativeAnalyticsEnabled.value = enabled === true
    } catch {
        nativeAnalyticsEnabled.value = !enabled
    } finally {
        nativeAnalyticsBusy.value = false
    }
}

function pickAvatarFile() {
    if (avatarBusy.value) return
    avatarInputRef.value?.click()
}

async function onAvatarFileSelected(event) {
    const file = event?.target?.files?.[0]
    if (!file) return

    avatarError.value = ''
    avatarBusy.value = true

    const formData = new FormData()
    formData.append('photo', file)

    try {
        await axios.post('/settings/profile-photo', formData, {
            withCredentials: true,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'multipart/form-data',
            },
        })
        await router.reload({ only: ['auth', 'flash'] })
    } catch (error) {
        avatarError.value = error?.response?.data?.message || t('settings.profilePhotoUploadFailed')
    } finally {
        avatarBusy.value = false
        if (event?.target) event.target.value = ''
    }
}

async function removeAvatar() {
    if (avatarBusy.value) return
    if (!confirm(t('settings.profilePhotoRemoveConfirm'))) return

    avatarError.value = ''
    avatarBusy.value = true

    try {
        await axios.delete('/settings/profile-photo', {
            withCredentials: true,
            headers: { Accept: 'application/json' },
        })
        await router.reload({ only: ['auth', 'flash'] })
    } catch (error) {
        avatarError.value = error?.response?.data?.message || t('settings.profilePhotoUploadFailed')
    } finally {
        avatarBusy.value = false
    }
}

// NAUJAS: account ištrynimo handleris
function deleteAccount() {
    if (!confirm(t('settings.deleteConfirm'))) {
        return
    }

    deleteForm.delete('/settings/account', {
        preserveScroll: true,
    })
}

function submitNotifications() {
    notificationsForm.post('/settings/notifications', {
        preserveScroll: true,
    })
}

function submitStreakBonus() {
    if (!canManageStreak.value) {
        return
    }

    streakForm.post('/settings/streak-bonus', {
        preserveScroll: true,
    })
}

function copyReferralLink() {
    if (!referralLink.value) return
    navigator.clipboard?.writeText(referralLink.value)
}

function refreshPasskeySupport() {
    hasNativePasskey.value = isNativePasskeySupported('register')
    hasBrowserPasskey.value = isBrowserPasskeySupported()
}

function mapPasskeyError(error) {
    if (error?.name === 'NotAllowedError') {
        if (isNative && !hasNativePasskey.value && !hasBrowserPasskey.value) {
            return t(
                'settings.passkeysOpenInBrowser',
                'Passkey setup is not available inside the app. Open holdmylemonade.com in Safari and try again.',
            )
        }

        return t('settings.passkeysAddCancelled', 'Passkey setup was cancelled.')
    }

    if (
        error?.code === 'native_passkey_unavailable'
        || (typeof error?.message === 'string' && /current context/i.test(error.message))
    ) {
        return t(
            'settings.passkeysOpenInBrowser',
            'Passkey setup is not available inside the app. Open holdmylemonade.com in Safari and try again.',
        )
    }

    const fallback = t('settings.passkeysAddError', 'Unable to add passkey. Please try again.')
    const response = error?.response
    if (!response || typeof response !== 'object') {
        return error?.message || fallback
    }

    const data = response.data || {}
    const errors = data.errors
    if (errors && typeof errors === 'object') {
        for (const values of Object.values(errors)) {
            if (Array.isArray(values) && typeof values[0] === 'string' && values[0]) {
                return values[0]
            }
        }
    }

    if (typeof data.message === 'string' && data.message) {
        return data.message
    }

    return fallback
}

async function addPasskey() {
    passkeyError.value = ''
    passkeySuccess.value = ''
    refreshPasskeySupport()

    if (!isPasskeyAvailable.value) {
        passkeyError.value = passkeyUnavailableMessage.value
        return
    }

    passkeyBusy.value = true

    try {
        const optionsResponse = await axios.post('/settings/passkeys/register/options', {}, {
            headers: { Accept: 'application/json' },
        })

        const credential = await createPasskeyCredential(optionsResponse?.data?.publicKey || {})
        if (!credential) {
            throw new Error(t('settings.passkeysAddCancelled', 'Passkey setup was cancelled.'))
        }

        credential.label = passkeyLabel.value

        await axios.post('/settings/passkeys/register/verify', credential, {
            headers: { Accept: 'application/json' },
        })

        passkeyLabel.value = ''
        passkeySuccess.value = t('settings.passkeysAdded', 'Passkey added.')
        router.reload({ preserveScroll: true })
    } catch (error) {
        passkeyError.value = mapPasskeyError(error)
    } finally {
        passkeyBusy.value = false
    }
}

async function removePasskey(id) {
    passkeyError.value = ''
    passkeySuccess.value = ''

    if (!confirm(t('settings.passkeysRemoveConfirm', 'Remove this passkey from your account?'))) {
        return
    }

    passkeyBusy.value = true

    try {
        await axios.delete(`/settings/passkeys/${id}`, {
            headers: { Accept: 'application/json' },
        })
        passkeySuccess.value = t('settings.passkeysRemoved', 'Passkey removed.')
        router.reload({ preserveScroll: true })
    } catch (error) {
        passkeyError.value = mapPasskeyError(error)
    } finally {
        passkeyBusy.value = false
    }
}

watch(notificationPrefs, (next) => {
    notificationsForm.notifications = { ...next }
}, { immediate: true })

onMounted(() => {
    refreshPasskeySupport()

    if (isNative && !hasNativePasskey.value && !hasBrowserPasskey.value) {
        let attempts = 0
        passkeySupportRetryTimer = window.setInterval(() => {
            attempts += 1
            refreshPasskeySupport()
            if (hasNativePasskey.value || hasBrowserPasskey.value || attempts >= 20) {
                window.clearInterval(passkeySupportRetryTimer)
                passkeySupportRetryTimer = null
            }
        }, 250)
    }

    if (typeof window === 'undefined') {
        return
    }

    try {
        if (isPremium.value) {
            markPremiumActivated()
            trackPendingPremiumActivation(purchaseStartedKey, {
                entry_point: 'settings',
            })
        }
    } catch {}

    const stored = window.HML_GET_THEME_PREFERENCE?.()
        || window.localStorage?.getItem('hml_theme_preference')
        || 'light'
    themePreference.value = ['light', 'dark'].includes(stored) ? stored : 'light'

    // Load sounds preference
    const soundsStored = window.HML_SOUNDS_ENABLED?.() ?? window.localStorage?.getItem('hml_sounds_enabled')
    soundsEnabled.value = soundsStored === null ? true : soundsStored === true || soundsStored === 'true'
})

watch(isPremium, (value, previousValue) => {
    if (value) {
        markPremiumActivated()
        if (previousValue === false) {
            if (!trackPendingPremiumActivation(purchaseStartedKey, {
                entry_point: 'settings',
            })) {
                trackEvent('premium_access_enabled', {
                    provider: 'unknown',
                    entry_point: 'settings',
                })
            }
        }
        return
    }

    if (previousValue) {
        clearPremiumActivated()
    }
}, { immediate: true })

watch(themePreference, (next) => {
    if (typeof window === 'undefined') {
        return
    }

    if (window.HML_SET_THEME_PREFERENCE) {
        window.HML_SET_THEME_PREFERENCE(next)
        return
    }

    try {
        window.localStorage.setItem('hml_theme_preference', next)
    } catch {}
})

watch(soundsEnabled, (next) => {
    if (typeof window === 'undefined') {
        return
    }

    if (window.HML_SET_SOUNDS_ENABLED) {
        window.HML_SET_SOUNDS_ENABLED(next)
        return
    }

    try {
        window.localStorage.setItem('hml_sounds_enabled', String(next))
    } catch {}
})

onBeforeUnmount(() => {
    if (passkeySupportRetryTimer) {
        window.clearInterval(passkeySupportRetryTimer)
        passkeySupportRetryTimer = null
    }
})


</script>

<template>
    <AppLayout look="v3">
        <Head :title="t('settings.title')" />

        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="t('settings.kicker')"
                :title="t('settings.title')"
                :description="t('settings.lead')"
            >
                <template v-if="showPremiumLink" #actions>
                    <Link href="/premium?entry=settings" class="v3-btn v3-btn-ink">
                        <PixelIcon name="star" :size="12" />
                        {{ t('menu.premiumSettings') }}
                    </Link>
                </template>
            </V3PageHeader>

            <div v-if="flash?.success || flash?.error" class="flex flex-col gap-3">
                <p v-if="flash?.success" class="set-note v3-pastel v3-mint" role="status">
                    {{ flash.success }}
                </p>
                <p v-if="flash?.error" class="set-note v3-pastel v3-peach" role="alert">
                    {{ flash.error }}
                </p>
            </div>

            <section id="settings-account" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-lemon"><PixelIcon name="people" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryAccountTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryAccountDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <div class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-wrap items-center gap-4">
                            <V3Avatar
                                :name="user?.name || ''"
                                :src="profileAvatarUrl || ''"
                                :tone="userTone"
                                :size="96"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="v3-h2 break-words">{{ user?.name }}</h3>
                                    <span v-if="user?.role" class="v3-pill v3-pill-card capitalize">{{ user.role }}</span>
                                </div>
                                <p class="v3-muted m-0 mt-1 break-words text-[15px]">
                                    {{ user?.email ?? t('settings.emailUnknown') }}
                                </p>
                            </div>
                        </div>

                        <div class="set-pad set-top flex flex-col gap-3">
                            <div class="v3-label">{{ t('settings.profilePhotoTitle') }}</div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-line"
                                    :disabled="avatarBusy"
                                    @click="pickAvatarFile"
                                >
                                    <PixelIcon name="cam" :size="12" />
                                    {{ avatarBusy ? t('settings.profilePhotoUploading') : t('settings.profilePhotoUpload') }}
                                </button>
                                <button
                                    v-if="profileAvatarUrl"
                                    type="button"
                                    class="v3-btn v3-btn-line v3-danger"
                                    :disabled="avatarBusy"
                                    @click="removeAvatar"
                                >
                                    {{ t('settings.profilePhotoRemove') }}
                                </button>
                            </div>
                            <p class="v3-field-hint m-0">{{ t('settings.profilePhotoHint') }}</p>
                            <p v-if="avatarError" class="v3-field-error m-0" role="alert">{{ avatarError }}</p>
                            <input
                                ref="avatarInputRef"
                                type="file"
                                accept="image/jpeg,image/jpg,image/png,image/webp"
                                class="hidden"
                                @change="onAvatarFileSelected"
                            >
                        </div>

                        <div
                            v-for="detail in profileDetails"
                            :key="detail.label"
                            class="v3-li v3-li-top set-row justify-between"
                        >
                            <span class="v3-small v3-muted shrink-0">{{ detail.label }}</span>
                            <span class="v3-label min-w-0 break-words text-right" :class="detail.class">{{ detail.value }}</span>
                        </div>
                    </div>
                </div>
            </section>

            <section id="settings-preferences" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-sky"><PixelIcon name="gear" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryPreferencesTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryPreferencesDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <div class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-col gap-4">
                            <div>
                                <h3 class="v3-h3">{{ t('settings.appearanceTitle') }}</h3>
                                <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.appearanceLead') }}</p>
                            </div>

                            <div class="v3-field">
                                <span id="settings-theme-label" class="v3-field-label">{{ t('settings.themeLabel') }}</span>
                                <div class="grid grid-cols-2 gap-2" role="group" aria-labelledby="settings-theme-label">
                                    <button
                                        v-for="opt in themeOptions"
                                        :key="opt.value"
                                        type="button"
                                        class="v3-choice text-center"
                                        :class="{ 'v3-choice-on': themePreference === opt.value }"
                                        :aria-pressed="themePreference === opt.value ? 'true' : 'false'"
                                        @click="themePreference = opt.value"
                                    >
                                        {{ opt.label }}
                                    </button>
                                </div>
                                <span class="v3-field-hint">{{ t('settings.themeHint') }}</span>
                            </div>
                        </div>

                        <label class="v3-li v3-li-top set-row justify-between">
                            <span class="min-w-0">
                                <span class="v3-label block">{{ t('settings.celebrationSoundsLabel') }}</span>
                                <span class="v3-field-hint block">{{ t('settings.celebrationSoundsHint') }}</span>
                            </span>
                            <span class="set-switch">
                                <input
                                    v-model="soundsEnabled"
                                    type="checkbox"
                                    role="switch"
                                    :aria-checked="soundsEnabled ? 'true' : 'false'"
                                >
                                <span class="set-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                    </div>
                </div>
            </section>

            <section v-if="isNative && isParent" id="settings-native-analytics" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-lilac"><PixelIcon name="bars" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.nativeAnalyticsTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.nativeAnalyticsDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <div class="v3-card overflow-hidden">
                        <label class="v3-li set-row justify-between">
                            <span class="min-w-0">
                                <span class="v3-label block">{{ t('settings.nativeAnalyticsToggle') }}</span>
                                <span class="v3-field-hint block">{{ t('settings.nativeAnalyticsHint') }}</span>
                            </span>
                            <span class="set-switch">
                                <input
                                    type="checkbox"
                                    role="switch"
                                    :aria-checked="nativeAnalyticsEnabled ? 'true' : 'false'"
                                    :checked="nativeAnalyticsEnabled"
                                    :disabled="nativeAnalyticsBusy"
                                    @change="updateNativeAnalytics($event.target.checked)"
                                >
                                <span class="set-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                    </div>
                </div>
            </section>

            <section v-if="isParent" id="settings-family-tools" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-peach"><PixelIcon name="flame" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryFamilyTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryFamilyDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <div class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-col gap-4">
                            <div>
                                <h3 class="v3-h3">{{ t('settings.streakTitle') }}</h3>
                                <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.streakDescription') }}</p>
                            </div>

                            <div class="set-note v3-pastel v3-peach">
                                <div class="v3-label">{{ t('settings.streakFreezeTitle') }}</div>
                                <div class="mt-1 text-sm font-medium">
                                    {{ t('settings.streakFreezeBody', { limit: freezeWeeklyLimit }) }}
                                </div>
                            </div>
                        </div>

                        <div v-if="!isPremium" class="set-pad set-top flex flex-col items-start gap-3">
                            <span class="v3-pill v3-pastel v3-lilac">
                                <PixelIcon name="lock" :size="10" />
                                {{ t('settings.streakPremiumLockedTitle') }}
                            </span>
                            <p class="v3-muted m-0 text-[15px]">{{ t('settings.streakPremiumLockedBody') }}</p>
                            <Link href="/premium?entry=settings_streak_freeze_lock" class="v3-btn v3-btn-ink">
                                {{ t('menu.premiumSettings') }}
                            </Link>
                        </div>

                        <form v-else @submit.prevent="submitStreakBonus">
                            <label class="v3-li v3-li-top set-row justify-between">
                                <span class="v3-label min-w-0">{{ t('settings.streakEnabled') }}</span>
                                <span class="set-switch">
                                    <input
                                        v-model="streakForm.enabled"
                                        type="checkbox"
                                        role="switch"
                                        :aria-checked="streakForm.enabled ? 'true' : 'false'"
                                        :disabled="!canManageStreak"
                                    >
                                    <span class="set-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>

                            <div class="set-pad set-top flex flex-col gap-4">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="v3-field">
                                        <label for="settings-streak-type">{{ t('settings.streakBonusType') }}</label>
                                        <select
                                            id="settings-streak-type"
                                            v-model="streakForm.type"
                                            class="v3-input"
                                            :disabled="!canManageStreak || !streakForm.enabled"
                                        >
                                            <option value="percent">{{ t('settings.streakBonusTypePercent') }}</option>
                                            <option value="fixed">{{ t('settings.streakBonusTypeFixed') }}</option>
                                        </select>
                                    </div>
                                    <div class="v3-field">
                                        <label for="settings-streak-value">{{ t('settings.streakBonusValue') }}</label>
                                        <input
                                            id="settings-streak-value"
                                            v-model.number="streakForm.value"
                                            type="number"
                                            min="1"
                                            class="v3-input"
                                            :disabled="!canManageStreak || !streakForm.enabled"
                                        />
                                        <span class="v3-field-hint">
                                            {{ streakForm.type === 'percent'
                                                ? t('settings.streakBonusValuePercentHint')
                                                : t('settings.streakBonusValueFixedHint') }}
                                        </span>
                                    </div>
                                </div>

                                <p class="v3-field-hint m-0">{{ t('settings.streakMilestoneHint') }}</p>

                                <div>
                                    <button
                                        class="v3-btn v3-btn-ink"
                                        :disabled="streakForm.processing || !canManageStreak"
                                    >
                                        <span v-if="streakForm.processing">{{ t('settings.streakSaving') }}</span>
                                        <span v-else>{{ t('settings.streakSave') }}</span>
                                    </button>
                                </div>

                                <p v-if="!canManageStreak" class="v3-field-hint m-0">
                                    {{ t('settings.streakPrimaryNote') }}
                                </p>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <section id="settings-security" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-mint"><PixelIcon name="lock" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categorySecurityTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categorySecurityDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <section v-if="isParent" class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-col gap-4">
                            <div>
                                <h3 class="v3-h3">{{ t('settings.passkeysTitle') }}</h3>
                                <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.passkeysLead') }}</p>
                            </div>

                            <p v-if="passkeyError" class="set-note v3-pastel v3-peach" role="alert">
                                {{ passkeyError }}
                            </p>
                            <p v-if="passkeySuccess" class="set-note v3-pastel v3-mint" role="status">
                                {{ passkeySuccess }}
                            </p>

                            <div class="v3-field">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <input
                                        v-model="passkeyLabel"
                                        type="text"
                                        class="v3-input"
                                        :placeholder="t('settings.passkeysLabelPlaceholder')"
                                        :aria-label="t('settings.passkeysLabelPlaceholder')"
                                        maxlength="120"
                                    />
                                    <button
                                        type="button"
                                        class="v3-btn v3-btn-ink shrink-0"
                                        :disabled="passkeyBusy"
                                        @click="addPasskey"
                                    >
                                        <PixelIcon name="plus" :size="12" />
                                        <span v-if="passkeyBusy">{{ t('settings.passkeysAdding') }}</span>
                                        <span v-else>{{ t('settings.passkeysAddButton') }}</span>
                                    </button>
                                </div>
                                <span class="v3-field-hint">{{ t('settings.passkeysHint') }}</span>
                                <span v-if="!isPasskeyAvailable" class="v3-field-hint">{{ passkeyUnavailableMessage }}</span>
                            </div>
                        </div>

                        <div class="set-pad set-top set-pad-tight">
                            <h4 class="v3-eyebrow m-0">{{ t('settings.passkeysRegistered') }}</h4>
                        </div>

                        <p v-if="passkeys.length === 0" class="v3-li set-row v3-muted m-0 text-[15px]">
                            {{ t('settings.passkeysEmpty') }}
                        </p>

                        <template v-else>
                            <div
                                v-for="passkey in passkeys"
                                :key="passkey.id"
                                class="v3-li v3-li-top set-row justify-between"
                            >
                                <div class="min-w-0">
                                    <div class="v3-label truncate">
                                        {{ passkey.name || t('settings.passkeysDefaultName') }}
                                    </div>
                                    <div class="v3-field-hint">
                                        <template v-if="passkey.last_used_at">
                                            {{ t('settings.passkeysLastUsed', { date: new Date(passkey.last_used_at).toLocaleString() }) }}
                                        </template>
                                        <template v-else>
                                            {{ t('settings.passkeysNeverUsed') }}
                                        </template>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="v3-btn v3-btn-line v3-btn-sm v3-danger shrink-0"
                                    :disabled="passkeyBusy"
                                    @click="removePasskey(passkey.id)"
                                >
                                    {{ t('settings.passkeysRemoveButton') }}
                                </button>
                            </div>
                        </template>
                    </section>

                    <section class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-col gap-4">
                            <h3 class="v3-h3">{{ t('settings.changePasswordTitle') }}</h3>

                            <form class="flex flex-col gap-4" @submit.prevent="submit">
                                <div class="v3-field">
                                    <label for="settings-current-password">{{ t('settings.currentPassword') }}</label>
                                    <div class="set-pw">
                                        <input
                                            id="settings-current-password"
                                            v-model="form.current_password"
                                            :type="showCurrentPassword ? 'text' : 'password'"
                                            autocomplete="current-password"
                                            class="v3-input set-pw-input"
                                        />
                                        <button
                                            type="button"
                                            class="set-eye"
                                            :aria-label="showCurrentPassword ? t('auth.hidePassword') : t('auth.showPassword')"
                                            :aria-pressed="showCurrentPassword ? 'true' : 'false'"
                                            @click="showCurrentPassword = !showCurrentPassword"
                                        >
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path :d="showCurrentPassword ? EYE_OPEN : EYE_OFF" />
                                                <circle v-if="showCurrentPassword" cx="12" cy="12" r="3" />
                                            </svg>
                                        </button>
                                    </div>
                                    <span v-if="form.errors.current_password" class="v3-field-error">
                                        {{ form.errors.current_password }}
                                    </span>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="v3-field">
                                        <label for="settings-new-password">{{ t('settings.newPassword') }}</label>
                                        <div class="set-pw">
                                            <input
                                                id="settings-new-password"
                                                v-model="form.password"
                                                :type="showNewPassword ? 'text' : 'password'"
                                                autocomplete="new-password"
                                                class="v3-input set-pw-input"
                                            />
                                            <button
                                                type="button"
                                                class="set-eye"
                                                :aria-label="showNewPassword ? t('auth.hidePassword') : t('auth.showPassword')"
                                                :aria-pressed="showNewPassword ? 'true' : 'false'"
                                                @click="showNewPassword = !showNewPassword"
                                            >
                                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path :d="showNewPassword ? EYE_OPEN : EYE_OFF" />
                                                    <circle v-if="showNewPassword" cx="12" cy="12" r="3" />
                                                </svg>
                                            </button>
                                        </div>
                                        <span v-if="form.errors.password" class="v3-field-error">
                                            {{ form.errors.password }}
                                        </span>
                                    </div>
                                    <div class="v3-field">
                                        <label for="settings-confirm-password">{{ t('settings.confirmNewPassword') }}</label>
                                        <div class="set-pw">
                                            <input
                                                id="settings-confirm-password"
                                                v-model="form.password_confirmation"
                                                :type="showNewPasswordConfirm ? 'text' : 'password'"
                                                autocomplete="new-password"
                                                class="v3-input set-pw-input"
                                            />
                                            <button
                                                type="button"
                                                class="set-eye"
                                                :aria-label="showNewPasswordConfirm ? t('auth.hidePassword') : t('auth.showPassword')"
                                                :aria-pressed="showNewPasswordConfirm ? 'true' : 'false'"
                                                @click="showNewPasswordConfirm = !showNewPasswordConfirm"
                                            >
                                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path :d="showNewPasswordConfirm ? EYE_OPEN : EYE_OFF" />
                                                    <circle v-if="showNewPasswordConfirm" cx="12" cy="12" r="3" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <button class="v3-btn v3-btn-ink" :disabled="form.processing">
                                        <span v-if="form.processing">{{ t('auth.saving') }}</span>
                                        <span v-else>{{ t('settings.updatePassword') }}</span>
                                    </button>
                                </div>
                            </form>

                            <p class="v3-field-hint m-0">{{ t('settings.passwordRequirements') }}</p>
                        </div>
                    </section>
                </div>
            </section>

            <section id="settings-notifications" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-sky"><PixelIcon name="bell" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryNotificationsTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryNotificationsDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <section class="v3-card overflow-hidden">
                        <div class="set-pad">
                            <h3 class="v3-h3">{{ t('settings.pushTitle') }}</h3>
                            <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.pushLead') }}</p>
                        </div>

                        <form @submit.prevent="submitNotifications">
                            <label class="v3-li v3-li-top set-row justify-between">
                                <span class="v3-label min-w-0">{{ t('settings.pushEnabled') }}</span>
                                <span class="set-switch">
                                    <input
                                        v-model="notificationsForm.notifications.push_enabled"
                                        type="checkbox"
                                        role="switch"
                                        :aria-checked="notificationsForm.notifications.push_enabled ? 'true' : 'false'"
                                    >
                                    <span class="set-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>

                            <template v-if="notificationsForm.notifications.push_enabled">
                                <label
                                    v-for="item in pushNotificationItems"
                                    :key="item.key"
                                    class="v3-li v3-li-top set-row justify-between"
                                >
                                    <span class="min-w-0 text-[15px] font-medium">{{ item.label }}</span>
                                    <span class="set-switch">
                                        <input
                                            v-model="notificationsForm.notifications[item.key]"
                                            type="checkbox"
                                            role="switch"
                                            :aria-checked="notificationsForm.notifications[item.key] ? 'true' : 'false'"
                                        >
                                        <span class="set-switch-track" aria-hidden="true"></span>
                                    </span>
                                </label>
                            </template>

                            <div class="set-pad set-top">
                                <button class="v3-btn v3-btn-ink" :disabled="notificationsForm.processing">
                                    <span v-if="notificationsForm.processing">{{ t('settings.notificationsSaving') }}</span>
                                    <span v-else>{{ t('settings.notificationsSave') }}</span>
                                </button>
                            </div>
                        </form>
                    </section>

                    <section class="v3-card overflow-hidden">
                        <div class="set-pad">
                            <h3 class="v3-h3">{{ t('settings.notificationsTitle') }}</h3>
                            <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.notificationsLead') }}</p>
                        </div>

                        <form @submit.prevent="submitNotifications">
                            <label
                                v-for="item in emailNotificationItems"
                                :key="item.key"
                                class="v3-li v3-li-top set-row justify-between"
                            >
                                <span class="min-w-0 text-[15px] font-medium">{{ item.label }}</span>
                                <span class="set-switch">
                                    <input
                                        v-model="notificationsForm.notifications[item.key]"
                                        type="checkbox"
                                        role="switch"
                                        :aria-checked="notificationsForm.notifications[item.key] ? 'true' : 'false'"
                                    >
                                    <span class="set-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>

                            <div class="set-pad set-top">
                                <button class="v3-btn v3-btn-ink" :disabled="notificationsForm.processing">
                                    <span v-if="notificationsForm.processing">{{ t('settings.notificationsSaving') }}</span>
                                    <span v-else>{{ t('settings.notificationsSave') }}</span>
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            </section>

            <section v-if="isParent" id="settings-invites" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryInvitesTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryInvitesDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <section id="referral" class="v3-card overflow-hidden">
                        <div class="set-pad flex flex-col gap-4">
                            <div>
                                <h3 class="v3-h3">{{ t('settings.referralTitle') }}</h3>
                                <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.referralLead') }}</p>
                            </div>

                            <p class="set-note v3-pastel v3-lilac">{{ t('settings.referralOffer') }}</p>

                            <div class="v3-field">
                                <span class="v3-field-label">{{ t('settings.referralCodeLabel') }}</span>
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <div class="set-code v3-num">{{ family?.referral_code || '-' }}</div>
                                    <button
                                        type="button"
                                        class="v3-btn v3-btn-ink"
                                        :disabled="!referralLink"
                                        @click="copyReferralLink"
                                    >
                                        {{ t('settings.referralCopyLink') }}
                                    </button>
                                </div>
                                <span v-if="referralLink" class="v3-field-hint break-all">{{ referralLink }}</span>
                            </div>

                            <p
                                v-if="referralCooldownUntil && referralCooldownUntil > new Date()"
                                class="v3-field-hint m-0"
                            >
                                {{ t('settings.referralCooldown', { date: referralCooldownUntil.toLocaleDateString() }) }}
                            </p>
                        </div>
                    </section>
                </div>
            </section>

            <section id="settings-account-actions" class="set-sec scroll-mt-24">
                <div class="set-sec-head">
                    <span class="v3-icon-tile v3-pastel v3-peach"><PixelIcon name="bin" :size="24" /></span>
                    <div class="min-w-0">
                        <h2 class="v3-h2">{{ t('settings.categoryAccountActionsTitle') }}</h2>
                        <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.categoryAccountActionsDescription') }}</p>
                    </div>
                </div>

                <div class="set-sec-body">
                    <section class="v3-card">
                        <div class="set-pad flex flex-col items-start gap-4">
                            <div>
                                <h3 class="v3-h3 v3-danger">{{ t('settings.deleteTitle') }}</h3>
                                <p class="v3-muted m-0 mt-1 text-[15px]">{{ t('settings.deleteDescription') }}</p>
                            </div>

                            <button
                                type="button"
                                class="v3-btn v3-btn-line v3-danger"
                                :disabled="deleteForm.processing"
                                @click="deleteAccount"
                            >
                                <span v-if="deleteForm.processing">{{ t('settings.deleting') }}</span>
                                <span v-else>{{ t('settings.deleteButton') }}</span>
                            </button>
                        </div>
                    </section>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
/* A group of settings: its name on the left, its cards on the right. One
   column on a narrow screen. */
.set-sec {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
}

.set-sec-head {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    min-width: 0;
}

.set-sec-body {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}

@media (min-width: 1024px) {
    .set-sec {
        grid-template-columns: 300px minmax(0, 1fr);
        gap: 32px;
    }
}

/* The padding of a card's part, and of a row that lines up with it. */
.set-pad { padding: 20px; }
.set-pad-tight { padding-top: 14px; padding-bottom: 6px; }
.set-top { border-top: 1px solid rgb(var(--v3-line)); }
.v3-li.set-row { padding-left: 20px; padding-right: 20px; }
label.set-row { cursor: pointer; }

/* A short message on a pastel. */
.set-note {
    margin: 0;
    padding: 12px 16px;
    border-radius: 18px;
    font-size: 15px;
    font-weight: 600;
}

/* On or off: a 52 x 32 pill, ink with a lemon knob when on. The real
   checkbox lies over it, unseen, so the keyboard and screen readers get it. */
.set-switch {
    position: relative;
    flex: none;
    display: inline-flex;
    width: 52px;
    height: 32px;
}

.set-switch input {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    cursor: pointer;
}

.set-switch input:disabled { cursor: not-allowed; }

.set-switch-track {
    position: relative;
    width: 52px;
    height: 32px;
    border-radius: 999px;
    background-color: rgb(var(--v3-text) / 0.18);
}

.set-switch-track::after {
    content: '';
    position: absolute;
    top: 4px;
    left: 4px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background-color: rgb(var(--v3-card));
    transition: transform 0.15s ease;
}

.set-switch input:checked + .set-switch-track { background-color: rgb(var(--v3-button)); }

.set-switch input:checked + .set-switch-track::after {
    background-color: #FFE58F;
    transform: translateX(20px);
}

/* In the dark theme "on" is the milk pill, so the knob turns ink to be seen. */
html.dark .set-switch input:checked + .set-switch-track::after { background-color: #151515; }

.set-switch input:disabled + .set-switch-track { opacity: 0.5; }

.set-switch input:focus-visible + .set-switch-track {
    outline: 3px solid #FFD94D;
    outline-offset: 3px;
}

@media (prefers-reduced-motion: reduce) {
    .set-switch-track::after { transition: none; }
}

/* A password field with its show and hide button inside. */
.set-pw { position: relative; }
.set-pw .set-pw-input { padding-right: 52px; }

.set-eye {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    width: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 16px;
    background: transparent;
    color: rgb(var(--v3-muted));
    cursor: pointer;
}

/* The referral code, to be read and copied. */
.set-code {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 48px;
    padding: 0 18px;
    border-radius: 16px;
    border: 1px solid rgb(var(--v3-line));
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 0.04em;
}
</style>
