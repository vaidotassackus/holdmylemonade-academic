<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fireConfetti } from '@/utils/useConfetti'
import { triggerLightHaptic } from '@/utils/useHaptics'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'
import { useKidTone } from '@/composables/useKidTones'

const { t } = useI18n()
const kidTone = useKidTone()

/* ---------------- props / emits ---------------- */
const props = defineProps({
    goal: { type: Object, required: true },

    // busy flags from the parents' page
    approvingId:  { type: [Number, null], default: null },
    completingId: { type: [Number, null], default: null },
    reopeningId:  { type: [Number, null], default: null },
    praisingId:   { type: [Number, null], default: null },

    showChildName: { type: Boolean, default: false },

    // multi-select
    selectMode: { type: Boolean, default: false },
    selected:   { type: Boolean, default: false },
    compact:    { type: Boolean, default: false },
})

const emit = defineEmits(['approve', 'complete', 'reopen', 'praise', 'edit', 'delete', 'toggle-select'])

/* ---------------- status + meta ---------------- */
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
            : isCompleted.value ? t('goals.status.completed')
                : '-'
)

/* ---------------- deadline ---------------- */
const deadlineDate = computed(() => props.goal.deadline_at || '')
const isOverdue = computed(() => {
    if (!deadlineDate.value || isCompleted.value) return false
    const todayStr = new Date().toISOString().slice(0,10)
    return todayStr > deadlineDate.value
})

/* ---------------- v3 look ---------------- */
const childName = computed(() => props.goal.child?.name ?? props.goal.child_name ?? '')
const lemo = computed(() => props.goal.target_lemo ?? props.goal.progress_lemo ?? 0)

// The muted line under the title: who, the state, the deadline, the date.
// A goal that waits sits in the lemon "Needs you" block, which already says
// so, and there the line is who and when.
const metaParts = computed(() => {
    const parts = []
    if (props.showChildName && childName.value) parts.push({ key: 'who', text: childName.value })
    if (!isPending.value) parts.push({ key: 'status', text: statusText.value })
    if (deadlineDate.value) {
        parts.push({
            key: 'deadline',
            text: t('goals.until', { date: deadlineDate.value.slice(0, 10) }),
            danger: isOverdue.value,
        })
    }
    if (metaDate.value) parts.push({ key: 'date', text: `${metaLabel.value} ${metaDate.value}`.trim() })
    return parts
})

/* ---------------- loading flags (from parent) ---------------- */
const approving  = computed(() => props.approvingId  === props.goal?.id)
const completing = computed(() => props.completingId === props.goal?.id)
const reopening  = computed(() => props.reopeningId  === props.goal?.id)
const praising   = computed(() => props.praisingId   === props.goal?.id)

/* ---------------- multi-select ---------------- */
const canSelect = computed(() => !isCompleted.value)

function onCardClick() {
    if (props.selectMode && canSelect.value) {
        emit('toggle-select', props.goal.id)
    }
}

/* ---------------- row menu ---------------- */
const showMenu = ref(false)
const menuRoot = ref(null)
function toggleMenu() { showMenu.value = !showMenu.value }

function onEdit () {
    // editing is allowed while the goal waits or is active
    if (!(isPending.value || isActive.value)) return
    showMenu.value = false
    emit('edit', props.goal)
}
function onDelete () {
    if (!(isPending.value || isActive.value)) return
    showMenu.value = false
    emit('delete', props.goal.id)
}

function onReopen () {
    if (!props.goal?.id || !isCompleted.value || reopening.value) return
    showMenu.value = false
    emit('reopen', props.goal.id)
}

/* ---------------- actions ---------------- */
function onApprove () {
    if (!props.goal?.id || !isPending.value || approving.value) return
    emit('approve', props.goal.id)
}

function onComplete () {
    if (!props.goal?.id || !isActive.value || completing.value) return

    // the page sends the request, the confetti starts here right away
    emit('complete', props.goal.id)

    triggerLightHaptic()
    fireConfetti()
}

function onPraise () {
    if (!props.goal?.id || !isCompleted.value || props.goal?.praised_by_viewer || praising.value) return
    emit('praise', props.goal.id)
}

function handleDocumentPointerDown(event) {
    if (!showMenu.value) return
    const root = menuRoot.value
    if (!root) return
    if (event.target instanceof Node && root.contains(event.target)) return
    showMenu.value = false
}

function handleDocumentKeydown(event) {
    if (event?.key === 'Escape') {
        showMenu.value = false
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', handleDocumentPointerDown)
    document.addEventListener('keydown', handleDocumentKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    document.removeEventListener('keydown', handleDocumentKeydown)
})
</script>

<template>
    <!-- A goal that waits is a card of its own (it sits on the lemon block);
         any other goal is a row inside the list's card. -->
    <div
        class="goal-row"
        :class="{
            'v3-card goal-row--needs': isPending,
            'goal-row--compact': compact,
            'goal-row--selectable': selectMode && canSelect,
            'goal-row--selected': selectMode && selected,
        }"
        @click="onCardClick"
    >
        <button
            v-if="selectMode && canSelect"
            type="button"
            role="checkbox"
            class="goal-check"
            :aria-checked="selected ? 'true' : 'false'"
            :aria-label="`${t('goals.select')}: ${goal.title}`"
            @click.stop="emit('toggle-select', goal.id)"
        >
            <PastelCheckbox :state="selected ? 'on' : ''" />
        </button>

        <slot name="avatar">
            <V3Avatar
                :name="childName"
                :src="goal.child?.avatar_url || ''"
                :tone="kidTone({ id: goal.child_id, name: childName })"
                :size="isPending ? 36 : 32"
            />
        </slot>

        <div class="goal-text">
            <h3 class="goal-title m-0 break-words">{{ goal.title }}</h3>
            <p v-if="goal.description" class="v3-muted m-0 break-words text-sm">{{ goal.description }}</p>
            <p v-if="metaParts.length" class="goal-meta v3-muted m-0">
                <template v-for="(part, index) in metaParts" :key="part.key">
                    <span v-if="index" aria-hidden="true">·</span>
                    <span :class="{ 'v3-danger font-semibold': part.danger }">{{ part.text }}</span>
                </template>
            </p>
        </div>

        <span class="v3-amt" :class="isPending ? 'text-base' : 'text-[15px]'">+{{ lemo }}<LemoIcon /></span>

        <div class="goal-actions">
            <!-- Approve -->
            <button
                v-if="isPending"
                type="button"
                class="v3-btn v3-btn-ink"
                :disabled="approving"
                @click="onApprove"
            >
                {{ approving ? t('dashboard.quickApprovals.approving') : t('goals.parent.card.approveNow') }}
            </button>

            <!-- Complete for the kid -->
            <button
                v-else-if="isActive"
                type="button"
                class="v3-btn v3-btn-line v3-btn-sm"
                :disabled="completing"
                :aria-busy="completing ? 'true' : undefined"
                @click="onComplete"
            >
                <PixelIcon name="check" :size="14" />{{ t('goals.parent.card.markDone') }}
            </button>

            <button
                v-else-if="isCompleted && !goal.praised_by_viewer"
                type="button"
                class="v3-btn v3-btn-line v3-btn-sm"
                :disabled="praising"
                :aria-busy="praising ? 'true' : undefined"
                @click.stop="onPraise"
            >
                <PixelIcon name="heart" :size="14" />{{ t('activity.praise') }}
            </button>

            <span v-else-if="isCompleted" class="goal-praised v3-small">
                <PixelIcon name="check" :size="14" />{{ t('activity.praised') }}
            </span>

            <!-- The row's menu: edit and delete while it waits or is active, send back when done. -->
            <div
                v-if="isPending || isActive || isCompleted"
                ref="menuRoot"
                class="relative shrink-0"
                data-floating-menu="goal-card-parent"
            >
                <button
                    type="button"
                    class="v3-btn v3-btn-round"
                    :aria-label="t('actions.more')"
                    :title="t('actions.more')"
                    :aria-expanded="showMenu ? 'true' : 'false'"
                    @click.stop="toggleMenu"
                >
                    <PixelIcon name="more" :size="16" />
                </button>

                <div v-if="showMenu" class="v3-card v3-popover v3-rowmenu" @click.stop>
                    <button v-if="isPending || isActive" type="button" class="v3-menu-item" @click="onEdit">
                        <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                    </button>

                    <button v-if="isPending || isActive" type="button" class="v3-menu-item v3-danger" @click="onDelete">
                        <PixelIcon name="bin" :size="14" />{{ t('actions.delete') }}
                    </button>

                    <button
                        v-if="isCompleted"
                        type="button"
                        class="v3-menu-item"
                        :disabled="reopening"
                        @click="onReopen"
                    >
                        <PixelIcon name="loop" :size="14" />{{ reopening ? t('goals.parent.card.reopening') : t('goals.parent.card.reopen') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.goal-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    min-width: 0;
    min-height: 64px;
    padding: 10px 8px 10px 16px;
    box-sizing: border-box;
    /* The list's card rounds its first and last row through the slot around it. */
    border-radius: inherit;
}

.goal-row--needs { border-radius: 20px; padding: 12px 8px 12px 14px; }
.goal-row--compact { min-height: 56px; padding-top: 6px; padding-bottom: 6px; }
.goal-row--selectable { cursor: pointer; }
.goal-row--selected { background-color: rgb(var(--v3-text) / 0.06); }
.goal-row--needs.goal-row--selected {
    background-color: rgb(var(--v3-card));
    border-color: rgb(var(--v3-text));
}

/* A 44 px target around the 28 px box, without making the row taller. */
.goal-check {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    margin: -4px -6px -4px -10px;
    padding: 0;
    border: 0;
    background: transparent;
    cursor: pointer;
}

.goal-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1 1 200px; }
.goal-title { font-size: 16px; line-height: 1.25; font-weight: 600; }
.goal-row--needs .goal-title { font-size: 17px; line-height: 1.2; font-weight: 700; }
.goal-meta { display: flex; flex-wrap: wrap; gap: 0 6px; font-size: 13px; line-height: 1.35; }

.goal-actions { display: flex; align-items: center; gap: 4px; margin-left: auto; }
.goal-praised { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 8px; }

/* On a phone the answer takes a line of its own under the title. */
@media (max-width: 599px) {
    .goal-text { flex-basis: 110px; }
    .goal-row--needs .goal-actions { flex: 1 1 100%; }
    .goal-row--needs .goal-actions > .v3-btn-ink { flex: 1 1 0; }
}
</style>
