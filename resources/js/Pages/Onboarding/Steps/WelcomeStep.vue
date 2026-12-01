<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    roleInFamily: { type: String, default: 'other' },
    isGoogleUser: { type: Boolean, default: false },
})

const emit = defineEmits(['next', 'skip'])

const selectedRole = ref(props.roleInFamily)

const roles = [
    { value: 'father', labelKey: 'roles.father' },
    { value: 'mother', labelKey: 'roles.mother' },
    { value: 'guardian', labelKey: 'roles.guardian' },
    { value: 'other', labelKey: 'roles.other' },
]

function handleNext() {
    if (selectedRole.value !== props.roleInFamily) {
        router.post('/onboarding/role', { role_in_family: selectedRole.value }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => emit('next'),
        })
    } else {
        emit('next')
    }
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col items-center gap-4 text-center">
            <span class="v3-pill v3-pastel v3-lemon">{{ t('onboarding.welcome.badge') }}</span>
            <LedDisplay show="lemo" :size="120" />
            <h1 class="v3-h1">{{ t('onboarding.welcome.title') }}</h1>
            <p class="v3-muted m-0 text-lg">{{ t('onboarding.welcome.subtitle') }}</p>
        </div>

        <div class="v3-field">
            <span id="onboarding-role-label" class="v3-field-label">{{ t('auth.familyRole') }}</span>
            <div class="grid grid-cols-2 gap-2" role="group" aria-labelledby="onboarding-role-label">
                <button
                    v-for="role in roles"
                    :key="role.value"
                    type="button"
                    class="v3-choice text-center"
                    :class="{ 'v3-choice-on': selectedRole === role.value }"
                    :aria-pressed="selectedRole === role.value ? 'true' : 'false'"
                    @click="selectedRole = role.value"
                >
                    {{ t(role.labelKey) }}
                </button>
            </div>
        </div>

        <!-- How it works -->
        <div class="v3-card overflow-hidden">
            <div class="v3-li items-start">
                <span class="v3-icon-tile v3-pastel v3-sky"><PixelIcon name="check" :size="20" /></span>
                <div class="min-w-0">
                    <p class="v3-eyebrow m-0">{{ t('onboarding.welcome.stepBadge', { step: 1 }) }}</p>
                    <h3 class="v3-label m-0 mt-1">{{ t('onboarding.welcome.step1Title') }}</h3>
                    <p class="v3-small v3-muted m-0 mt-1">{{ t('onboarding.welcome.step1Desc') }}</p>
                </div>
            </div>
            <div class="v3-li items-start">
                <span class="v3-icon-tile v3-pastel v3-lemon"><LemoIcon class="h-6 w-6" /></span>
                <div class="min-w-0">
                    <p class="v3-eyebrow m-0">{{ t('onboarding.welcome.stepBadge', { step: 2 }) }}</p>
                    <h3 class="v3-label m-0 mt-1">{{ t('onboarding.welcome.step2Title') }}</h3>
                    <p class="v3-small v3-muted m-0 mt-1">{{ t('onboarding.welcome.step2Desc') }}</p>
                </div>
            </div>
            <div class="v3-li items-start">
                <span class="v3-icon-tile v3-pastel v3-berry"><PixelIcon name="gift" :size="20" /></span>
                <div class="min-w-0">
                    <p class="v3-eyebrow m-0">{{ t('onboarding.welcome.stepBadge', { step: 3 }) }}</p>
                    <h3 class="v3-label m-0 mt-1">{{ t('onboarding.welcome.step3Title') }}</h3>
                    <p class="v3-small v3-muted m-0 mt-1">{{ t('onboarding.welcome.step3Desc') }}</p>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="flex flex-col items-center gap-2">
            <button
                type="button"
                class="v3-btn v3-btn-ink w-full min-h-[56px]"
                @click="handleNext"
            >
                {{ t('onboarding.welcome.getStarted') }}
            </button>

            <button type="button" class="v3-link" @click="emit('skip')">
                {{ t('onboarding.skipForNow') }}
            </button>
        </div>
    </div>
</template>
