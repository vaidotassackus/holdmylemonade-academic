<script setup>
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import { ref, watch, onMounted, onBeforeUnmount, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePage } from '@inertiajs/vue3'
import { trackEvent } from '@/utils/analytics'
import axios from 'axios'

const { t } = useI18n()
const page = usePage()

/* ---------------- props / emits ---------------- */
const props = defineProps({
    open: { type: Boolean, default: false },
    goal: { type: Object, default: null },          // gali būti be id (prefill)
    kids: { type: Array, default: () => [] },       // tėvams: vaikų sąrašas
    selectedChildId: { type: [Number, String, null], default: null },
    // nauja: kaip naudosim modalą: tikslo ar šablono kūrimui
    purpose: { type: String, default: 'goal' },     // 'goal' | 'template'
})
const emit = defineEmits(['close', 'saved', 'update:open'])

/* ---------------- role ---------------- */
const userRole  = computed(() => page.props?.auth?.user?.role ?? 'kid')
const isParent  = computed(() => userRole.value !== 'kid')
const isTemplate = computed(() => props.purpose === 'template')
const hasKids = computed(() => Array.isArray(props.kids) && props.kids.length > 0)
const singleKidId = computed(() => (props.kids?.length === 1 ? props.kids[0]?.id ?? null : null))

/* ---------------- form state ---------------- */
const title       = ref('')
const targetLemo  = ref(1)
const description = ref('')
const deadline    = ref('') // YYYY-MM-DD
const childId     = ref(null)

const submitting  = ref(false)
const errorMsg    = ref('')
const isEdit      = computed(() => !!props.goal?.id)
const isAllKids   = computed(() => childId.value === 'all')
const modalLead = computed(() => (
    isParent.value
        ? t('newGoal.modalLeadParent')
        : t('newGoal.modalLead')
))
const isChildSelectionValid = computed(() => {
    if (isTemplate.value || !isParent.value) return true
    if (!hasKids.value) return false
    if (!isEdit.value && isAllKids.value) return true
    const cid = Number(childId.value)
    return Number.isFinite(cid) && cid > 0
})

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
    } catch { return '' }
}

/* ---------------- open/init ---------------- */
// Prefillinam jei yra props.goal NET JEI nėra id (naudojant „Use suggestion“)
function prefillFromPropsGoal () {
    title.value       = props.goal?.title ?? ''
    targetLemo.value  = Number(props.goal?.target_lemo ?? 1)
    description.value = props.goal?.description ?? ''
    const raw         = props.goal?.deadline_at ?? ''
    deadline.value    = raw ? String(raw).slice(0, 10) : ''
    // šablonams vaiko nereikia, saugom tik jei purpose = 'goal'
    if (!isTemplate.value) {
        childId.value = props.goal?.child_id ?? childId.value
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (!isOpen) return
        errorMsg.value = ''
        submitting.value = false

        if (props.goal) {
            prefillFromPropsGoal()
        } else {
            // tuščia forma
            title.value       = ''
            targetLemo.value  = 1
            description.value = ''
            deadline.value    = ''

            if (!isTemplate.value && isParent.value) {
                const list = Array.isArray(props.kids) ? props.kids : []
                childId.value = props.selectedChildId ?? (list[0]?.id ?? null)
            } else {
                childId.value = null
            }
        }

        // Initialize before the request so a slow response cannot erase typing
        // or an unfinished draft while the window changes size.
        try { await fetchCsrfStrict() } catch (e) {}
    },
    { immediate: true }
)

watch(
    () => props.kids,
    () => {
        if (!props.open || isTemplate.value || !isParent.value || isEdit.value) return
        if (!singleKidId.value) return
        if (childId.value === null || childId.value === 'all') {
            childId.value = singleKidId.value
        }
    },
    { immediate: true }
)

function closeModal () {
    if (submitting.value) return
    emit('close')
    emit('update:open', false)
}

/* ---------------- hotkeys ---------------- */
function onKeydown (e) {
    if (e.key === 'Escape' && props.open && !submitting.value) closeModal()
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

/* ---------------- submit ---------------- */
async function submit () {
    if (submitting.value) return

    // Frontend validacija
    if (!title.value.trim()) {
        errorMsg.value = t('validation.enterTitle')
        return
    }
    // Vaiko pasirinkimo validacija tik tada, kai kuriam TIKSLĄ, ne šabloną
    if (!isTemplate.value && isParent.value && !isChildSelectionValid.value) {
        errorMsg.value = t('validation.selectChild')
        return
    }

    submitting.value = true
    errorMsg.value   = ''

    try {
        const sessionCsrf    = await fetchCsrfStrict()
        const xsrfFromCookie = readXsrfCookie()

        const dl = (deadline.value && String(deadline.value).trim() !== '') ? String(deadline.value) : null

        const base = {
            title: title.value.trim(),
            target_lemo: Math.max(1, Number(targetLemo.value) || 1),
            description: (description.value && description.value.trim() !== '') ? description.value.trim() : null,
            deadline_at: dl,
        }

        const cfg = {
            withCredentials: true,
            headers: {
                'Cache-Control': 'no-cache',
                'X-CSRF-TOKEN': sessionCsrf,
                'X-XSRF-TOKEN': xsrfFromCookie,
            },
        }

        let endpoint = ''
        let method   = 'post'
        let payload  = {}
        let toastKey = ''

        if (isTemplate.value) {
            // ŠABLONAS
            endpoint = '/goal-templates/store-web'
            payload  = {
                title: base.title,
                description: base.description,
                target_lemo: base.target_lemo,
                is_shared: true,
            }
            toastKey = 'goals.templates.toast.created'
        } else if (isEdit.value) {
            // TIKSLO atnaujinimas
            endpoint = `/goals/${props.goal.id}/update-web`
            method   = 'put'
            payload  = { ...base }
            if (isParent.value) payload.child_id = Number(childId.value)
            toastKey = 'goals.toast.updated'
        } else {
            // Naujas TIKSLAS
            endpoint = '/goals/create-web'
            payload  = { ...base }
            if (isParent.value) payload.child_id = isAllKids.value ? 'all' : Number(childId.value)
            toastKey = isParent.value
                ? (isAllKids.value ? 'goals.toast.createdForAllKids' : 'goals.toast.createdForChild')
                : 'goals.toast.sentToParents'
        }

        if (!isTemplate.value && !isEdit.value) {
            trackEvent('family_goal_create_attempt', {
                is_parent: isParent.value,
                child_id: payload.child_id ?? null,
                target_lemo: payload.target_lemo ?? null,
                has_deadline: Boolean(payload.deadline_at),
                has_description: Boolean(payload.description),
            })
        }

        let response
        if (method === 'post') {
            response = await axios.post(endpoint, payload, cfg)
        } else {
            response = await axios.put(endpoint, payload, cfg)
        }

        const data = response?.data

        if (isTemplate.value) {
            toast(t(toastKey))
            emit('saved', data?.template ?? data ?? payload)
        } else if (isEdit.value) {
            toast(t(toastKey))
            emit('saved', data?.goal ?? data ?? { ...payload, id: props.goal.id, status: props.goal.status ?? 'pending' })
        } else {
            trackEvent('goal_created', {
                source: props.goal ? 'prefill' : 'manual',
                child_scope: isParent.value && isAllKids.value ? 'all' : 'single',
                target_lemo: payload.target_lemo ?? null,
                has_deadline: Boolean(payload.deadline_at),
                has_description: Boolean(payload.description),
            })
            toast(t(toastKey))
            emit('saved', data?.goals ?? data?.goal ?? data ?? { ...payload, id: Math.random().toString(36).slice(2), status: 'pending' })
        }

        closeModal()
    } catch (e) {
        const r = e?.response
        const firstValidation =
            r?.data?.errors?.child_id?.[0] ||
            r?.data?.errors?.title?.[0] ||
            r?.data?.errors?.target_lemo?.[0] ||
            r?.data?.errors?.deadline_at?.[0]

        if (!isTemplate.value && !isEdit.value) {
            trackEvent('family_goal_create_failed', {
                phase: r ? 'response' : 'client',
                status: r?.status || null,
                code: e?.code || null,
                message: r?.data?.message || e?.message || 'unknown',
                is_parent: isParent.value,
                child_id: isParent.value ? (isAllKids.value ? 'all' : Number(childId.value) || null) : null,
                target_lemo: Math.max(1, Number(targetLemo.value) || 1),
                has_deadline: Boolean(deadline.value),
                has_description: Boolean((description.value || '').trim()),
            })
        }

        console.error('[goals] create failed', {
            status: r?.status || null,
            data: r?.data || null,
            error: e,
        })

        const msg = r?.data?.message || firstValidation || t('newGoal.saveFailed')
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
        aria-labelledby="goal-modal-title"
        role="dialog"
    >
        <!-- Backdrop -->
        <div class="v3-shade absolute inset-0" @click="closeModal" />

        <!-- Modal container -->
        <div class="hml-modal-panel v3 v3-card v3-dialog relative w-full max-w-lg">
            <div class="v3-dialog-head">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h2 id="goal-modal-title" class="v3-h3">
                        {{ isTemplate ? t('goals.templates.modalTitle') : (isEdit ? t('newGoal.editTitle') : t('newGoal.createTitle')) }}
                    </h2>
                    <p class="v3-muted m-0 text-[15px]">{{ modalLead }}</p>
                </div>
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

            <!-- Scrollable content (FORM) -->
            <form
                id="goalForm"
                class="v3-dialog-body"
                method="post"
                action="#"
                novalidate
                autocomplete="off"
                @submit.prevent="submit"
            >
                <!-- Parent: choose child (only for a goal, not for a template) -->
                <div v-if="isParent && !isTemplate" class="v3-field">
                    <label for="goal-child">{{ t('newGoal.childLabel') }}</label>
                    <select id="goal-child" v-model="childId" class="v3-input">
                        <option v-if="!isEdit && hasKids && (kids || []).length > 1" value="all">{{ t('scheduledGoals.allKids', 'All kids') }}</option>
                        <option v-for="k in (kids || [])" :key="k.id" :value="k.id">
                            {{ k.name }}
                        </option>
                    </select>
                    <span class="v3-field-hint">{{ t('newGoal.childHint') }}</span>
                    <span v-if="(kids || []).length === 0" class="v3-field-error">{{ t('reminders.noKids') }}</span>
                </div>

                <div class="v3-field">
                    <label for="goal-title">{{ t('newGoal.titleLabel') }}</label>
                    <input
                        id="goal-title"
                        v-model="title"
                        type="text"
                        class="v3-input"
                        :placeholder="t('newGoal.titlePlaceholder')"
                    >
                </div>

                <div class="v3-field">
                    <label for="goal-lemo">{{ t('newGoal.lemoLabel') }}</label>
                    <input
                        id="goal-lemo"
                        v-model.number="targetLemo"
                        type="number"
                        min="1"
                        class="v3-input"
                    >
                    <span class="v3-field-hint">{{ t('newGoal.minLemoHint') }}</span>
                </div>

                <!-- Deadline: also the default term of a template -->
                <div class="v3-field">
                    <label for="goal-deadline">{{ t('newGoal.deadlineLabel') }}</label>
                    <input id="goal-deadline" v-model="deadline" type="date" class="v3-input">
                    <span class="v3-field-hint">{{ t('newGoal.deadlineHint') }}</span>
                </div>

                <div class="v3-field">
                    <label for="goal-description">{{ t('newGoal.descriptionLabel') }}</label>
                    <textarea
                        id="goal-description"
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
                    type="submit"
                    form="goalForm"
                    class="v3-btn v3-btn-ink"
                    :disabled="submitting || !title.trim() || (Number(targetLemo) || 0) < 1 || !isChildSelectionValid"
                    :aria-busy="submitting ? 'true' : undefined"
                >
                    <span v-if="isTemplate">{{ t('goals.templates.saveButton') }}</span>
                    <span v-else-if="isEdit">{{ t('actions.save') }}</span>
                    <span v-else>{{ isParent ? t('actions.create') : t('actions.sendToParents') }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
