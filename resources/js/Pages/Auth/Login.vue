<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isIosInApp } from '@/utils/isIosInApp'
import { isNativeApp } from '@/utils/isNativeApp'
import { getPasskeyAssertion, isBrowserPasskeySupported, isNativePasskeySupported } from '@/utils/passkeys'
import { clearAppBridgeToken } from '@/utils/appBridgeToken'
import { trackEvent } from '@/utils/analytics'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()
const page = usePage()

const props = defineProps({
    error: String,
    status: String,
})

const form = useForm({
    email: '',
    app: '',
    next: '',
})

const passwordForm = useForm({
    login: '',
    password: '',
})
const showPassword = ref(false)
const passkeyError = ref('')
const passkeyProcessing = ref(false)

const isIosApp = typeof window !== 'undefined' ? isIosInApp() : false
const hasCapBrowser = typeof window !== 'undefined'
    ? !!window?.Capacitor?.Plugins?.Browser?.open
    : false
const isNative = typeof window !== 'undefined' ? (isNativeApp() || hasCapBrowser) : false
const nativePlatform = typeof window !== 'undefined'
    ? (window?.Capacitor?.getPlatform?.() || (isIosApp ? 'ios' : 'android'))
    : null
const hasNativePasskey = ref(false)
const hasBrowserPasskey = ref(false)
let passkeySupportRetryTimer = null

function translateFlashMessage(message) {
    if (typeof message !== 'string' || message === '') return ''
    if (/^auth\.[A-Za-z0-9_.-]+$/.test(message)) return t(message)
    return message
}

const successMessage = computed(() => translateFlashMessage(props.status || page.props?.flash?.success || ''))
const formError = computed(() => form.errors.email || page.props?.flash?.error || '')
const showPasskeyUi = computed(() => !isNative || hasNativePasskey.value || hasBrowserPasskey.value)
const isPasskeyAvailable = computed(() => hasNativePasskey.value || hasBrowserPasskey.value)
const passkeyUnavailableMessage = computed(() => {
    if (isNative && !hasNativePasskey.value && !hasBrowserPasskey.value) {
        return t(
            'auth.passkeyOpenInBrowser',
            'Passkey sign-in is not available inside the app. Open holdmylemonade.com in Safari and try again.',
        )
    }

    return t(
        'auth.passkeyNotSupported',
        'Passkey is not available on this device or browser yet.',
    )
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

function refreshPasskeySupport() {
    hasNativePasskey.value = isNativePasskeySupported('login')
    hasBrowserPasskey.value = isBrowserPasskeySupported()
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

function submit() {
    passkeyError.value = ''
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
            trackEvent('magic_link_requested', { source: 'login' }, { serverFallback: false })
        },
    })
}

function submitPasswordLogin() {
    passkeyError.value = ''
    passwordForm.post('/login', {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset('password')
            trackEvent('login_start', { source: 'password_fallback' }, { serverFallback: false })
        },
    })
}

function mapPasskeyError(error) {
    if (error?.name === 'NotAllowedError') {
        if (isNative && !hasNativePasskey.value && !hasBrowserPasskey.value) {
            return t(
                'auth.passkeyOpenInBrowser',
                'Passkey sign-in is not available inside the app. Open holdmylemonade.com in Safari and try again.',
            )
        }

        return t('auth.passkeyCancelled', 'Passkey sign-in was cancelled.')
    }

    if (
        error?.code === 'native_passkey_unavailable'
        || (typeof error?.message === 'string' && /current context/i.test(error.message))
    ) {
        return t(
            'auth.passkeyOpenInBrowser',
            'Passkey sign-in is not available inside the app. Open holdmylemonade.com in Safari and try again.',
        )
    }

    const fallback = t('auth.passkeyGenericError', 'Unable to sign in with passkey. Please try again.')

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

async function submitPasskeyLogin() {
    passkeyError.value = ''
    refreshPasskeySupport()

    if (!isPasskeyAvailable.value) {
        passkeyError.value = passkeyUnavailableMessage.value
        return
    }

    passkeyProcessing.value = true

    try {
        const optionsResponse = await axios.post('/auth/passkey/login/options', {}, {
            headers: { Accept: 'application/json' },
        })
        const assertion = await getPasskeyAssertion(optionsResponse?.data?.publicKey || {})

        if (!assertion) {
            throw new Error(t('auth.passkeyCancelled', 'Passkey sign-in was cancelled.'))
        }

        const verifyResponse = await axios.post('/auth/passkey/login/verify', assertion, {
            headers: { Accept: 'application/json' },
        })

        trackEvent('login_start', { source: 'passkey' }, { serverFallback: false })

        const redirectTo = verifyResponse?.data?.redirect || '/app'
        router.visit(redirectTo)
    } catch (error) {
        passkeyError.value = mapPasskeyError(error)
    } finally {
        passkeyProcessing.value = false
    }
}

onMounted(() => {
    clearAppBridgeToken()
    refreshPasskeySupport()

    if (!isNative || hasNativePasskey.value || hasBrowserPasskey.value) {
        return
    }

    let attempts = 0
    passkeySupportRetryTimer = window.setInterval(() => {
        attempts += 1
        refreshPasskeySupport()
        if (hasNativePasskey.value || hasBrowserPasskey.value || attempts >= 20) {
            window.clearInterval(passkeySupportRetryTimer)
            passkeySupportRetryTimer = null
        }
    }, 250)
})

onBeforeUnmount(() => {
    if (passkeySupportRetryTimer) {
        window.clearInterval(passkeySupportRetryTimer)
        passkeySupportRetryTimer = null
    }
})
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.titleLogin')">
            <meta name="robots" content="noindex, nofollow" />
        </Head>

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h1">
                    {{ t('auth.titleLogin') }}
                </h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.magicLinkLeadLogin') }}
                </p>
            </header>

            <p v-if="props.error" class="auth-note v3-pastel v3-peach" role="alert">
                {{ props.error }}
            </p>

            <p v-if="formError" class="auth-note v3-pastel v3-peach" role="alert">
                {{ formError }}
            </p>

            <p v-if="successMessage" class="auth-note v3-pastel v3-mint" role="status">
                {{ successMessage }}
            </p>

            <div class="v3-card flex flex-col gap-4 p-6">
                <div class="flex flex-col gap-3">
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
                        {{ t('auth.signWithGoogle', 'Sign with Google') }}
                    </a>

                    <button
                        v-if="showPasskeyUi"
                        type="button"
                        class="v3-btn v3-btn-line w-full"
                        :disabled="passkeyProcessing"
                        @click="submitPasskeyLogin"
                    >
                        <PixelIcon name="lock" :size="18" />
                        {{ t('auth.signWithPasskey', 'Sign with Passkey') }}
                    </button>
                </div>

                <p v-if="showPasskeyUi && passkeyError" class="auth-note v3-pastel v3-peach" role="alert">
                    {{ passkeyError }}
                </p>

                <p v-if="isIosApp" class="v3-field-hint m-0 text-center">
                    {{ t('auth.googleExternalHint', 'Google sign-in opens in your browser due to Google security policy.') }}
                </p>

                <p v-if="showPasskeyUi && !isPasskeyAvailable" class="v3-field-hint m-0 text-center">
                    {{ passkeyUnavailableMessage }}
                </p>

                <div class="auth-or" role="separator">
                    <span class="v3-small v3-muted">{{ t('auth.orContinueWith') }}</span>
                </div>

                <form @submit.prevent="submit" class="flex flex-col gap-4">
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
                </form>

                <div class="auth-or" role="separator">
                    <span class="v3-small v3-muted">{{ t('auth.orContinueWith') }}</span>
                </div>

                <form @submit.prevent="submitPasswordLogin" class="flex flex-col gap-4">
                    <p class="v3-muted m-0 text-[15px]">
                        {{ t('auth.passwordLoginHint', 'For existing accounts or kids without email: use email/username and password.') }}
                    </p>

                    <div class="v3-field">
                        <label for="kid_login">{{ t('auth.loginFieldLabel') }}</label>
                        <input
                            id="kid_login"
                            v-model="passwordForm.login"
                            type="text"
                            name="kid_login"
                            class="v3-input"
                            autocomplete="username"
                            required
                            :placeholder="t('auth.loginFieldPlaceholder')"
                        />
                        <span v-if="passwordForm.errors.login" class="v3-field-error" role="alert">
                            {{ passwordForm.errors.login }}
                        </span>
                    </div>

                    <div class="v3-field">
                        <div class="flex items-center justify-between gap-3">
                            <label class="v3-field-label" for="kid_password">{{ t('auth.password') }}</label>
                            <button
                                type="button"
                                class="v3-link auth-toggle"
                                @click="showPassword = !showPassword"
                            >
                                {{ showPassword ? t('auth.hidePassword') : t('auth.showPassword') }}
                            </button>
                        </div>
                        <input
                            id="kid_password"
                            v-model="passwordForm.password"
                            :type="showPassword ? 'text' : 'password'"
                            name="kid_password"
                            class="v3-input"
                            autocomplete="current-password"
                            required
                        />
                        <span v-if="passwordForm.errors.password" class="v3-field-error" role="alert">
                            {{ passwordForm.errors.password }}
                        </span>
                    </div>

                    <button
                        :disabled="passwordForm.processing"
                        type="submit"
                        class="v3-btn v3-btn-line w-full"
                    >
                        {{ t('auth.passwordSignIn', 'Sign in with password') }}
                    </button>

                    <Link href="/forgot-password" class="v3-link self-start">
                        {{ t('auth.forgot') }}
                    </Link>
                </form>
            </div>

            <p class="v3-muted m-0 flex flex-wrap items-center gap-x-2 text-[15px]">
                {{ t('auth.dontHaveAccount') }}
                <Link href="/register" class="v3-link">
                    {{ t('auth.registerHere') }}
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

/* Show or hide the password: a small text action next to the label. */
.auth-toggle { min-height: 44px; font-size: 14px; }
</style>
