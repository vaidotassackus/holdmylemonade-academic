<script setup>
import { computed } from 'vue'
import LemoIcon from '@/Components/LemoIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    goal: { type: Object, required: true },
    approvingId:  { type: [Number, null], default: null },
    completingId: { type: [Number, null], default: null },
    showChildName: { type: Boolean, default: false }
})
const emit = defineEmits(['approve', 'complete'])

const status = computed(() => props.goal?.status ?? 'pending')
const isPending   = computed(() => status.value === 'pending')
const isActive    = computed(() => status.value === 'active')
const isCompleted = computed(() => status.value === 'completed')

const createdAt   = computed(() => (props.goal.created_at   || '').slice(0,10))
const approvedAt  = computed(() => (props.goal.approved_at  || '').slice(0,10))
const completedAt = computed(() => (props.goal.completed_at || '').slice(0,10))

const metaLabel = computed(() => {
    if (isPending.value)   return t('goals.meta.created')
    if (isActive.value)    return t('goals.meta.approved')
    if (isCompleted.value) return t('goals.meta.completed')
    return ''
})
const metaDate = computed(() => {
    if (isPending.value)   return createdAt.value
    if (isActive.value)    return approvedAt.value   || createdAt.value
    if (isCompleted.value) return completedAt.value  || approvedAt.value || createdAt.value
    return ''
})

const statusText = computed(() =>
    isPending.value   ? t('goals.tabs.pending')
        : isActive.value  ? t('goals.tabs.active')
            : isCompleted.value ? t('goals.tabs.completed')
                : '-'
)

const deadlineDate = computed(() => props.goal.deadline_at || '')
const isOverdue = computed(() => {
    if (!deadlineDate.value || isCompleted.value) return false
    const todayStr = new Date().toISOString().slice(0,10)
    return todayStr > deadlineDate.value
})

// v3 look: the pastel says the state (sky waits for a parent, lemon is to do,
// mint is done), the checkbox repeats it.
const tone = computed(() => (isPending.value ? 'sky' : isCompleted.value ? 'mint' : 'lemon'))
const checkState = computed(() => (isCompleted.value ? 'on' : isPending.value ? 'wait' : ''))

const approving  = computed(() => props.approvingId  === props.goal?.id)
const completing = computed(() => props.completingId === props.goal?.id)

function onApprove (){ if (!props.goal?.id || !isPending.value || approving.value) return; emit('approve', props.goal.id) }
function onComplete(){ if (!props.goal?.id || !isActive.value  || completing.value) return; emit('complete', props.goal.id) }
</script>

<template>
    <!-- The look of PastelGoalRow; a div, since the sample's action is its own button. -->
    <div class="v3-goal v3-pastel sample-goal" :class="[`v3-${tone}`, { 'v3-goal-done': isCompleted }]">
        <PastelCheckbox :state="checkState" size="lg" />

        <div class="flex min-w-0 flex-col gap-1">
            <h3 class="v3-goal-title m-0 break-words text-[18px] font-bold leading-snug">{{ goal.title }}</h3>
            <p v-if="showChildName && (goal.child?.name || goal.child_name)" class="v3-small m-0">
                {{ goal.child?.name ?? goal.child_name }}
            </p>
            <p v-if="goal.description" class="m-0 break-words text-[15px] font-medium leading-snug">
                {{ goal.description }}
            </p>
            <p class="v3-small m-0">
                <span>{{ statusText }}</span>
                <template v-if="goal.deadline_at">
                    <span aria-hidden="true">&nbsp;·&nbsp;</span>
                    <span :class="{ 'sample-overdue': isOverdue }">{{ $t('goals.until', { date: goal.deadline_at.slice(0,10) }) }}</span>
                </template>
            </p>
            <p class="m-0 text-[13px] font-medium">
                <span>{{ metaLabel }}</span>
                <span v-if="metaLabel" aria-hidden="true">&nbsp;·&nbsp;</span>
                <span class="v3-num">{{ metaDate }}</span>
            </p>
        </div>

        <div class="flex flex-col items-end gap-2">
            <span class="v3-amt">+{{ goal.target_lemo ?? goal.progress_lemo ?? 0 }}<LemoIcon /></span>
            <button v-if="isPending" type="button" class="v3-btn v3-btn-soft v3-btn-sm" :disabled="approvingId === goal.id" @click="onApprove">
                {{ $t('goals.approve') }}
            </button>
            <button v-else-if="isActive" type="button" class="v3-btn v3-btn-soft v3-btn-sm" :disabled="completingId === goal.id" @click="onComplete">
                {{ $t('goals.markCompleted') }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.sample-goal {
    align-items: start;
    cursor: default;
}

/* A sample past its date: the deadline is underlined, the pastel keeps ink text. */
.sample-overdue {
    text-decoration: underline;
    text-decoration-thickness: 2px;
    text-underline-offset: 3px;
}
</style>
