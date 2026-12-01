<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import { useKidTone } from '@/composables/useKidTones'

const { t } = useI18n()
const kidTone = useKidTone()

const props = defineProps({
    open: { type: Boolean, default: false },
    kid: { type: Object, default: null },
    mode: {
        type: String,
        default: 'give',
        validator: (value) => ['give', 'take'].includes(value),
    },
})

const emit = defineEmits(['update:open', 'saved'])

const amount = ref(5)
const reason = ref('')
const loading = ref(false)
const error = ref('')
const isTakeMode = computed(() => props.mode === 'take')

// Reset form when modal opens
watch(() => props.open, (val) => {
    if (val) {
        amount.value = 5
        reason.value = ''
        error.value = ''
    }
})

function close() {
    emit('update:open', false)
}

async function submit() {
    if (!props.kid?.id || amount.value < 1) return

    loading.value = true
    error.value = ''

    const endpoint = isTakeMode.value
        ? `/children/${props.kid.id}/take-lemo`
        : `/children/${props.kid.id}/give-lemo`

    try {
        // Get CSRF token
        await window.axios.get('/sanctum/csrf-cookie', { withCredentials: true })

        const response = await window.axios.post(endpoint, {
            amount: amount.value,
            reason: reason.value || null,
        }, {
            withCredentials: true,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })

        emit('saved', {
            kidId: props.kid.id,
            amount: amount.value,
            kids: response.data?.kids || [],
        })
        close()
    } catch (e) {
        error.value = e?.response?.data?.message || t(`family.${props.mode}Lemo.error`)
    } finally {
        loading.value = false
    }
}

const presetAmounts = [1, 5, 10, 20, 50]
</script>

<template>
    <Teleport to="body">
        <Transition name="modal">
            <div
                v-if="open"
                class="hml-safe-overlay fixed inset-0 z-50 flex items-end justify-center overscroll-contain sm:items-center"
                role="dialog"
                aria-modal="true"
                aria-labelledby="give-lemo-title"
            >
                <!-- Backdrop -->
                <div class="v3-shade absolute inset-0" @click="close" />

                <!-- Modal -->
                <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-md">
                    <div class="v3-dialog-head">
                        <h2 id="give-lemo-title" class="v3-h3">
                            {{ t(`family.${props.mode}Lemo.title`) }}
                        </h2>
                        <button
                            type="button"
                            class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                            :aria-label="t('actions.close')"
                            @click="close"
                        >
                            <PixelIcon name="close" :size="14" />
                        </button>
                    </div>

                    <div class="v3-dialog-body">
                        <div
                            v-if="kid"
                            class="v3-pastel flex items-center gap-3 p-3.5"
                            :class="`v3-${kidTone(kid)}`"
                            style="border-radius: 20px"
                        >
                            <V3Avatar
                                v-if="kid.avatar_url"
                                :name="kid.name || ''"
                                :src="kid.avatar_url"
                                :tone="kidTone(kid)"
                                :size="40"
                            />
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="v3-label break-words">{{ kid.name }}</span>
                                <span class="v3-amt v3-num flex-wrap text-[14px] font-semibold">
                                    {{ t(`family.${props.mode}Lemo.currentBalance`) }}: {{ kid.balance || 0 }}<LemoIcon />
                                </span>
                            </div>
                        </div>

                        <div class="v3-field">
                            <label for="give-lemo-amount">{{ t(`family.${props.mode}Lemo.amount`) }}</label>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="preset in presetAmounts"
                                    :key="preset"
                                    type="button"
                                    class="v3-choice v3-amt v3-num"
                                    :class="{ 'v3-choice-on': amount === preset }"
                                    :aria-pressed="amount === preset ? 'true' : 'false'"
                                    @click="amount = preset"
                                >
                                    {{ preset }}<LemoIcon />
                                </button>
                            </div>

                            <input
                                id="give-lemo-amount"
                                v-model.number="amount"
                                type="number"
                                min="1"
                                max="10000"
                                class="v3-input"
                                :placeholder="t(`family.${props.mode}Lemo.customAmount`)"
                            >
                        </div>

                        <div class="v3-field">
                            <label for="give-lemo-reason">
                                {{ t(`family.${props.mode}Lemo.reason`) }}
                                <span class="v3-muted font-medium">({{ t('common.optional') }})</span>
                            </label>
                            <input
                                id="give-lemo-reason"
                                v-model="reason"
                                type="text"
                                class="v3-input"
                                :placeholder="t(`family.${props.mode}Lemo.reasonPlaceholder`)"
                            >
                        </div>

                        <p v-if="error" class="v3-field-error m-0" role="alert">{{ error }}</p>
                    </div>

                    <div class="v3-dialog-foot">
                        <button type="button" class="v3-btn v3-btn-line" @click="close">
                            {{ t('common.cancel') }}
                        </button>
                        <button
                            type="button"
                            class="v3-btn v3-btn-ink"
                            :disabled="loading || amount < 1"
                            :aria-busy="loading ? 'true' : undefined"
                            @click="submit"
                        >
                            {{ t(`family.${props.mode}Lemo.cta`, { amount }) }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.modal-enter-active,
.modal-leave-active {
    transition: opacity 0.2s ease;
}
.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}
</style>
