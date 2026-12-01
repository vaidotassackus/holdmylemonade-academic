<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    email: { type: String, required: true },
    token: { type: String, required: true },
})

// Fallback: read email from URL if prop is empty (some Android WebViews have issues with Inertia props)
function getEmailFromUrl() {
    if (typeof window === 'undefined') return ''
    const params = new URLSearchParams(window.location.search)
    return params.get('email') || ''
}

const resolvedEmail = props.email || getEmailFromUrl()

const form = useForm({
    token: props.token,
    email: resolvedEmail,
    password: '',
    password_confirmation: '',
})

const showPassword = ref(false)
const showPasswordConfirm = ref(false)

function submit() {
    const postUrl = typeof route === 'function' ? route('password.store') : '/reset-password'
    form.post(postUrl, {
        preserveScroll: true,
        onFinish: () => form.reset('password', 'password_confirmation'),
    })
}

onMounted(() => {
    const el = document.getElementById('password')
    if (el) el.focus()
})
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.resetSetTitle')" />

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h2">{{ t('auth.resetSetHeading') }}</h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.resetSetLead') }}
                </p>
            </header>

            <form @submit.prevent="submit" class="v3-card flex flex-col gap-4 p-6">
                <div class="v3-field">
                    <label for="email">{{ t('auth.email') }}</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        readonly
                        class="v3-input auth-readonly"
                    />
                    <span v-if="form.errors.email" class="v3-field-error">
                        {{ form.errors.email }}
                    </span>
                </div>

                <div class="v3-field">
                    <div class="flex items-center justify-between gap-3">
                        <label class="v3-field-label" for="password">{{ t('auth.newPassword') }}</label>
                        <button
                            type="button"
                            class="v3-link auth-toggle"
                            @click="showPassword = !showPassword"
                        >
                            {{ showPassword ? t('auth.hidePassword') : t('auth.showPassword') }}
                        </button>
                    </div>
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        class="v3-input"
                        autocomplete="new-password"
                        required
                    />
                    <span v-if="form.errors.password" class="v3-field-error">
                        {{ form.errors.password }}
                    </span>
                </div>

                <div class="v3-field">
                    <div class="flex items-center justify-between gap-3">
                        <label class="v3-field-label" for="password_confirmation">{{ t('auth.passwordConfirm') }}</label>
                        <button
                            type="button"
                            class="v3-link auth-toggle"
                            @click="showPasswordConfirm = !showPasswordConfirm"
                        >
                            {{ showPasswordConfirm ? t('auth.hidePassword') : t('auth.showPassword') }}
                        </button>
                    </div>
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        :type="showPasswordConfirm ? 'text' : 'password'"
                        class="v3-input"
                        autocomplete="new-password"
                        required
                    />
                    <span v-if="form.errors.password_confirmation" class="v3-field-error">
                        {{ form.errors.password_confirmation }}
                    </span>
                </div>

                <input type="hidden" v-model="form.token" />

                <button
                    type="submit"
                    class="v3-btn v3-btn-ink auth-main w-full"
                    :disabled="form.processing"
                >
                    <span v-if="form.processing">{{ t('auth.saving') }}</span>
                    <span v-else>{{ t('auth.confirmNewPassword') }}</span>
                </button>

                <p class="v3-field-hint m-0">
                    {{ t('auth.passwordRequirements') }}
                </p>
            </form>
        </div>
    </GuestLayout>
</template>

<style scoped>
/* The one main action of the page. */
.auth-main { min-height: 52px; }

/* Show or hide the password: a small text action next to the label. */
.auth-toggle { min-height: 44px; font-size: 14px; }

/* The address comes from the link and cannot be changed here. */
.auth-readonly { color: rgb(var(--v3t-muted)); }
</style>
