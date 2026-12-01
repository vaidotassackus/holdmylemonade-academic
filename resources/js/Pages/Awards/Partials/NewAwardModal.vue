<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import { trackEvent } from '@/utils/analytics'

const { t } = useI18n()

const props = defineProps({ open: Boolean })
const emit  = defineEmits(['close', 'saved'])

const title       = ref('')
const description = ref('')
const price_lemo  = ref(1)
const submitting  = ref(false)
const errorMsg    = ref('')

/* ---------------- CSRF helpers ---------------- */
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

function reset() {
    title.value = ''
    description.value = ''
    price_lemo.value = 1
    errorMsg.value = ''
}

watch(() => props.open, (val) => { if (val) reset() })

async function submit() {
    if (!title.value.trim() || Number(price_lemo.value) < 1) {
        errorMsg.value = t('validation.enterTitle')
        return
    }

    submitting.value = true
    errorMsg.value = ''
    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        trackEvent('family_reward_create_attempt', {
            price_lemo: Math.max(1, Number(price_lemo.value) || 1),
            has_description: Boolean((description.value || '').trim()),
        })

        await axios.post(
            '/awards/create-web',
            {
                _token: sessionCsrf,
                title: title.value,
                description: description.value,
                price_lemo: price_lemo.value,
            },
            {
                withCredentials: true,
                headers: {
                    'Cache-Control': 'no-cache',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': sessionCsrf,
                    'X-XSRF-TOKEN': xsrfFromCookie,
                },
            }
        )

        trackEvent('award_created', {
            source: 'manual',
            price_lemo: Math.max(1, Number(price_lemo.value) || 1),
            has_description: Boolean((description.value || '').trim()),
        })
        emit('saved')
        emit('close')
        reset()
    } catch (e) {
        trackEvent('family_reward_create_failed', {
            phase: e?.response ? 'response' : 'client',
            status: e?.response?.status || null,
            code: e?.code || null,
            message: e?.response?.data?.message || e?.message || 'unknown',
            price_lemo: Math.max(1, Number(price_lemo.value) || 1),
            has_description: Boolean((description.value || '').trim()),
        })

        console.error('[awards] create failed', {
            status: e?.response?.status || null,
            data: e?.response?.data || null,
            error: e,
        })

        errorMsg.value =
            e?.response?.data?.message ||
            e?.response?.data?.errors?.title?.[0] ||
            e?.response?.data?.errors?.price_lemo?.[0] ||
            t('awards.parent.toast.saveError')
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl" @keydown.enter.prevent="submit">
            <div class="flex max-h-[85vh] flex-col">
                <div class="flex items-center justify-between border-b px-5 py-4">
                    <h2 class="text-xl font-semibold">
                        {{ t('awards.modal.newTitle') }}
                    </h2>
                    <button class="text-gray-500" @click="emit('close')" aria-label="Close">✕</button>
                </div>

                <div class="space-y-3 overflow-y-auto px-5 py-4">
                    <input
                        v-model="title"
                        :placeholder="t('awards.form.titlePlaceholder')"
                        class="w-full rounded-xl border px-3 py-2"
                    />
                    <textarea
                        v-model="description"
                        rows="3"
                        :placeholder="t('awards.form.descriptionPlaceholder')"
                        class="w-full rounded-xl border px-3 py-2"
                    ></textarea>
                    <input
                        v-model.number="price_lemo"
                        type="number"
                        min="1"
                        class="w-full rounded-xl border px-3 py-2"
                        :placeholder="t('awards.form.pricePlaceholder')"
                    />

                    <p v-if="errorMsg" class="text-sm text-rose-600">{{ errorMsg }}</p>
                </div>

                <div class="flex justify-end gap-3 border-t bg-white px-5 py-4">
                    <button class="px-4 py-2 rounded-xl bg-gray-100" @click="emit('close')">
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        class="px-4 py-2 rounded-xl bg-amber-400 text-slate-900 hover:bg-amber-500 disabled:opacity-50"
                        :disabled="submitting || !title.trim() || (Number(price_lemo) || 0) < 1"
                        @click="submit"
                    >
                        <span v-if="submitting">{{ t('auth.saving') }}</span>
                        <span v-else>{{ t('actions.create') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
