<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Modal from '@/Components/Modal.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    subjectTitle: {
        type: String,
        default: '',
    },
    busy: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits(['close', 'confirm'])
const selectedCode = ref('')
const customReason = ref('')

const choices = computed(() => [
    { code: 'not_now', label: t('rejectionModal.notNow') },
    { code: 'choose_another', label: t('rejectionModal.chooseAnother') },
    { code: 'talk_together', label: t('rejectionModal.talkTogether') },
    { code: 'custom', label: t('rejectionModal.custom') },
])
const canSubmit = computed(() => {
    if (!selectedCode.value || props.busy) return false
    if (selectedCode.value === 'custom') return customReason.value.trim().length > 0
    return true
})

watch(() => props.show, (show) => {
    if (!show) return
    selectedCode.value = ''
    customReason.value = ''
})

function close() {
    if (!props.busy) emit('close')
}

function confirm() {
    if (!canSubmit.value) return

    emit('confirm', {
        rejection_reason_code: selectedCode.value,
        rejection_reason: selectedCode.value === 'custom' ? customReason.value.trim() : null,
    })
}
</script>

<template>
    <Modal
        :show="show"
        max-width="md"
        look="v3"
        :closeable="!busy"
        @close="close"
    >
        <header class="v3-dialog-head">
            <div class="flex min-w-0 flex-col gap-1.5">
                <h2 class="v3-h3">{{ t('rejectionModal.title') }}</h2>
                <p v-if="subjectTitle" class="m-0 truncate text-base font-bold">{{ subjectTitle }}</p>
                <p class="v3-muted m-0 text-[15px]">{{ t('rejectionModal.lead') }}</p>
            </div>
            <button
                type="button"
                class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                :aria-label="t('actions.close')"
                :title="t('actions.close')"
                :disabled="busy"
                @click="close"
            >
                <PixelIcon name="close" :size="14" />
            </button>
        </header>

        <div class="v3-dialog-body">
            <div class="grid gap-2 sm:grid-cols-2">
                <button
                    v-for="choice in choices"
                    :key="choice.code"
                    type="button"
                    class="v3-choice"
                    :class="{ 'v3-choice-on': selectedCode === choice.code }"
                    :aria-pressed="selectedCode === choice.code ? 'true' : 'false'"
                    @click="selectedCode = choice.code"
                >
                    {{ choice.label }}
                </button>
            </div>

            <textarea
                v-if="selectedCode === 'custom'"
                v-model="customReason"
                rows="3"
                maxlength="280"
                class="v3-input resize-none"
                :placeholder="t('rejectionModal.placeholder')"
                :aria-label="t('rejectionModal.placeholder')"
            />
        </div>

        <footer class="v3-dialog-foot">
            <button type="button" class="v3-btn v3-btn-line" :disabled="busy" @click="close">
                {{ t('actions.cancel') }}
            </button>
            <button type="button" class="v3-btn v3-btn-ink" :disabled="!canSubmit" @click="confirm">
                {{ busy ? t('auth.saving') : t('rejectionModal.confirm') }}
            </button>
        </footer>
    </Modal>
</template>
