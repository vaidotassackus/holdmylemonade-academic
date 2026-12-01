<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import Modal from '@/Components/Modal.vue'
import { formatActivityText } from '@/utils/activityHelpers'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import LemoIcon from '@/Components/LemoIcon.vue'

const { t } = useI18n()

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    events: {
        type: Array,
        default: () => [],
    },
})

const emit = defineEmits(['close', 'navigate'])
const visibleEvents = computed(() => props.events.slice(0, 3))

function reasonText(event) {
    const custom = String(event?.data?.rejection_reason || '').trim()
    if (custom) return custom

    const code = String(event?.data?.rejection_reason_code || '').trim()
    if (!code) return ''

    return t(`kidUpdates.rejectionReason.${code}`)
}

function eventAction(event) {
    const type = String(event?.type || '')
    const goalId = Number(event?.data?.goal_id || 0)
    const awardId = Number(event?.data?.award_id || 0)

    if (type === 'goal_approved' || type === 'scheduled_goal_started') {
        return {
            label: t('kidUpdates.viewGoal'),
            href: `/goals?tab=active${goalId ? `&goal=${goalId}` : ''}`,
        }
    }

    if (type === 'goal_praised') {
        return {
            label: t('kidUpdates.viewGoal'),
            href: `/goals?tab=completed${goalId ? `&goal=${goalId}` : ''}`,
        }
    }

    if (type === 'award_rejected') {
        return { label: t('kidUpdates.chooseReward'), href: '/awards?tab=shop' }
    }

    if (type === 'award_suggestion_rejected') {
        return { label: t('kidUpdates.viewAwards'), href: '/awards?tab=suggested' }
    }

    if (type === 'award_suggestion_approved') {
        return {
            label: t('kidUpdates.viewAwards'),
            href: `/awards?tab=shop${awardId ? `&award=${awardId}` : ''}`,
        }
    }

    return {
        label: t('kidUpdates.viewAwards'),
        href: `/awards?tab=approved${awardId ? `&award=${awardId}` : ''}`,
    }
}

// v3 look: the mark of an update says how it went: mint for a yes or praise,
// peach for a no. Berry is the colour of rewards.
function eventMark(event) {
    const type = String(event?.type || '')
    if (type.endsWith('_rejected')) return { icon: 'close', tone: 'peach' }
    if (type === 'goal_praised') return { icon: 'heart', tone: 'mint' }
    if (type.startsWith('award_')) return { icon: 'gift', tone: type === 'award_delivered' ? 'berry' : 'mint' }
    return { icon: 'check', tone: 'mint' }
}
</script>

<template>
    <Modal
        :show="show"
        max-width="lg"
        look="v3"
        @close="emit('close')"
    >
        <header class="v3-dialog-head" style="flex-direction: column; align-items: center; text-align: center; gap: 8px">
            <span class="v3-icon-tile v3-pastel v3-lemon" style="width: 52px; height: 52px; border-radius: 17px">
                <LemoIcon style="width: 24px; height: 24px" />
            </span>
            <h2 class="v3-h2 mt-1">{{ t('kidUpdates.title') }}</h2>
            <p class="v3-muted m-0 text-[15px]">{{ t('kidUpdates.lead') }}</p>
        </header>

        <div class="v3-dialog-body" style="gap: 0; padding-bottom: 6px">
            <article
                v-for="event in visibleEvents"
                :key="event.id"
                class="flex items-start gap-3 border-t py-4"
                style="border-color: rgb(var(--v3-line))"
            >
                <span class="v3-icon-tile v3-pastel" :class="`v3-${eventMark(event).tone}`" style="width: 40px; height: 40px; border-radius: 13px">
                    <PixelIcon :name="eventMark(event).icon" :size="18" />
                </span>
                <div class="flex min-w-0 flex-1 flex-col items-start gap-1">
                    <p class="m-0 break-words text-base font-semibold leading-snug">
                        {{ formatActivityText(event, t) }}
                    </p>
                    <p v-if="reasonText(event)" class="m-0 text-[15px]">
                        <strong>{{ t('kidUpdates.reasonLabel') }}:</strong> {{ reasonText(event) }}
                    </p>
                    <button type="button" class="v3-link" @click="emit('navigate', eventAction(event).href)">
                        {{ eventAction(event).label }}<PixelIcon name="next" :size="12" />
                    </button>
                </div>
            </article>
        </div>

        <footer class="v3-dialog-foot">
            <button type="button" class="v3-btn v3-btn-ink w-full" @click="emit('close')">
                {{ t('kidUpdates.done') }}
            </button>
        </footer>
    </Modal>
</template>
