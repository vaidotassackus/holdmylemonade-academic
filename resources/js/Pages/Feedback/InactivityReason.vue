<script setup>
// The page behind the one-click answers in the re-engagement email. Opening it
// posts the answer; a mail scanner that only fetches the link answers nothing.
import { computed, onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import logo from '../../images/logo.svg?url'

const { t } = useI18n()

const props = defineProps({
    reason: { type: String, required: true },
    recorded: { type: Boolean, default: false },
})

const sending = ref(false)
const answer = computed(() => t(`feedback.inactivity.reasons.${props.reason}`))

function send() {
    if (sending.value || props.recorded) return
    sending.value = true
    router.post('/feedback/inactivity', {}, {
        preserveScroll: true,
        onFinish: () => {
            sending.value = false
        },
    })
}

onMounted(send)
</script>

<template>
    <div class="v3 v3-ground flex min-h-screen flex-col items-center justify-center px-6 text-center">
        <div class="flex max-w-md flex-col items-center gap-5">
            <img :src="logo" alt="Hold My Lemonade" class="w-auto" />
            <LedDisplay v-if="recorded" show="check" :size="96" />
            <h1 class="v3-h1">{{ recorded ? t('feedback.inactivity.thanksTitle') : t('feedback.inactivity.sendingTitle') }}</h1>
            <p class="v3-muted m-0 text-[18px] leading-[1.55]">
                {{ t('feedback.inactivity.yourAnswer', { answer }) }}
            </p>
            <p v-if="recorded" class="v3-muted m-0 text-[16px] leading-[1.55]">{{ t('feedback.inactivity.thanksBody') }}</p>
            <button v-else type="button" class="v3-btn v3-btn-ink min-h-[52px]" :disabled="sending" @click="send">
                {{ t('feedback.inactivity.send') }}
            </button>
            <a href="/app" class="v3-link">{{ t('feedback.inactivity.openApp') }}</a>
        </div>
    </div>
</template>
