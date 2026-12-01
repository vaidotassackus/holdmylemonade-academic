<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    open: { type: Boolean, default: false },
    goal: { type: Object, default: null }, // { id, title, description, target_lemo, deadline_at, status, ... }
})

const emit = defineEmits(['close', 'saved'])

const title       = ref('')
const description = ref('')
const target      = ref(1)
const deadline    = ref('') // YYYY-MM-DD
const saving      = ref(false)
const errorMsg    = ref('')

function hydrate(g) {
    title.value       = g?.title ?? ''
    description.value = g?.description ?? ''
    target.value      = Number(g?.target_lemo ?? 1)
    deadline.value    = (g?.deadline_at ?? '').slice(0,10)
    errorMsg.value    = ''
}

watch(() => props.open, (v) => { if (v) hydrate(props.goal) })
watch(() => props.goal, (g) => { if (props.open) hydrate(g) })

function closeModal() {
    if (saving.value) return
    emit('close')
}

function onKeydown(event) {
    if (event?.key === 'Escape' && props.open && !saving.value) {
        closeModal()
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown)
})

async function submit() {
    if (!props.goal?.id) return
    if (!title.value.trim() || Number(target.value) < 1) {
        errorMsg.value = t('validation.enterTitle')
        return
    }
    saving.value = true
    errorMsg.value = ''
    try {
        await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
        await axios.put(`/goals/${props.goal.id}/update-web`, {
            title: title.value,
            target_lemo: Number(target.value),
            description: description.value || null,
            deadline_at: deadline.value || null,
        }, { withCredentials: true })

        emit('saved')
        emit('close')
    } catch (e) {
        errorMsg.value =
            e?.response?.data?.message ||
            e?.response?.data?.errors?.title?.[0] ||
            e?.response?.data?.errors?.target_lemo?.[0] ||
            'Failed to save'
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center"
        @click.self="closeModal"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl" @keydown.enter.prevent="submit">
            <div class="flex max-h-[85vh] flex-col">
                <div class="flex items-center justify-between border-b px-5 py-4">
                    <h2 class="text-xl font-semibold">{{ t('newGoal.editTitle') }}</h2>
                    <button class="text-gray-500" @click="closeModal" aria-label="Close">✕</button>
                </div>

                <div class="space-y-3 overflow-y-auto px-5 py-4">
                    <div>
                        <label class="block text-sm font-medium mb-1">{{ t('newGoal.titleLabel') }}</label>
                        <input
                            v-model="title"
                            class="w-full rounded-xl border px-3 py-2"
                            :placeholder="t('newGoal.titlePlaceholder')"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">{{ t('newGoal.descriptionLabel') }}</label>
                        <textarea
                            v-model="description"
                            rows="3"
                            class="w-full rounded-xl border px-3 py-2"
                            :placeholder="t('newGoal.descriptionPlaceholder')"
                        ></textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">{{ t('newGoal.lemoLabel') }}</label>
                        <input v-model.number="target" type="number" min="1" class="w-full rounded-xl border px-3 py-2" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">{{ t('newGoal.deadlineLabel') }}</label>
                        <input v-model="deadline" type="date" class="w-full rounded-xl border px-3 py-2" />
                    </div>

                    <p v-if="errorMsg" class="text-sm text-rose-600">{{ errorMsg }}</p>
                </div>

                <div class="flex justify-end gap-3 border-t bg-white px-5 py-4">
                    <button class="px-4 py-2 rounded-xl bg-gray-100" @click="closeModal">{{ t('actions.cancel') }}</button>
                    <button
                        class="px-4 py-2 rounded-xl bg-indigo-600 text-white disabled:opacity-50"
                        :disabled="saving || !title.trim() || (Number(target) || 0) < 1"
                        @click="submit"
                    >
                        <span v-if="saving">{{ t('auth.saving') }}</span>
                        <span v-else>{{ t('actions.save') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
