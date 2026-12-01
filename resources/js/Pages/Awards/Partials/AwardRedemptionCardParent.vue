<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useKidTone } from '@/composables/useKidTones'
import LemoIcon from '@/Components/LemoIcon.vue'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t } = useI18n()
const kidTone = useKidTone()

const props = defineProps({
    item: { type: Object, required: true }, // { id, status, award:{...}, child:{...}, created_at, approved_at, ... }
    approvingId: { type: [Number, String, null], default: null },
    rejectingId: { type: [Number, String, null], default: null },
    // A short row for a side card: no description and no price.
    compact: { type: Boolean, default: false },
    // The kid's photo, when the page knows it (a redemption does not always carry it).
    avatarSrc: { type: String, default: '' },
})

const emit = defineEmits(['approve', 'reject'])

const status = computed(() => props.item?.status ?? 'pending')
const isPending  = computed(() => status.value === 'pending')
const isDelivered = computed(() => status.value === 'delivered')
const isRejected = computed(() => status.value === 'rejected')

// dates/meta
const createdAt  = computed(() => (props.item.created_at  || '').slice(0, 10))
const approvedAt = computed(() => (props.item.approved_at || '').slice(0, 10))

const metaLabel = computed(() =>
    isPending.value
        ? t('awards.parent.card.meta.redeemed')
        : isRejected.value
            ? t('awards.parent.card.meta.rejected')
            : t('awards.parent.card.meta.approved')
)
const metaDate = computed(() =>
    isPending.value ? createdAt.value : (approvedAt.value || createdAt.value)
)

const statusText  = computed(() =>
    isPending.value
        ? t('awards.tabs.pending')
        : isRejected.value
            ? t('awards.parent.status.rejected')
            : isDelivered.value
                ? t('awards.badge.delivered')
                : t('awards.tabs.approved')
)

// The pill's pastel says the state: sky waits, peach was rejected, mint is done.
const statusTone = computed(() => (isPending.value ? 'sky' : (isRejected.value ? 'peach' : 'mint')))

const childName = computed(() => props.item.child?.name ?? props.item.child_name ?? '')
const childTone = computed(() => kidTone({
    id: props.item.child_id || props.item.child?.id,
    name: childName.value,
}))
const title = computed(() => props.item.award?.title ?? props.item.award_title)
const description = computed(() => props.item.award?.description ?? props.item.award_description)
const price = computed(() => props.item.award?.price_lemo ?? props.item.award_price_lemo)

// The parent's own note, or the reason they picked when they said no.
const rejectionReason = computed(() => {
    if (!isRejected.value) return ''
    const custom = String(props.item?.rejection_reason || '').trim()
    if (custom) return custom

    const code = String(props.item?.rejection_reason_code || '').trim()
    return code ? t(`kidUpdates.rejectionReason.${code}`) : ''
})

// Busy states
const isApprovingThis = computed(() => props.approvingId === props.item.id)
const isRejectingThis = computed(() => props.rejectingId === props.item.id)

function onApprove() {
    if (!isPending.value) return
    emit('approve', props.item.id)
}
function onReject() {
    if (!isPending.value) return
    emit('reject', props.item.id)
}
</script>

<template>
    <article v-if="isPending" class="v3-card needs-row">
        <!-- Waiting: a row of the lemon "Needs you" block, with both answers. -->
        <V3Avatar :name="childName" :src="avatarSrc" :tone="childTone" :size="compact ? 28 : 36" />
        <div class="needs-text">
            <h3 class="m-0 break-words text-[17px] font-bold leading-tight">{{ title }}</h3>
            <p class="v3-muted m-0 text-sm">
                {{ statusText }}<template v-if="childName"> · {{ t('awards.parent.card.forKid', { name: childName }) }}</template><template v-if="metaDate"> · {{ metaLabel }} <span class="whitespace-nowrap">{{ metaDate }}</span></template>
            </p>
            <p v-if="description && !compact" class="v3-muted line-clamp-3 m-0 break-words text-sm">
                {{ description }}
            </p>
        </div>
        <span class="v3-amt text-base">{{ price }}<LemoIcon /></span>
        <div class="needs-actions">
            <button
                type="button"
                class="v3-btn v3-btn-ink"
                :disabled="isApprovingThis || isRejectingThis"
                @click="onApprove"
            >
                {{ isApprovingThis ? t('auth.saving') : t('awards.parent.card.approveNow') }}
            </button>
            <button
                type="button"
                class="v3-btn v3-btn-line"
                :disabled="isApprovingThis || isRejectingThis"
                @click="onReject"
            >
                {{ isRejectingThis ? t('auth.saving') : t('awards.parent.card.rejectForNow') }}
            </button>
        </div>
    </article>

    <div v-else class="v3-li history-row">
        <!-- Answered: a row of the history card. -->
        <V3Avatar :name="childName" :src="avatarSrc" :tone="childTone" :size="compact ? 28 : 36" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="break-words font-bold leading-tight" :class="compact ? 'text-[15px]' : 'text-base'">{{ title }}</span>
            <span class="v3-muted text-sm">
                <template v-if="childName">{{ childName }} · </template>{{ metaLabel }} <span class="whitespace-nowrap">{{ metaDate }}</span>
            </span>
            <span v-if="description && !compact" class="v3-muted line-clamp-3 break-words text-sm">{{ description }}</span>
            <span v-if="rejectionReason" class="break-words text-[13px] font-semibold">
                {{ t('kidUpdates.reasonLabel') }}: {{ rejectionReason }}
            </span>
            <span v-if="isRejected && !compact" class="v3-muted break-words text-[13px]">
                {{ t('awards.parent.card.rejectedLead') }}
            </span>
        </div>
        <span class="flex shrink-0 flex-col items-end gap-1.5">
            <span class="v3-pill v3-pastel" :class="`v3-${statusTone}`">{{ statusText }}</span>
            <span v-if="!compact" class="v3-amt text-sm">{{ price }}<LemoIcon /></span>
        </span>
    </div>
</template>

<style scoped>
/* The same row as in Components/Dashboard/DashboardReminders.vue. */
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

/* On a phone the two answers take a line of their own, side by side. */
@media (max-width: 599px) {
    .needs-text { flex-basis: 110px; }
    .needs-actions { order: 5; flex: 1 1 100%; }
    .needs-actions > .v3-btn { flex: 1 1 0; padding: 0 12px; }
}

.history-row { align-items: flex-start; }

.line-clamp-3 {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    overflow: hidden;
}
</style>
