<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const form = useForm({
    email: '',
})

function submit() {
    // Ziggy route('password.email') turėtų būti globalus iš app.js
    form.post(route('password.email'), {
        onSuccess: () => form.reset('email'),
        preserveScroll: true,
    })
}
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.forgotPasswordTitle')" />

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h2">{{ t('auth.resetPassword') }}</h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.forgotHelp') }}
                </p>
            </header>

            <!-- The flash from the reset mail ("We have emailed your password reset link!"). -->
            <p
                v-if="$page.props.flash?.status"
                class="auth-note v3-pastel v3-mint"
                role="status"
                aria-live="polite"
            >
                {{ $page.props.flash.status }}
            </p>

            <form @submit.prevent="submit" class="v3-card flex flex-col gap-4 p-6">
                <div class="v3-field">
                    <label for="email">{{ t('auth.email') }}</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        class="v3-input"
                    />
                    <span v-if="form.errors.email" class="v3-field-error">
                        {{ form.errors.email }}
                    </span>
                </div>

                <button
                    type="submit"
                    class="v3-btn v3-btn-ink auth-main w-full"
                    :disabled="form.processing"
                >
                    <span v-if="form.processing">{{ t('auth.sending') }}</span>
                    <span v-else>{{ t('auth.sendLink') }}</span>
                </button>
            </form>

            <Link href="/login" class="v3-link self-start">
                {{ t('auth.backToLogin') }}
            </Link>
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
</style>
