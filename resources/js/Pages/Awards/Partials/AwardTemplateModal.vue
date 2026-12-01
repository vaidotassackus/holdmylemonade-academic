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
const priceLemo   = ref(1)
const isShared    = ref(true)

const submitting  = ref(false)
const errorMsg    = ref('')

const isEdit = computed(() => !!props.template?.id)

/* ---------------- helpers ---------------- */
function resetForm () {
    title.value       = ''
    description.value = ''
    priceLemo.value   = 1
    isShared.value    = true
    errorMsg.value    = ''
}

function fillFromTemplate () {
    if (!props.template) {
        resetForm()
        return
    }
    title.value       = props.template.title ?? ''
    description.value = props.template.description ?? ''
    priceLemo.value   = Number(props.template.price_lemo ?? 1) || 1
}

/* ---------------- CSRF (strict, kaip awards puslapyje) ---------------- */
async function fetchCsrfStrict () {
    await axios.get('/sanctum/csrf-cookie', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    const r = await axios.get('/_csrf-json', {
        withCredentials: true,
        headers: { 'Cache-Control': 'no-cache' },
    })
    return r?.data?.token || ''
}
function readXsrfCookie () {
    try {
        const raw = (document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch { return '' }
}
function authHeaders(sessionCsrf, xsrfFromCookie) {
    return {
        'Cache-Control': 'no-cache',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': sessionCsrf,
        'X-XSRF-TOKEN': xsrfFromCookie,
    }
}

/* ---------------- open/close + ESC ---------------- */
function closeModal () {
    emit('update:open', false)
    emit('close')
}

function handleKeydown (e) {
    if (e.key === 'Escape') {
        e.stopPropagation()
        closeModal()
    }
}

watch(
    () => props.open,
    (val) => {
        if (val) {
            fillFromTemplate()
            window.addEventListener('keydown', handleKeydown)
        } else {
            window.removeEventListener('keydown', handleKeydown)
        }
    }
)

onMounted(() => {
    if (props.open) {
        window.addEventListener('keydown', handleKeydown)
    }
})
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown)
})

/* ---------------- submit ---------------- */
async function saveTemplate () {
    if (!title.value.trim() || (Number(priceLemo.value) || 0) < 1) {
        errorMsg.value = t('awards.templates.form.enterTitle')
        return
    }

    submitting.value = true
    errorMsg.value   = ''

    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()
        const payload = {
            title:       title.value.trim(),
            description: (description.value || '').trim() || null,
            price_lemo:  Number(priceLemo.value) || 1,
            is_shared:   isShared.value ? 1 : 0,
            _token:      sessionCsrf,
        }

        if (isEdit.value) {
            await axios.put(
                `/award-templates/${props.template.id}/update-web`,
                payload,
                { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) }
            )
        } else {
            await axios.post(
                '/award-templates/create-web',
                payload,
                { withCredentials: true, headers: authHeaders(sessionCsrf, xsrfFromCookie) }
            )
        }

        emit('saved')
        closeModal()
    } catch (e) {
        errorMsg.value =
            e?.response?.data?.message ||
            e?.response?.data?.errors?.title?.[0] ||
            e?.response?.data?.errors?.price_lemo?.[0] ||
            t('awards.templates.toast.saveError')
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <div
        v-if="open"
        class="hml-safe-overlay v3-shade fixed inset-0 z-50 flex items-end sm:items-center justify-center"
        role="dialog"
        aria-modal="true"
        aria-labelledby="award-template-title"
        @click.self="closeModal"
    >
        <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-md">
            <div class="v3-dialog-head">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h2 id="award-template-title" class="v3-h3">
                        {{ isEdit ? t('awards.templates.modal.editTitle') : t('awards.templates.modal.newTitle') }}
                    </h2>
                    <p class="v3-muted m-0 text-[15px]">{{ t('awards.templates.modal.lead') }}</p>
                </div>
                <button
                    type="button"
                    class="v3-btn v3-btn-soft v3-btn-round shrink-0"
                    :aria-label="t('actions.close')"
                    @click="closeModal"
                >
                    <PixelIcon name="close" :size="14" />
                </button>
            </div>

            <div class="v3-dialog-body">
                <div class="v3-field">
                    <label for="award-template-name">{{ t('awards.templates.form.titleLabel') }} *</label>
                    <input
                        id="award-template-name"
                        v-model="title"
                        class="v3-input"
                        :placeholder="t('awards.templates.form.titlePlaceholder')"
                    >
                </div>

                <div class="v3-field">
                    <label for="award-template-description">
                        {{ t('awards.templates.form.descriptionLabel') }}
                        <span class="v3-muted font-medium">({{ t('common.optional') }})</span>
                    </label>
                    <textarea
                        id="award-template-description"
                        v-model="description"
                        rows="3"
                        class="v3-input"
                        :placeholder="t('awards.templates.form.descriptionPlaceholder')"
                    />
                </div>

                <div class="v3-field">
                    <label for="award-template-price">{{ t('awards.templates.form.priceLabel') }} *</label>
                    <input
                        id="award-template-price"
                        v-model.number="priceLemo"
                        type="number"
                        min="1"
                        class="v3-input"
                        :placeholder="t('awards.templates.form.pricePlaceholder')"
                    >
                </div>

                <p v-if="errorMsg" class="v3-field-error m-0" role="alert">{{ errorMsg }}</p>
            </div>

            <div class="v3-dialog-foot">
                <button type="button" class="v3-btn v3-btn-line" @click="closeModal">
                    {{ t('actions.cancel') }}
                </button>
                <button
                    type="button"
                    class="v3-btn v3-btn-ink"
                    :disabled="submitting || !title.trim() || (Number(priceLemo) || 0) < 1"
                    @click="saveTemplate"
                >
                    {{ submitting ? t('auth.saving') : (isEdit ? t('common.save') : t('actions.create')) }}
                </button>
            </div>
        </div>
    </div>
</template>
