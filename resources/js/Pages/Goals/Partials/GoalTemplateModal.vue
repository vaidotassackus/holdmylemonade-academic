<script setup>
import { ref, watch, computed, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    open: { type: Boolean, default: false },
    // jei yra template → edit, jei null → create
    template: { type: Object, default: null }
})

const emit = defineEmits(['update:open', 'close', 'saved'])

/* ---------------- local state ---------------- */
const title       = ref('')
const description = ref('')
const targetLemo  = ref(1)
// UI neberodom, bet logiškai šablonai vistiek „shared“
const submitting  = ref(false)
const errorMsg    = ref('')

const isEdit = computed(() => !!props.template?.id)

/* ---------------- helpers ---------------- */
function resetForm () {
    title.value       = ''
    description.value = ''
    targetLemo.value  = 1
    errorMsg.value    = ''
}

function fillFromTemplate () {
    if (!props.template) {
        resetForm()
        return
    }

    title.value       = props.template.title ?? ''
    description.value = props.template.description ?? ''
    targetLemo.value  = Number(props.template.target_lemo ?? 1)
}

/* ---------------- watch open ---------------- */
watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return
        errorMsg.value = ''
        submitting.value = false

        if (props.template) {
            fillFromTemplate()
        } else {
            resetForm()
        }
    }
)

/* ---------------- close ---------------- */
function closeModal () {
    if (submitting.value) return
    emit('update:open', false)
    emit('close')
}

/* esc klavišas */
function onKeydown (e) {
    if (e.key === 'Escape' && props.open && !submitting.value) {
        closeModal()
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

/* ---------------- toast ---------------- */
function toast (message, type = 'success') {
    if (!message) return
    const el = document.createElement('div')
    el.className =
        'fixed bottom-6 left-1/2 -translate-x-1/2 z-[100] px-4 py-2 rounded-xl shadow-lg text-white ' +
        (type === 'error' ? 'bg-red-600' : 'bg-emerald-600')
    el.textContent = message
    document.body.appendChild(el)
    setTimeout(() => el.remove(), 2200)
}

/* ---------------- CSRF ---------------- */
async function ensureCsrf () {
    try {
        await axios.get('/sanctum/csrf-cookie', {
            withCredentials: true,
            headers: { 'Cache-Control': 'no-cache' }
        })
    } catch (e) {}
}

/* ---------------- submit ---------------- */
async function submit () {
    if (submitting.value) return

    if (!title.value.trim()) {
        errorMsg.value = t('validation.enterTitle')
        return
    }
    const tl = Number(targetLemo.value || 0)
    if (!Number.isFinite(tl) || tl < 1) {
        errorMsg.value = t('newGoal.minLemoHint') || 'Mažiausiai 1 Lemo.'
        return
    }

    submitting.value = true
    errorMsg.value = ''

    try {
        await ensureCsrf()

        const payload = {
            title: title.value.trim(),
            description: description.value?.trim() || null,
            target_lemo: tl,
            // neberodom checkbox, bet vis tiek siunčiam true
            is_shared: true
        }

        let resp
        if (isEdit.value) {
            // PUT /goal-templates/{template}/update-web
            resp = await axios.put(
                `/goal-templates/${props.template.id}/update-web`,
                payload,
                { withCredentials: true }
            )
            toast(t('goals.templates.toast.updated'))
        } else {
            // POST /goal-templates/store-web
            resp = await axios.post(
                '/goal-templates/store-web',
                payload,
                { withCredentials: true }
            )
            toast(t('goals.templates.toast.created'))
        }

        const savedTemplate = resp?.data?.template ?? resp?.data ?? payload

        emit('saved', savedTemplate)
        emit('update:open', false)
        emit('close')
    } catch (e) {
        const r = e?.response
        const firstValidation =
            r?.data?.errors?.title?.[0] ||
            r?.data?.errors?.target_lemo?.[0]

        const msg =
            r?.data?.message ||
            firstValidation ||
            t('goals.templates.toast.saveFailed')

        errorMsg.value = msg
        toast(msg, 'error')
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <div
        v-if="open"
        class="hml-safe-overlay fixed inset-0 z-50 flex items-end sm:items-center justify-center overscroll-contain"
        aria-modal="true"
        aria-labelledby="goal-template-title"
        role="dialog"
    >
        <!-- backdrop -->
        <div class="v3-shade absolute inset-0" @click="closeModal" />

        <!-- modal -->
        <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-md">
            <div class="v3-dialog-head">
                <h2 id="goal-template-title" class="v3-h3">
                    {{ isEdit ? t('goals.templates.modalTitleEdit') : t('goals.templates.modalTitle') }}
                </h2>
                <button
                    type="button"
                    class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                    :disabled="submitting"
                    :aria-label="t('actions.close')"
                    @click="closeModal"
                >
                    <PixelIcon name="close" :size="14" />
                </button>
            </div>

            <form
                class="v3-dialog-body"
                autocomplete="off"
                novalidate
                @submit.prevent="submit"
            >
                <div class="v3-field">
                    <label for="goal-template-name">{{ t('newGoal.titleLabel') }}</label>
                    <input
                        id="goal-template-name"
                        v-model="title"
                        type="text"
                        class="v3-input"
                        :placeholder="t('newGoal.titlePlaceholder')"
                    >
                </div>

                <div class="v3-field">
                    <label for="goal-template-lemo">{{ t('newGoal.lemoLabel') }}</label>
                    <input
                        id="goal-template-lemo"
                        v-model.number="targetLemo"
                        type="number"
                        min="1"
                        class="v3-input"
                    >
                    <span class="v3-field-hint">{{ t('newGoal.minLemoHint') }}</span>
                </div>

                <div class="v3-field">
                    <label for="goal-template-description">{{ t('newGoal.descriptionLabel') }}</label>
                    <textarea
                        id="goal-template-description"
                        v-model="description"
                        rows="3"
                        class="v3-input"
                        :placeholder="t('newGoal.descriptionPlaceholder')"
                    />
                </div>

                <p v-if="errorMsg" class="v3-field-error m-0" role="alert">{{ errorMsg }}</p>
            </form>

            <div class="v3-dialog-foot">
                <button type="button" class="v3-btn v3-btn-line" :disabled="submitting" @click="closeModal">
                    {{ t('actions.cancel') }}
                </button>
                <button
                    type="button"
                    class="v3-btn v3-btn-ink"
                    :disabled="submitting || !title.trim() || (Number(targetLemo) || 0) < 1"
                    :aria-busy="submitting ? 'true' : undefined"
                    @click="submit"
                >
                    {{ t('goals.templates.saveButton') }}
                </button>
            </div>
        </div>
    </div>
</template>
