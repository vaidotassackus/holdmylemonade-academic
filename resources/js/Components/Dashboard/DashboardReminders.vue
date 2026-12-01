<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useKidTone } from '@/composables/useKidTones'
import LemoIcon from '@/Components/LemoIcon.vue'
import LedDisplay from '@/Components/V3/LedDisplay.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t } = useI18n()

const props = defineProps({
    isParent: {
        type: Boolean,
        default: false,
    },
    reminders: {
        type: Array,
        default: () => [],
    },
    pendingGoalCount: {
        type: Number,
        default: 0,
    },
    pendingGoalPreview: {
        type: Object,
        default: null,
    },
    pendingGoalPreviews: {
        type: Array,
        default: () => [],
    },
    pendingAwardCount: {
        type: Number,
        default: 0,
    },
    pendingAwardPreview: {
        type: Object,
        default: null,
    },
    pendingAwardPreviews: {
        type: Array,
        default: () => [],
    },
    goalsPendingHref: {
        type: String,
        default: '',
    },
    awardsPendingHref: {
        type: String,
        default: '',
    },
    awardsSuggestedHref: {
        type: String,
        default: '',
    },
    goalApprovingId: {
        type: [Number, String],
        default: null,
    },
    awardApprovingId: {
        type: [Number, String],
        default: null,
    },
    awardRejectingId: {
        type: [Number, String],
        default: null,
    },
    goalMessage: {
        type: String,
        default: '',
    },
    goalMessageId: {
        type: [Number, String],
        default: null,
    },
    awardMessage: {
        type: String,
        default: '',
    },
    awardMessageId: {
        type: [Number, String],
        default: null,
    },
    // Redemptions among the pending awards; the rest are the kids' suggestions.
    pendingRedemptionCount: {
        type: Number,
        default: 0,
    },
})

const kidTone = useKidTone()

const emit = defineEmits(['navigate', 'approve-goal', 'approve-award', 'reject-award'])

const goalCards = computed(() => {
    if (Array.isArray(props.pendingGoalPreviews) && props.pendingGoalPreviews.length) {
        return props.pendingGoalPreviews
    }

    return props.pendingGoalPreview ? [props.pendingGoalPreview] : []
})
const hasGoalCard = computed(() => props.isParent && goalCards.value.length > 0)
const awardCards = computed(() => {
    if (Array.isArray(props.pendingAwardPreviews) && props.pendingAwardPreviews.length) {
        return props.pendingAwardPreviews
    }

    return props.pendingAwardPreview ? [props.pendingAwardPreview] : []
})
const hasAwardCard = computed(() => props.isParent && awardCards.value.length > 0)
// The counts and the cards come from two requests; never show fewer than the
// cards on the page.
const attentionCount = computed(() => Math.max(
    Math.max(0, props.pendingGoalCount) + Math.max(0, props.pendingAwardCount),
    props.isParent ? goalCards.value.length + awardCards.value.length : 0,
))
const pendingSuggestionCount = computed(() => Math.max(0, props.pendingAwardCount - props.pendingRedemptionCount))
// Counts without cards (the summary has not brought the previews) still get
// their way into the queues.
const showCountLinks = computed(() => props.isParent && !hasGoalCard.value && !hasAwardCard.value && attentionCount.value > 0)
const hasBlock = computed(() => hasGoalCard.value || hasAwardCard.value || showCountLinks.value)
const hasAnyContent = computed(() => hasBlock.value || props.reminders.length > 0)
const sortedReminders = computed(() => {
    const tonePriority = { rose: 0, amber: 1, indigo: 2 }

    return [...props.reminders].sort((a, b) => {
        const toneDiff = (tonePriority[a?.tone] ?? 99) - (tonePriority[b?.tone] ?? 99)
        if (toneDiff !== 0) return toneDiff

        const countDiff = Number(b?.count ?? 0) - Number(a?.count ?? 0)
        if (countDiff !== 0) return countDiff

        return String(a?.key ?? '').localeCompare(String(b?.key ?? ''))
    })
})

function go(href) {
    emit('navigate', href)
}

function approveGoal(preview) {
    emit('approve-goal', preview)
}

function approveAward(preview) {
    emit('approve-award', preview)
}

function rejectAward(preview) {
    emit('reject-award', preview)
}

function awardKindLabel(preview) {
    return t(preview?.kind === 'suggestion' ? 'awards.parent.tabs.suggestions' : 'awards.tabs.pending')
}
</script>


<template>
    <div v-if="hasAnyContent" class="flex flex-col gap-3">
        <!-- Lemon is whatever needs the parent; the display counts it. -->
        <section
            v-if="hasBlock"
            class="v3-block v3-pastel v3-lemon flex flex-col gap-[18px]"
            :aria-label="t('dashboard.v3.needsYou')"
        >
            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                <LedDisplay :show="attentionCount > 0 ? attentionCount : 'bell'" :size="96" />
                <div class="flex min-w-0 flex-col gap-1.5" style="flex: 1 1 240px">
                    <span class="v3-small" style="font-weight: 700">{{ t('dashboard.v3.needsYou') }}</span>
                    <h2 class="v3-h2">
                        {{ t('dashboard.v3.needsYouTitle', { count: attentionCount }, attentionCount) }}
                    </h2>
                </div>
            </div>

            <div v-if="hasGoalCard || hasAwardCard" class="flex flex-col gap-2">
                <article
                    v-for="preview in awardCards"
                    :key="`${preview.kind}-${preview.id}`"
                    class="v3-card needs-row"
                >
                    <V3Avatar :name="preview?.child_name || ''" :tone="kidTone({ name: preview?.child_name })" :size="36" />
                    <div class="needs-text">
                        <h3 class="m-0 break-words text-[17px] font-bold leading-tight">
                            {{ preview?.title || t('dashboard.quickApprovals.awardsTitle') }}
                        </h3>
                        <p class="v3-muted m-0 text-sm">
                            {{ awardKindLabel(preview) }}<template v-if="preview?.child_name"> · {{ preview.child_name }}</template>
                        </p>
                    </div>
                    <span v-if="Number(preview?.price_lemo || 0) > 0" class="v3-amt text-base">
                        {{ Number(preview.price_lemo) }}<LemoIcon />
                    </span>
                    <div class="needs-actions">
                        <button
                            type="button"
                            class="v3-btn v3-btn-ink"
                            :disabled="awardApprovingId === preview?.id || awardRejectingId === preview?.id || !preview?.id"
                            @click="approveAward(preview)"
                        >
                            {{ awardApprovingId === preview?.id ? t('dashboard.quickApprovals.approving') : t(preview?.kind === 'suggestion' ? 'dashboard.quickApprovals.approveSuggestion' : 'dashboard.quickApprovals.approveAward') }}
                        </button>
                        <button
                            type="button"
                            class="v3-btn v3-btn-line"
                            :disabled="awardApprovingId === preview?.id || awardRejectingId === preview?.id || !preview?.id"
                            @click="rejectAward(preview)"
                        >
                            {{ awardRejectingId === preview?.id ? t('dashboard.quickApprovals.rejecting') : t(preview?.kind === 'suggestion' ? 'dashboard.quickApprovals.rejectSuggestion' : 'dashboard.quickApprovals.rejectAward') }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round needs-open"
                        :aria-label="t(preview?.kind === 'suggestion' ? 'dashboard.quickApprovals.reviewSuggestions' : 'dashboard.quickApprovals.viewAwards')"
                        :title="t(preview?.kind === 'suggestion' ? 'dashboard.quickApprovals.reviewSuggestions' : 'dashboard.quickApprovals.viewAwards')"
                        @click="go(preview?.href || (preview?.kind === 'suggestion' ? awardsSuggestedHref : awardsPendingHref))"
                    >
                        <PixelIcon name="next" :size="14" />
                    </button>
                    <p
                        v-if="awardMessage && Number(awardMessageId || 0) === Number(preview?.id || 0)"
                        class="v3-muted v3-small m-0 basis-full"
                        role="status"
                    >
                        {{ awardMessage }}
                    </p>
                </article>

                <article
                    v-for="preview in goalCards"
                    :key="`goal-${preview.id}`"
                    class="v3-card needs-row"
                >
                    <V3Avatar :name="preview?.child_name || ''" :tone="kidTone({ name: preview?.child_name })" :size="36" />
                    <div class="needs-text">
                        <h3 class="m-0 break-words text-[17px] font-bold leading-tight">
                            {{ preview?.title || t('dashboard.quickApprovals.goalsTitle') }}
                        </h3>
                        <p class="v3-muted m-0 text-sm">
                            {{ t('goals.tabs.pending') }}<template v-if="preview?.child_name"> · {{ preview.child_name }}</template>
                        </p>
                    </div>
                    <span class="v3-amt text-base">+{{ Number(preview?.target_lemo || 0) }}<LemoIcon /></span>
                    <div class="needs-actions">
                        <button
                            type="button"
                            class="v3-btn v3-btn-ink"
                            :disabled="goalApprovingId === preview?.id || !preview?.id"
                            @click="approveGoal(preview)"
                        >
                            {{ goalApprovingId === preview?.id ? t('dashboard.quickApprovals.approving') : t('dashboard.quickApprovals.approveGoal') }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="v3-btn v3-btn-soft v3-btn-round needs-open"
                        :aria-label="t('dashboard.quickApprovals.viewGoals')"
                        :title="t('dashboard.quickApprovals.viewGoals')"
                        @click="go(preview?.href || goalsPendingHref)"
                    >
                        <PixelIcon name="next" :size="14" />
                    </button>
                    <p
                        v-if="goalMessage && Number(goalMessageId || 0) === Number(preview?.id || 0)"
                        class="v3-muted v3-small m-0 basis-full"
                        role="status"
                    >
                        {{ goalMessage }}
                    </p>
                </article>
            </div>

            <div v-if="showCountLinks" class="flex flex-wrap gap-2">
                <button
                    v-if="pendingGoalCount > 0"
                    type="button"
                    class="v3-btn v3-btn-soft"
                    @click="go(goalsPendingHref)"
                >
                    {{ t('stats.pendingGoalApprovals') }} {{ pendingGoalCount }}<PixelIcon name="next" :size="12" />
                </button>
                <button
                    v-if="pendingSuggestionCount > 0"
                    type="button"
                    class="v3-btn v3-btn-soft"
                    @click="go(awardsSuggestedHref)"
                >
                    {{ t('stats.pendingSuggestions') }} {{ pendingSuggestionCount }}<PixelIcon name="next" :size="12" />
                </button>
                <button
                    v-if="pendingRedemptionCount > 0"
                    type="button"
                    class="v3-btn v3-btn-soft"
                    @click="go(awardsPendingHref)"
                >
                    {{ t('stats.pendingRedemptions') }} {{ pendingRedemptionCount }}<PixelIcon name="next" :size="12" />
                </button>
            </div>
        </section>

        <div v-if="sortedReminders.length" class="flex flex-wrap gap-2">
            <button
                v-for="(rem, i) in sortedReminders"
                :key="i"
                type="button"
                class="v3-btn v3-btn-soft v3-btn-wrap"
                @click="go(rem.href)"
            >
                <PixelIcon name="bell" :size="14" />
                <span>{{ t(rem.key, { count: rem.count }, rem.count ?? 1) }}</span>
                <PixelIcon name="next" :size="12" />
            </button>
        </div>
    </div>
</template>

<style scoped>
.needs-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    border-radius: 20px;
    padding: 12px 12px 12px 14px;
}
.needs-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1 1 200px; }
.needs-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }

/* On a phone the two answers take a line of their own, side by side, and the
   way into the queue stays up with the title. */
@media (max-width: 599px) {
    .needs-text { flex-basis: 110px; }
    .needs-actions { order: 5; flex: 1 1 100%; }
    .needs-actions > .v3-btn { flex: 1 1 0; padding: 0 12px; }
}
</style>
