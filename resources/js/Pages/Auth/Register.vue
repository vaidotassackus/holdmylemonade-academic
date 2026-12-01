<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isIosInApp } from '@/utils/isIosInApp'
import { isNativeApp } from '@/utils/isNativeApp'
import { clearAppBridgeToken } from '@/utils/appBridgeToken'
import { trackEvent } from '@/utils/analytics'

const { t } = useI18n()
const page = usePage()
const MAGIC_LINK_PENDING_STORAGE_KEY = 'hml.register.magic_link_pending'
const MAGIC_LINK_PENDING_MAX_AGE_MS = 1000 * 60 * 15

defineProps({
    error: String,
})

const referralCodeFromUrl = typeof window !== 'undefined'
    ? new URLSearchParams(window.location.search).get('ref')?.toUpperCase() ?? ''
    : ''

const form = useForm({
    email: '',
    referral_code: referralCodeFromUrl,
    app: '',
    next: '',
})

const isIosApp = typeof window !== 'undefined' ? isIosInApp() : false
const hasCapBrowser = typeof window !== 'undefined'
    ? !!window?.Capacitor?.Plugins?.Browser?.open
    : false
const isNative = typeof window !== 'undefined' ? (isNativeApp() || hasCapBrowser) : false
const nativePlatform = typeof window !== 'undefined'
    ? (window?.Capacitor?.getPlatform?.() || (isIosApp ? 'ios' : 'android'))
    : null

function translateFlashMessage(message) {
    if (typeof message !== 'string' || message === '') return ''
    if (/^auth\.[A-Za-z0-9_.-]+$/.test(message)) return t(message)
    return message
}

const successMessage = computed(() => translateFlashMessage(page.props?.flash?.success || ''))
const formError = computed(() => form.errors.email || page.props?.flash?.error || '')
const showSuccessState = ref(Boolean(page.props?.flash?.success))
const sentEmail = ref('')
const resendCooldown = ref(0)
const resendButtonLabel = computed(() => (
    resendCooldown.value > 0
        ? t('auth.resendMagicLinkIn', { seconds: resendCooldown.value })
        : t('auth.resendMagicLink')
))
let resendCooldownTimer = null

onMounted(() => {
    clearAppBridgeToken()
    const restored = restorePendingMagicLink()

    if (showSuccessState.value || restored) {
        sentEmail.value = sentEmail.value || form.email || ''
        startResendCooldown()
    }
})

onBeforeUnmount(() => {
    clearResendCooldown()
})

const googleUrl = computed(() => {
    if (typeof window === 'undefined') {
        return '/auth/google'
    }

    const baseUrl = isNative ? 'https://holdmylemonade.com/auth/google' : '/auth/google'
    if (!isNative) {
        return baseUrl
    }

    const platform = nativePlatform || 'ios'
    const params = new URLSearchParams({
        app: platform,
        next: `/app?hml_source=${platform}_app`,
    })

    return `${baseUrl}?${params.toString()}`
})

function withAppSource(path) {
    if (!isNative) return path
    const platform = nativePlatform || 'ios'
    if (path.includes(`hml_source=${platform}_app`)) return path
    const [base, hash] = path.split('#')
    const joiner = base.includes('?') ? '&' : '?'
    return `${base}${joiner}hml_source=${platform}_app${hash ? `#${hash}` : ''}`
}

function withIosSource(path) {
    return withAppSource(path)
}

async function openExternal(url) {
    const handler = typeof window !== 'undefined' ? window.HML_OPEN_OAUTH : null
    if (typeof handler === 'function' && handler(url)) {
        return
    }

    try {
        const browser = window?.Capacitor?.Plugins?.Browser
        if (browser?.open) {
            await browser.open({ url })
            return
        }
    } catch {}

    try {
        window.open(url, '_blank', 'noopener,noreferrer')
    } catch {
        window.location.href = url
    }
}

function handleGoogleLogin(e) {
    if (!isNative) return
    e.preventDefault()
    openExternal(withAppSource(googleUrl.value))
}

function clearResendCooldown() {
    if (resendCooldownTimer) {
        window.clearInterval(resendCooldownTimer)
        resendCooldownTimer = null
    }
}

function persistPendingMagicLink(email) {
    if (typeof window === 'undefined') return
    try {
        window.sessionStorage.setItem(MAGIC_LINK_PENDING_STORAGE_KEY, JSON.stringify({
            email,
            createdAt: Date.now(),
        }))
    } catch {}
}

function clearPendingMagicLink() {
    if (typeof window === 'undefined') return
    try {
        window.sessionStorage.removeItem(MAGIC_LINK_PENDING_STORAGE_KEY)
    } catch {}
}

function restorePendingMagicLink() {
    if (typeof window === 'undefined') return false

    try {
        const raw = window.sessionStorage.getItem(MAGIC_LINK_PENDING_STORAGE_KEY)
        const parsed = raw ? JSON.parse(raw) : null
        const createdAt = Number(parsed?.createdAt || 0)
        const email = typeof parsed?.email === 'string' ? parsed.email : ''

        if (!email || !createdAt || Date.now() - createdAt > MAGIC_LINK_PENDING_MAX_AGE_MS) {
            clearPendingMagicLink()
            return false
        }

        showSuccessState.value = true
        sentEmail.value = email
        return true
    } catch {
        clearPendingMagicLink()
        return false
    }
}

function startResendCooldown(seconds = 30) {
    if (typeof window === 'undefined') return

    clearResendCooldown()
    resendCooldown.value = seconds

    resendCooldownTimer = window.setInterval(() => {
        if (resendCooldown.value <= 1) {
            resendCooldown.value = 0
            clearResendCooldown()
            return
        }

        resendCooldown.value -= 1
    }, 1000)
}

function submit() {
    const submittedEmail = form.email
    if (isNative) {
        const platform = nativePlatform || 'ios'
        form.app = platform
        form.next = `/app?hml_source=${platform}_app`
    } else {
        form.app = ''
        form.next = ''
    }

    form.post('/magic-link/request', {
        preserveScroll: true,
        onSuccess: () => {
            showSuccessState.value = true
            sentEmail.value = submittedEmail
            persistPendingMagicLink(submittedEmail)
            startResendCooldown()
            trackEvent('magic_link_requested', { source: 'register' }, { serverFallback: false })
        },
    })
}

function resendLink() {
    if (form.processing || resendCooldown.value > 0) return
    form.email = sentEmail.value || form.email
    submit()
}

function changeEmail() {
    showSuccessState.value = false
    form.clearErrors()
    clearResendCooldown()
    resendCooldown.value = 0
    clearPendingMagicLink()
}

function openEmailApp() {
    if (typeof window === 'undefined') return

    const userAgent = window.navigator?.userAgent || ''
    const target = /iPad|iPhone|iPod/.test(userAgent) ? 'message://' : 'mailto:'

    try {
        window.location.href = target
    } catch {
        window.location.href = 'mailto:'
    }
}
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.titleRegister')">
            <meta name="robots" content="noindex, nofollow" />
        </Head>

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h1">
                    {{ t('auth.titleRegister') }}
                </h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.magicLinkLeadRegister') }}
                </p>
            </header>

            <p v-if="form.referral_code" class="auth-note v3-pastel v3-lemon">
                {{ t('auth.referralApplied', { code: form.referral_code }) }}
            </p>

            <form
                @submit.prevent="submit"
                class="v3-card flex flex-col gap-4 p-6"
            >
                <template v-if="showSuccessState">
                    <div class="v3-tile v3-pastel v3-mint text-center">
                        <h2 class="v3-h3">
                            {{ t('auth.magicLinkInboxTitle') }}
                        </h2>
                        <p class="m-0 text-[15px]">
                            {{ successMessage || t('auth.magicLinkInboxLead') }}
                        </p>
                        <p class="v3-label m-0 break-words">
                            {{ t('auth.magicLinkSentTo', { email: sentEmail || form.email }) }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <p class="v3-label m-0">{{ t('auth.magicLinkNextTitle') }}</p>
                        <ul class="v3-muted m-0 flex list-disc flex-col gap-1 pl-5 text-left text-[15px]">
                            <li>{{ t('auth.magicLinkNextStepOpenInbox') }}</li>
                            <li>{{ t('auth.magicLinkNextStepSameDevice') }}</li>
                            <li>{{ t('auth.magicLinkNextStepSpam') }}</li>
                        </ul>
                    </div>

                    <button
                        class="v3-btn v3-btn-ink auth-main w-full"
                        type="button"
                        @click="openEmailApp"
                    >
                        {{ t('auth.openEmailApp') }}
                    </button>

                    <button
                        :disabled="form.processing || resendCooldown > 0"
                        class="v3-btn v3-btn-line w-full"
                        type="button"
                        @click="resendLink"
                    >
                        {{ form.processing ? t('auth.sending') : resendButtonLabel }}
                    </button>

                    <button
                        class="v3-link self-center"
                        type="button"
                        @click="changeEmail"
                    >
                        {{ t('auth.useAnotherEmail') }}
                    </button>

                    <p v-if="formError || error" class="auth-note v3-pastel v3-peach" role="alert">
                        {{ formError || error }}
                    </p>
                </template>

                <template v-else>
                    <p v-if="error" class="auth-note v3-pastel v3-peach" role="alert">
                        {{ error }}
                    </p>

                    <p v-if="formError" class="auth-note v3-pastel v3-peach" role="alert">
                        {{ formError }}
                    </p>

                    <div class="v3-field">
                        <label for="email">{{ t('auth.email') }}</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            name="email"
                            class="v3-input"
                            autocomplete="email"
                            required
                            autofocus
                            :placeholder="t('auth.magicLinkEmailPlaceholder')"
                        />
                    </div>

                    <div class="flex flex-col gap-1">
                        <p class="v3-label m-0">{{ t('auth.magicLinkNextTitle') }}</p>
                        <p class="v3-muted m-0 text-[15px]">{{ t('auth.magicLinkRegisterWhatNext') }}</p>
                    </div>

                    <button
                        :disabled="form.processing"
                        class="v3-btn v3-btn-ink auth-main w-full"
                        type="submit"
                    >
                        {{ form.processing ? t('auth.sending') : t('auth.sendMagicLink') }}
                    </button>

                    <p class="v3-field-hint m-0">
                        {{ t('auth.magicLinkHint') }}
                    </p>

                    <div class="auth-or" role="separator">
                        <span class="v3-small v3-muted">{{ t('auth.orContinueWith') }}</span>
                    </div>

                    <a
                        :href="withIosSource(googleUrl)"
                        class="v3-btn v3-btn-line w-full"
                        @click="handleGoogleLogin"
                    >
                        <svg class="h-5 w-5 flex-none" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4" />
                            <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853" />
                            <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05" />
                            <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335" />
                        </svg>
                        {{ t('auth.continueWithGoogle') }}
                    </a>

                    <p v-if="isIosApp" class="v3-field-hint m-0 text-center">
                        {{ t('auth.googleExternalHint', 'Google sign-in opens in your browser due to Google security policy.') }}
                    </p>
                </template>
            </form>

            <p v-if="!showSuccessState" class="v3-muted m-0 flex flex-wrap items-center gap-x-2 text-[15px]">
                {{ t('auth.haveAccount') }}
                <Link href="/login" class="v3-link">
                    {{ t('auth.signInHere') }}
                </Link>
            </p>
        </div>
    </GuestLayout>
</template>

<style scoped>
/* A status or error line on a pastel: smaller than a tile. */
.auth-note {
    margin: 0;
    border-radius: 18px;
    padding: 12px 16px;
    font-size: 15px;
    line-height: 1.35;
    font-weight: 600;
}

/* The one main action of the page. */
.auth-main { min-height: 52px; }

/* "or": a hairline with the word in the middle. */
.auth-or {
    display: flex;
    align-items: center;
    gap: 12px;
}

.auth-or::before,
.auth-or::after {
    content: '';
    flex: 1;
    border-top: 1px solid rgb(var(--v3-line));
}
</style>
