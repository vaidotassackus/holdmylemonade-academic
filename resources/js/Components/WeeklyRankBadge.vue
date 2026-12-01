<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    ranking: {
        type: Object,
        default: null,
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md'].includes(value),
    },
    align: {
        type: String,
        default: 'center',
        validator: (value) => ['left', 'center', 'right'].includes(value),
    },
    // 'v3': a flat pill with the pixel bars (see resources/css/v3.css).
    look: {
        type: String,
        default: '',
    },
})

function toNumber(value) {
    const normalized = typeof value === 'string' ? Number(value) : value
    return Number.isFinite(normalized) ? normalized : 0
}

const rank = computed(() => toNumber(props.ranking?.rank))
const hasRank = computed(() => rank.value > 0)
const label = computed(() => t('weeklyRankBadge.label', { rank: rank.value }))
const tooltipTitle = computed(() => t('weeklyRankBadge.tooltipTitle'))
const tooltipBody = computed(() => t('weeklyRankBadge.tooltipBody'))
const tooltipText = computed(() => `${label.value}. ${tooltipTitle.value}. ${tooltipBody.value}`)

const isV3 = computed(() => props.look === 'v3')

// The popover opens next to the badge, which can sit near the right edge of a
// phone. Nudge it sideways so it stays inside the viewport and never widens the page.
const VIEWPORT_MARGIN = 12
const tooltipRef = ref(null)

function placeTooltip() {
    const el = tooltipRef.value
    if (!el) return
    el.style.marginLeft = ''
    el.style.marginRight = ''
    const rect = el.getBoundingClientRect()
    if (!rect.width) return
    const viewport = document.documentElement.clientWidth || window.innerWidth
    let shift = 0
    if (rect.right > viewport - VIEWPORT_MARGIN) shift = viewport - VIEWPORT_MARGIN - rect.right
    if (rect.left + shift < VIEWPORT_MARGIN) shift = VIEWPORT_MARGIN - rect.left
    if (!shift) return
    // A margin moves the layout box itself, so the page does not grow wider
    // (a transform would still count the unmoved box as overflow).
    if (props.align === 'right') el.style.marginRight = `${-Math.round(shift)}px`
    else el.style.marginLeft = `${Math.round(shift)}px`
}

// Hover styles may land a frame after pointerenter, so measure again then.
function keepTooltipInView() {
    if (typeof window === 'undefined') return
    placeTooltip()
    window.requestAnimationFrame(placeTooltip)
}

const badgeClasses = computed(() => isV3.value ? ['v3-pill v3-pill-card uppercase'] : [
    'inline-flex items-center justify-center gap-1.5 rounded-full border border-amber-200/80 bg-white/90 font-extrabold uppercase text-slate-700 shadow-sm shadow-slate-950/5 ring-1 ring-inset ring-amber-100/70 transition duration-100 hover:border-amber-300 hover:bg-amber-50/80 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-300 dark:border-amber-500/30 dark:bg-slate-900/90 dark:text-amber-100 dark:ring-white/10 dark:hover:bg-slate-800',
    props.size === 'sm'
        ? 'h-6 px-2 text-[10px] leading-none tracking-[0.08em]'
        : 'h-7 px-2.5 text-[11px] leading-none tracking-[0.1em]',
])

const podiumClasses = computed(() => [
    'inline-flex shrink-0 items-end justify-center gap-0.5',
    props.size === 'sm' ? 'h-3.5 w-4' : 'h-4 w-5',
])

const podiumStepClasses = computed(() => ({
    left: [
        'w-1.5 rounded-[2px] bg-amber-300/80 ring-1 ring-inset ring-amber-500/20 dark:bg-amber-300/70',
        props.size === 'sm' ? 'h-2' : 'h-2.5',
    ],
    center: [
        'w-1.5 rounded-[2px] bg-amber-500/90 ring-1 ring-inset ring-amber-700/20 dark:bg-amber-300',
        props.size === 'sm' ? 'h-3' : 'h-3.5',
    ],
    right: [
        'w-1.5 rounded-[2px] bg-orange-300/80 ring-1 ring-inset ring-orange-500/20 dark:bg-orange-300/70',
        props.size === 'sm' ? 'h-1.5' : 'h-2',
    ],
}))

const tooltipClasses = computed(() => {
    const alignClass = {
        left: 'left-0',
        center: 'left-1/2 -translate-x-1/2',
        right: 'right-0',
    }[props.align]

    if (isV3.value) {
        return [
            'v3-card v3-popover v3-rank-popover pointer-events-none absolute top-full z-50 mt-2 hidden w-56 max-w-[calc(100vw-24px)] px-4 py-3 text-left group-hover/weekly-rank:block group-focus-within/weekly-rank:block',
            alignClass,
        ]
    }

    return [
        'pointer-events-none absolute top-full z-50 mt-2 hidden w-56 max-w-[calc(100vw-24px)] rounded-lg border border-slate-200 bg-white px-3 py-2 text-left shadow-lg ring-1 ring-black/5 group-hover/weekly-rank:block group-focus-within/weekly-rank:block dark:border-amber-400/30 dark:bg-slate-950 dark:ring-white/10',
        alignClass,
    ]
})
</script>

<template>
    <span
        v-if="hasRank"
        class="group/weekly-rank relative inline-flex shrink-0"
        @pointerenter="keepTooltipInView"
        @focusin="keepTooltipInView"
    >
        <span
            tabindex="0"
            :class="badgeClasses"
            :title="tooltipText"
            :aria-label="tooltipText"
        >
            <PixelIcon v-if="isV3" name="bars" :size="12" />
            <span
                v-else
                aria-hidden="true"
                :class="podiumClasses"
            >
                <span :class="podiumStepClasses.left" />
                <span :class="podiumStepClasses.center" />
                <span :class="podiumStepClasses.right" />
            </span>
            <span class="whitespace-nowrap">
                {{ label }}
            </span>
        </span>
        <span
            ref="tooltipRef"
            role="tooltip"
            :class="tooltipClasses"
        >
            <span class="block text-xs font-semibold" :class="isV3 ? '' : 'text-slate-950 dark:text-amber-100'">
                {{ tooltipTitle }}
            </span>
            <span class="mt-1 block text-xs leading-5" :class="isV3 ? 'v3-muted font-medium normal-case' : 'text-slate-600 dark:text-amber-100/80'">
                {{ tooltipBody }}
            </span>
        </span>
    </span>
</template>
