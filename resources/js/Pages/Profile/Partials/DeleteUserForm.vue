<script setup>
import Modal from '@/Components/Modal.vue';
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    isGoogleUser: {
        type: Boolean,
        default: false,
    },
});

const confirmingUserDeletion = ref(false);
const passwordInput = ref(null);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;

    if (!props.isGoogleUser) {
        nextTick(() => passwordInput.value?.focus());
    }
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => {
            if (!props.isGoogleUser) {
                passwordInput.value?.focus();
            }
        },
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="flex flex-col items-start gap-5">
        <header>
            <h2 class="v3-h3 v3-danger">
                {{ t('settings.deleteTitle') }}
            </h2>

            <p class="v3-muted m-0 mt-1 text-[15px]">
                {{ t('settings.deleteDescription') }}
            </p>
        </header>

        <button type="button" class="v3-btn v3-btn-line v3-danger" @click="confirmUserDeletion">
            {{ t('settings.deleteTitle') }}
        </button>

        <Modal :show="confirmingUserDeletion" look="v3" @close="closeModal">
            <div class="v3-dialog-head">
                <h2 class="v3-h3">
                    {{ t('settings.deleteConfirm') }}
                </h2>
            </div>

            <div class="v3-dialog-body">
                <p class="v3-muted m-0 text-[15px]">
                    {{ t('settings.deleteDescription') }}
                    <template v-if="!isGoogleUser">
                        {{ t('v3.profile.deletePasswordPrompt', 'Please enter your password to confirm you would like to permanently delete your account.') }}
                    </template>
                </p>

                <div v-if="!isGoogleUser" class="v3-field">
                    <label for="delete_account_password" class="sr-only">{{ t('auth.password') }}</label>

                    <input
                        id="delete_account_password"
                        ref="passwordInput"
                        v-model="form.password"
                        type="password"
                        class="v3-input"
                        autocomplete="current-password"
                        :placeholder="t('auth.password')"
                        @keyup.enter="deleteUser"
                    />

                    <span v-show="form.errors.password" class="v3-field-error">
                        {{ form.errors.password }}
                    </span>
                </div>
            </div>

            <div class="v3-dialog-foot">
                <button type="button" class="v3-btn v3-btn-line" @click="closeModal">
                    {{ t('common.cancel') }}
                </button>

                <button
                    type="button"
                    class="v3-btn v3-btn-line v3-danger"
                    :disabled="form.processing"
                    @click="deleteUser"
                >
                    {{ t('settings.deleteTitle') }}
                </button>
            </div>
        </Modal>
    </section>
</template>
