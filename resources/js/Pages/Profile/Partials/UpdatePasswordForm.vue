<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const passwordInput = ref(null);
const currentPasswordInput = ref(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
                passwordInput.value.focus();
            }
            if (form.errors.current_password) {
                form.reset('current_password');
                currentPasswordInput.value.focus();
            }
        },
    });
};
</script>

<template>
    <section class="flex flex-col gap-5">
        <header>
            <h2 class="v3-h3">
                {{ t('settings.updatePassword') }}
            </h2>

            <p class="v3-muted m-0 mt-1 text-[15px]">
                {{ t('v3.profile.passwordLead', 'Ensure your account is using a long, random password to stay secure.') }}
            </p>
        </header>

        <form @submit.prevent="updatePassword" class="flex flex-col gap-4">
            <div class="v3-field">
                <label for="current_password">{{ t('settings.currentPassword') }}</label>

                <input
                    id="current_password"
                    ref="currentPasswordInput"
                    v-model="form.current_password"
                    type="password"
                    class="v3-input"
                    autocomplete="current-password"
                />

                <span v-show="form.errors.current_password" class="v3-field-error">
                    {{ form.errors.current_password }}
                </span>
            </div>

            <div class="v3-field">
                <label for="password">{{ t('settings.newPassword') }}</label>

                <input
                    id="password"
                    ref="passwordInput"
                    v-model="form.password"
                    type="password"
                    class="v3-input"
                    autocomplete="new-password"
                />

                <span v-show="form.errors.password" class="v3-field-error">
                    {{ form.errors.password }}
                </span>
            </div>

            <div class="v3-field">
                <label for="password_confirmation">{{ t('settings.confirmNewPassword') }}</label>

                <input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="v3-input"
                    autocomplete="new-password"
                />

                <span v-show="form.errors.password_confirmation" class="v3-field-error">
                    {{ form.errors.password_confirmation }}
                </span>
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
