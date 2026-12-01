<script setup>
import { ref, watch, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'

const { t } = useI18n()

const props = defineProps({
    open: { type: Boolean, default: false },
    // gali būti null (kuriam naują) arba objektas su id (redaguojam)
    template: { type: Object, default: null }
})

const emit = defineEmits(['update:open', 'close', 'saved'])

/* ---------------- Local state ---------------- */
const title       = ref('')
const description = ref('')
const targetLemo  = ref(1)
// isShared laikom viduje, bet neberodom checkbox
const submitting  = ref(false)
const errorMsg    = ref('')
const isEdit      = computed(() => !!props.template?.id)

/* ---------------- CSRF helpers ---------------- */
async function fetchCsrfStrict () {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true, headers: { 'Cache-Control': 'no-cache' } })
    const r = await axios.get('/_csrf-json', { withCredentials: true, headers: { 'Cache-Control': 'no-cache' } })
    return r?.data?.token || ''
}

function readXsrfCookie () {
    try {
        const raw = (document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch {
        return ''
    }
}

/* ---------------- Open / init ---------------- */
function prefillFromTemplate () {
    title.value       = props.template?.title ?? ''
    description.value = props.template?.description ?? ''
    targetLemo.value  = Number(props.template?.target_lemo ?? 1)
}

watch(
    () => props.open,
    async isOpen => {
        if (!isOpen) return

        errorMsg.value = ''
        submitting.value = false

        try { await fetchCsrfStrict() } catch (e) {}

        if (props.template) {
            prefillFromTemplate()
        } else {
            title.value = ''
            description.value = ''
            targetLemo.value = 1
        }
    },
    { immediate: true }
)

function closeModal () {
    if (submitting.value) return
    emit('close')
    emit('update:open', false)
}

/* ---------------- Hotkeys ---------------- */
function onKeydown (e) {
    if (e.key === 'Escape' && props.open && !submitting.value) closeModal()
}
onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

/* ---------------- Toast ---------------- */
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

/* ---------------- Submit ---------------- */
async function submit () {
    if (submitting.value) return

    if (!title.value.trim()) {
        errorMsg.value = t('validation.enterTitle')
        return
    }
    if ((Number(targetLemo.value) || 0) < 1) {
        errorMsg.value = t('validation.minLemo', { min: 1 })
        return
    }

    submitting.value = true
    errorMsg.value = ''

    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            title: title.value.trim(),
            description: description.value?.trim() || null,
            target_lemo: Math.max(1, Number(targetLemo.value) || 1),
            // čia irgi visada true
            is_shared: true,
            _token: sessionCsrf
        }

        const cfg = {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie
            }
        }

        let data

        if (isEdit.value) {
            const res = await axios.put(
                `/goal-templates/${props.template.id}/update-web`,
                payload,
                cfg
            )
            data = res.data?.template ?? res.data
            toast(t('goals.templates.toast.updated') || t('actions.saved'))
        } else {
            const res = await axios.post('/goal-templates/store-web', payload, cfg)
            data = res.data?.template ?? res.data
            toast(t('goals.templates.toast.created'))
        }

        emit('saved', data)
        closeModal()
    } catch (e) {
        const r = e?.response
        const firstValidation =
            r?.data?.errors?.title?.[0] ||
            r?.data?.errors?.target_lemo?.[0]

        const msg =
            r?.data?.message ||
            firstValidation ||
            t('goals.templates.toast.saveFailed', 'Nepavyko išsaugoti šablono')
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
        class="fixed inset-0 z-50 flex items-center justify-center p-3 overscroll-contain"
        aria-modal="true"
        role="dialog"
    >
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-black/60" @click="closeModal" />

        <!-- Modal -->
        <div
            class="relative bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 flex flex-col max-h-[90dvh]"
        >
            <!-- Header -->
            <div class="flex items-start justify-between px-6 pt-6 pb-4">
                <h2 class="text-xl font-semibold">
                    {{ isEdit ? t('goals.templates.modalTitleEdit') : t('goals.templates.modalTitle') }}
                </h2>
                <button
                    type="button"
                    class="p-2 rounded-lg hover:bg-gray-100"
                    :disabled="submitting"
                    @click="closeModal"
                    :aria-label="t('actions.close')"
                >
                    ✕
                </button>
            </div>

            <!-- Form -->
            <form
                id="goalTemplateForm"
                class="px-6 pb-28 space-y-5 overflow-y-auto"
                method="post"
                action="#"
                @submit.prevent="submit"
                novalidate
                autocomplete="off"
            >
                <!-- Title -->
                <div>
                    <label class="block text-sm font-medium mb-1">
                        {{ t('newGoal.titleLabel') }}
                    </label>
                    <input
                        v-model="title"
                        type="text"
                        class="w-full rounded-xl border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        :placeholder="t('newGoal.titlePlaceholder')"
                    />
                </div>

                <!-- Description -->
                <div>
                    <label class="block text-sm font-medium mb-1">
                        {{ t('newGoal.descriptionLabel') }}
                    </label>
                    <textarea
                        v-model="description"
                        rows="3"
                        class="w-full rounded-xl border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        :placeholder="t('newGoal.descriptionPlaceholder')"
                    />
                </div>

                <!-- Lemo amount -->
                <div>
                    <label class="block text-sm font-medium mb-1">
                        {{ t('newGoal.lemoLabel') }}
                    </label>
                    <input
                        v-model.number="targetLemo"
                        type="number"
                        min="1"
                        class="w-full rounded-xl border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    />
                    <p class="text-xs text-gray-500 mt-1">
                        {{ t('newGoal.minLemoHint') }}
                    </p>
                </div>

                <!-- Čia BUVO shared toggle, pašalintas -->

                <p v-if="errorMsg" class="text-sm text-rose-600">
                    {{ errorMsg }}
                </p>
            </form>

            <!-- Footer -->
            <div class="sticky bottom-0 left-0 right-0 border-t bg-white/95 backdrop-blur px-6 py-3">
                <div class="flex flex-col sm:flex-row justify-end gap-3">
                    <button
                        type="button"
                        class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 disabled:opacity-50"
                        :disabled="submitting"
                        @click="closeModal"
                    >
                        {{ t('actions.cancel') }}
                    </button>

                    <button
                        type="submit"
                        form="goalTemplateForm"
                        class="px-4 py-2 rounded-xl bg-indigo-600 text-white hover:bg-indigo-500 disabled:opacity-50 inline-flex items-center gap-2 justify-center"
                        :disabled="submitting || !title.trim() || (Number(targetLemo) || 0) < 1"
                    >
                        <svg v-if="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                        </svg>
                        <span>
                            {{ t('goals.templates.saveButton') }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
