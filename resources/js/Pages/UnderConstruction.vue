<template>
    <div class="v3 v3-ground flex min-h-screen flex-col items-center justify-center px-6 text-center">
        <div class="flex max-w-md flex-col items-center gap-4">
            <img
                :src="logo"
                alt="Hold My Lemonade"
                class="w-auto"
            />
            <h1 class="v3-h1">{{ t('v3.underConstruction.title') }}</h1>
            <p class="v3-muted m-0 text-[18px] leading-[1.55]">
                {{ t('v3.underConstruction.body') }}
            </p>
        </div>

        <footer class="v3-muted mt-10 text-sm">
            &copy; {{ new Date().getFullYear() }} Hold My Lemonade
        </footer>
    </div>
</template>

<script setup>
// No props needed
import { useI18n } from 'vue-i18n'
import logo from '../images/logo.svg?url'

const { t } = useI18n()
</script>
