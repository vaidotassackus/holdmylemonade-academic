<script setup>
import { computed } from 'vue'
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    status: { type: String, default: '' },
})

const form = useForm({})
function submit () {
    form.post(route('verification.send'), { preserveScroll: true })
}

const verificationLinkSent = computed(() => props.status === 'verification-link-sent')
// Ziggy's route() is global; read it here so the template only uses script names.
const logoutHref = route('logout')
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.verifyEmailTitle')" />

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h2">{{ t('auth.verifyEmailTitle') }}</h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.verifyEmailIntro') }}
                </p>
            </header>

            <p
                v-if="verificationLinkSent"
                class="auth-note v3-pastel v3-mint"
                role="status"
                aria-live="polite"
            >
                {{ t('auth.verifyEmailResent') }}
            </p>

            <form @submit.prevent="submit" class="v3-card flex flex-col gap-3 p-6">
                <button
                    type="submit"
                    class="v3-btn v3-btn-ink auth-main w-full"
                    :disabled="form.processing"
                >
                    {{ t('auth.resendVerification') }}
                </button>

                <Link
                    :href="logoutHref"
                    method="post"
                    as="button"
                    class="v3-link self-center"
                >
                    {{ t('menu.logout') }}
                </Link>
            </form>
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
