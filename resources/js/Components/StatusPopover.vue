<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'

const props = defineProps({
    align: {
        type: String,
        default: 'center',
    },
    panelClass: {
        type: String,
        default: '',
    },
    // 'v3': the panel is a flat v3 card (see resources/css/v3.css).
    look: {
        type: String,
        default: '',
    },
})

const root = ref(null)
const panel = ref(null)
const isOpen = ref(false)
const pinned = ref(false)
const panelId = `status-popover-${useId()}`
const panelStyle = ref({
    left: '0px',
    top: '0px',
    visibility: 'hidden',
})

let closeTimer = null

const VIEWPORT_PADDING = 16
const PANEL_GAP = 8
const HOVER_CLOSE_DELAY = 250

const panelClasses = computed(() => {
    if (props.look === 'v3') {
        return ['v3 v3-card v3-popover fixed z-[100] w-64 max-w-[calc(100vw-2rem)] p-4 text-left', props.panelClass]
    }

    return [
        'fixed z-[100] w-64 max-w-[calc(100vw-2rem)] rounded-2xl border bg-white/95 p-3 text-left shadow-xl dark:bg-slate-950/95',
        props.panelClass,
    ]
})

function clearCloseTimer() {
    if (closeTimer === null) return

    window.clearTimeout(closeTimer)
    closeTimer = null
}

function openFloating() {
    clearCloseTimer()

    if (!pinned.value) isOpen.value = true
}

function closeFloating() {
    clearCloseTimer()

    if (pinned.value) return

    closeTimer = window.setTimeout(() => {
        isOpen.value = false
        closeTimer = null
    }, HOVER_CLOSE_DELAY)
}

function close() {
    clearCloseTimer()
    pinned.value = false
    isOpen.value = false
}

function toggle() {
    if (pinned.value) {
        close()
        return
    }

    clearCloseTimer()
    pinned.value = true
    isOpen.value = true
}

function handleFocusOut(event) {
    const next = event?.relatedTarget

    if (root.value && next instanceof Node && root.value.contains(next)) return
    if (panel.value && next instanceof Node && panel.value.contains(next)) return

    if (!pinned.value) close()
}

function handleDocumentPointerDown(event) {
    if (!root.value || !isOpen.value) return

    if (!(event?.target instanceof Node)) return close()
    if (root.value.contains(event.target)) return
    if (panel.value?.contains(event.target)) return

    close()
}

function handleDocumentKeydown(event) {
    if (event?.key === 'Escape') {
        close()
    }
}

function positionPanel() {
    if (!isOpen.value || !root.value || !panel.value) return

    const triggerRect = root.value.getBoundingClientRect()
    const panelRect = panel.value.getBoundingClientRect()
    const maxLeft = Math.max(VIEWPORT_PADDING, window.innerWidth - panelRect.width - VIEWPORT_PADDING)
    const preferredLeft = props.align === 'right'
        ? triggerRect.right - panelRect.width
        : triggerRect.left + ((triggerRect.width - panelRect.width) / 2)
    const left = Math.min(Math.max(preferredLeft, VIEWPORT_PADDING), maxLeft)
    const belowTop = triggerRect.bottom + PANEL_GAP
    const aboveTop = triggerRect.top - panelRect.height - PANEL_GAP
    const opensAbove = belowTop + panelRect.height > window.innerHeight - VIEWPORT_PADDING
        && aboveTop >= VIEWPORT_PADDING
    const preferredTop = opensAbove ? aboveTop : belowTop
    const maxTop = Math.max(VIEWPORT_PADDING, window.innerHeight - panelRect.height - VIEWPORT_PADDING)
    const top = Math.min(Math.max(preferredTop, VIEWPORT_PADDING), maxTop)

    panelStyle.value = {
        left: `${Math.round(left)}px`,
        top: `${Math.round(top)}px`,
        visibility: 'visible',
    }
}

watch(isOpen, async (open) => {
    if (!open) return

    panelStyle.value = {
        left: '0px',
        top: '0px',
        visibility: 'hidden',
    }

    await nextTick()
    positionPanel()
})

onMounted(() => {
    document.addEventListener('pointerdown', handleDocumentPointerDown)
    document.addEventListener('keydown', handleDocumentKeydown)
    window.addEventListener('resize', positionPanel)
    window.addEventListener('scroll', positionPanel, true)
})

onBeforeUnmount(() => {
    clearCloseTimer()
    document.removeEventListener('pointerdown', handleDocumentPointerDown)
    document.removeEventListener('keydown', handleDocumentKeydown)
    window.removeEventListener('resize', positionPanel)
    window.removeEventListener('scroll', positionPanel, true)
})
</script>

<template>
    <div
        ref="root"
        class="relative inline-flex"
        @mouseenter="openFloating"
        @mouseleave="closeFloating"
        @focusin="openFloating"
        @focusout="handleFocusOut"
    >
        <slot
            name="trigger"
            :toggle="toggle"
            :close="close"
            :is-open="isOpen"
            :panel-id="panelId"
        />

        <Teleport to="body">
            <div
                v-if="isOpen"
                :id="panelId"
                ref="panel"
                data-status-popover-panel
                :class="panelClasses"
                :style="panelStyle"
                @mouseenter="openFloating"
                @mouseleave="closeFloating"
            >
                <slot :close="close" />
            </div>
        </Teleport>
    </div>
</template>
