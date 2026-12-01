<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import V3PageHeader from '@/Components/V3/V3PageHeader.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    isGoogleUser: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <Head :title="t('v3.profile.title', 'Profile')" />

    <AppLayout look="v3">
        <div class="v3 v3-page">
            <V3PageHeader
                :eyebrow="t('settings.kicker')"
                :title="t('v3.profile.title', 'Profile')"
                :description="t('v3.profile.lead', 'Update your account details, password, and account access.')"
            />

            <div class="flex max-w-3xl flex-col gap-4">
                <div class="v3-card p-5 sm:p-6">
                    <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                    />
                </div>

                <div class="v3-card p-5 sm:p-6">
                    <UpdatePasswordForm />
                </div>

                <div class="v3-card p-5 sm:p-6">
                    <DeleteUserForm :is-google-user="isGoogleUser" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
