<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
});

// route() is a global from Ziggy; reading it here keeps the template to names the script defines.
const updateProfile = () => form.patch(route('profile.update'));
const verificationSendUrl = route('verification.send');
</script>

<template>
    <section class="flex flex-col gap-5">
        <header>
            <h2 class="v3-h3">
                {{ t('v3.profile.infoTitle', 'Profile Information') }}
            </h2>

            <p class="v3-muted m-0 mt-1 text-[15px]">
                {{ t('v3.profile.infoLead', "Update your account's profile information and email address.") }}
            </p>
        </header>

        <form
            @submit.prevent="updateProfile"
            class="flex flex-col gap-4"
        >
            <div class="v3-field">
                <label for="name">{{ t('settings.name') }}</label>

                <input
                    id="name"
                    type="text"
                    class="v3-input"
                    v-model="form.name"
                    required
                    autofocus
                    autocomplete="name"
                />

                <span v-show="form.errors.name" class="v3-field-error">{{ form.errors.name }}</span>
            </div>

            <div class="v3-field">
                <label for="email">{{ t('settings.email') }}</label>

                <input
                    id="email"
                    type="email"
                    class="v3-input"
                    v-model="form.email"
                    required
                    autocomplete="username"
                />

                <span v-show="form.errors.email" class="v3-field-error">{{ form.errors.email }}</span>
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null" class="flex flex-col items-start gap-1">
                <p class="m-0 text-[15px] font-medium">
                    {{ t('v3.profile.emailUnverified', 'Your email address is unverified.') }}
                </p>
                <Link
                    :href="verificationSendUrl"
                    method="post"
                    as="button"
                    class="v3-link"
                >
                    {{ t('auth.resendVerification') }}
                </Link>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="rounded-2xl px-4 py-3 text-[15px] font-semibold v3-pastel v3-mint"
                    role="status"
                >
                    {{ t('auth.verifyEmailResent') }}
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-4">
                <button type="submit" class="v3-btn v3-btn-ink" :disabled="form.processing">
                    {{ t('common.save') }}
                </button>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="v3-small v3-muted m-0"
                        role="status"
                    >
                        {{ t('v3.profile.saved', 'Saved.') }}
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
