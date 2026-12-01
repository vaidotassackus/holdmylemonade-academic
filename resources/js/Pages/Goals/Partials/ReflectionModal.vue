<script setup>
import { ref, watch, onMounted, onBeforeUnmount, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'

const { t } = useI18n()

const props = defineProps({
    open: { type: Boolean, default: false },
    goal: { type: Object, default: null },
})

const emit = defineEmits(['close', 'saved', 'deleted', 'update:open'])

const FEELINGS = [
    { key: 'proud', emoji: '😊' },
    { key: 'happy', emoji: '😄' },
    { key: 'accomplished', emoji: '🏆' },
    { key: 'challenging', emoji: '💪' },
    { key: 'relieved', emoji: '😌' },
]

const content = ref('')
const feeling = ref(null)
const submitting = ref(false)
const deleting = ref(false)
const errorMsg = ref('')

const isEdit = computed(() => !!props.goal?.reflection?.id)
const charCount = computed(() => content.value.length)

async function fetchCsrfStrict() {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true, headers: { 'Cache-Control': 'no-cache' } })
    const r = await axios.get('/_csrf-json', { withCredentials: true, headers: { 'Cache-Control': 'no-cache' } })
    return r?.data?.token || ''
}

function readXsrfCookie() {
    try {
        const raw = (document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN=')) || '').split('=')[1] || ''
        return raw ? decodeURIComponent(raw) : ''
    } catch { return '' }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (!isOpen) return
        errorMsg.value = ''
        submitting.value = false
        deleting.value = false

        try { await fetchCsrfStrict() } catch (e) {}

        if (props.goal?.reflection) {
            content.value = props.goal.reflection.content || ''
            feeling.value = props.goal.reflection.feeling || null
        } else {
            content.value = ''
            feeling.value = null
        }
    },
    { immediate: true }
)

function closeModal() {
    if (submitting.value || deleting.value) return
    emit('close')
    emit('update:open', false)
}

function onKeydown(e) {
    if (e.key === 'Escape' && props.open && !submitting.value && !deleting.value) closeModal()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

function toast(message, type = 'success') {
    if (!message) return
    const el = document.createElement('div')
    el.className =
        'fixed bottom-6 left-1/2 -translate-x-1/2 z-[100] px-4 py-2 rounded-xl shadow-lg text-white ' +
        (type === 'error' ? 'bg-red-600' : 'bg-emerald-600')
    el.textContent = message
    document.body.appendChild(el)
    setTimeout(() => el.remove(), 2200)
}

async function submit() {
    if (submitting.value || !content.value.trim()) return

    submitting.value = true
    errorMsg.value = ''

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const payload = {
            content: content.value.trim(),
            feeling: feeling.value,
        }

        const cfg = {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        }

        const endpoint = `/goals/${props.goal.id}/reflection-web`
        const method = isEdit.value ? 'put' : 'post'

        let response
        if (method === 'post') {
            response = await axios.post(endpoint, payload, cfg)
        } else {
            response = await axios.put(endpoint, payload, cfg)
        }

        toast(t('history.reflection.toast.saved'))
        emit('saved', {
            goalId: props.goal.id,
            reflection: response?.data?.reflection || payload,
        })
        closeModal()
    } catch (e) {
        const msg = e?.response?.data?.message || t('history.reflection.toast.error')
        errorMsg.value = msg
        toast(msg, 'error')
    } finally {
        submitting.value = false
    }
}

async function doDelete() {
    if (deleting.value || !isEdit.value) return
    if (!confirm(t('common.delete') + '?')) return

    deleting.value = true
    errorMsg.value = ''

    try {
        const sessionCsrf = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const cfg = {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        }

        await axios.delete(`/goals/${props.goal.id}/reflection-web`, cfg)

        toast(t('history.reflection.toast.deleted'))
        emit('deleted', { goalId: props.goal.id })
        closeModal()
    } catch (e) {
        const msg = e?.response?.data?.message || t('history.reflection.toast.error')
        errorMsg.value = msg
        toast(msg, 'error')
    } finally {
        deleting.value = false
    }
}

function selectFeeling(key) {
    feeling.value = feeling.value === key ? null : key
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

        <!-- Modal container -->
        <div class="relative bg-white dark:bg-slate-900 rounded-2xl shadow-xl w-full max-w-lg mx-4 flex flex-col max-h-[85dvh]">
            <!-- Header -->
            <div class="flex items-start justify-between px-6 pt-6 pb-4">
                <div>
                    <h2 class="text-xl font-semibold text-gray-900 dark:text-slate-100">
                        {{ isEdit ? t('history.reflection.editTitle') : t('history.reflection.title') }}
                    </h2>
                    <p v-if="goal" class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                        {{ goal.title }}
                    </p>
                </div>
                <button
                    type="button"
                    class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-slate-800 text-gray-500 dark:text-slate-400"
                    :disabled="submitting || deleting"
                    @click="closeModal"
                    :aria-label="t('actions.close')"
                >
                    ✕
                </button>
            </div>

            <!-- Content -->
            <form
                id="reflectionForm"
                class="px-6 pb-6 space-y-5 overflow-y-auto"
                @submit.prevent="submit"
                novalidate
            >
                <!-- Feeling selector -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">
                        {{ t('history.reflection.feelingLabel') }}
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="f in FEELINGS"
                            :key="f.key"
                            type="button"
                            @click="selectFeeling(f.key)"
                            :class="[
                                'px-3 py-2 rounded-xl border-2 transition-all text-sm font-medium flex items-center gap-2',
                                feeling === f.key
                                    ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300'
                                    : 'border-gray-200 dark:border-slate-600 hover:border-gray-300 dark:hover:border-slate-500 text-gray-700 dark:text-slate-300'
                            ]"
                        >
                            <span class="text-lg">{{ f.emoji }}</span>
                            <span>{{ t(`history.reflection.feelings.${f.key}`) }}</span>
                        </button>
                    </div>
                </div>

                <!-- Content textarea -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">
                        {{ t('history.reflection.title') }}
                    </label>
                    <textarea
                        v-model="content"
                        rows="5"
                        maxlength="500"
                        class="w-full rounded-xl border dark:border-slate-600 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:bg-slate-800 dark:text-slate-100"
                        :placeholder="t('history.reflection.placeholder')"
                    ></textarea>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-1 text-right">
                        {{ t('history.reflection.charLimit', { count: charCount }) }}
                    </p>
                </div>

                <p v-if="errorMsg" class="text-sm text-rose-600">{{ errorMsg }}</p>
            </form>

            <!-- Sticky footer actions -->
            <div class="sticky bottom-0 left-0 right-0 border-t dark:border-slate-700 bg-white/95 dark:bg-slate-900/95 backdrop-blur px-6 py-4">
                <!-- Primary actions: Save and Cancel -->
                <div class="flex gap-3">
                    <button
                        type="submit"
                        form="reflectionForm"
                        class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 text-white hover:bg-indigo-500 disabled:opacity-50 inline-flex items-center gap-2 justify-center font-medium"
                        :disabled="submitting || deleting || !content.trim()"
                    >
                        <svg v-if="submitting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
                        </svg>
                        {{ submitting ? t('history.reflection.saving') : t('history.reflection.save') }}
                    </button>

                    <button
                        type="button"
                        class="flex-1 px-4 py-2.5 rounded-xl bg-gray-100 dark:bg-slate-800 hover:bg-gray-200 dark:hover:bg-slate-700 disabled:opacity-50 font-medium"
                        :disabled="submitting || deleting"
                        @click="closeModal"
                    >
                        {{ t('history.reflection.cancel') }}
                    </button>
                </div>

                <!-- Delete button (only for edit), separate row -->
                <button
                    v-if="isEdit"
                    type="button"
                    class="w-full mt-3 px-4 py-2 rounded-xl text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/30 disabled:opacity-50 inline-flex items-center justify-center gap-2 text-sm"
                    :disabled="submitting || deleting"
                    @click="doDelete"
                >
                    <svg v-if="deleting" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
                    </svg>
                    {{ deleting ? t('history.reflection.deleting') : t('history.reflection.delete') }}
                </button>
            </div>
        </div>
    </div>
</template>
