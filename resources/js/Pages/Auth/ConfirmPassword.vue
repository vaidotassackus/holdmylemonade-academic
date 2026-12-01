<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { ref } from 'vue'

const { t } = useI18n()
const showPassword = ref(false)

const form = useForm({
    password: '',
})

function submit() {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    })
}
</script>

<template>
    <GuestLayout look="v3">
        <Head :title="t('auth.confirmPasswordTitle')" />

        <div class="v3 flex flex-col gap-5 pb-4 pt-2">
            <header class="flex flex-col gap-3">
                <h1 class="v3-h2">{{ t('auth.confirmPasswordTitle') }}</h1>
                <p class="v3-muted m-0 text-[17px]">
                    {{ t('auth.confirmPasswordText') }}
                </p>
            </header>

            <form @submit.prevent="submit" class="v3-card flex flex-col gap-4 p-6">
                <div class="v3-field">
                    <div class="flex items-center justify-between gap-3">
                        <label class="v3-field-label" for="password">{{ t('auth.password') }}</label>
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
                        autocomplete="current-password"
                        required
                        autofocus
                    />
                    <span v-show="form.errors.password" class="v3-field-error">
                        {{ form.errors.password }}
                    </span>
                </div>

                <button
                    type="submit"
                    class="v3-btn v3-btn-ink auth-main w-full"
                    :disabled="form.processing"
                >
                    {{ t('auth.confirm') }}
                </button>
            </form>
        </div>
    </GuestLayout>
</template>

<style scoped>
/* The one main action of the page. */
.auth-main { min-height: 52px; }

/* Show or hide the password: a small text action next to the label. */
.auth-toggle { min-height: 44px; font-size: 14px; }
</style>
