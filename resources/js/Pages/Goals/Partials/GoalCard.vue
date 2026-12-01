<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { refreshLemo } from '@/utils/refreshLemo'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PastelCheckbox from '@/Components/V3/PastelCheckbox.vue'
import { fireConfetti, fireBadgeConfetti } from '@/utils/useConfetti'
import { triggerLightHaptic } from '@/utils/useHaptics'
import { trackEvent } from '@/utils/analytics'
import { celebrateDailyMomentum } from '@/utils/dailyMomentum'
import { toast } from '@/utils/toast'

const { t } = useI18n()

const props = defineProps({
    goal: { type: Object, required: true },
    streakCurrent: { type: Number, default: 0 },
    streakConfig: { type: Object, default: null },
    isPremium: { type: Boolean, default: false },
})

const emit = defineEmits(['edit', 'deleted', 'completed'])

const deleting   = ref(false)
const completing = ref(false)
const showMenu   = ref(false)
const menuRoot   = ref(null)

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
            : isCompleted.value ? t('goals.tabs.completed')
                : '-'
)
const baseLemo = computed(() => props.goal?.target_lemo ?? props.goal?.progress_lemo ?? 0)
const streakEligible = computed(() => {
    const cfg = props.streakConfig
    if (!props.isPremium || !cfg?.enabled) return false
    const milestone = Number(cfg.milestone ?? 7)
    return isActive.value && props.streakCurrent >= milestone
})
const bonusSuffix = computed(() => {
    if (!streakEligible.value) return ''
    const cfg = props.streakConfig || {}
    const value = Number(cfg.value ?? 0)
    if (!Number.isFinite(value) || value <= 0) return ''
    if (cfg.type === 'fixed') {
        return `${value} Lemo`
    }
    return `${value}%`
})

/* ---------------- deadline ---------------- */
const deadlineDate = computed(() => props.goal.deadline_at || '')
const isOverdue = computed(() => {
    if (!deadlineDate.value || isCompleted.value) return false
    const todayStr = new Date().toISOString().slice(0,10)
    return todayStr > deadlineDate.value
})

/* ---------------- v3 look ---------------- */
// The row's pastel says its state: sky waits for a parent, mint is done.
// An active goal takes one of the pastels that carry no state of their own.
const ROW_TONES = ['lemon', 'lilac', 'peach', 'berry']
const tone = computed(() => {
    if (isPending.value) return 'sky'
    if (isCompleted.value) return 'mint'
    return ROW_TONES[Math.abs(Number(props.goal?.id || 0)) % ROW_TONES.length]
})
const boxState = computed(() => (isCompleted.value ? 'on' : (isPending.value ? 'wait' : '')))

/* ---------------- kebabas ---------------- */
function toggleMenu () { showMenu.value = !showMenu.value }
function doEdit () {
    if (!isPending.value) return
    showMenu.value = false
    emit('edit', props.goal)
}
async function doDelete () {
    if (deleting.value) return
    if (!confirm(t('goals.confirmDelete'))) return
    deleting.value = true
    showMenu.value = false
    try {
        await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
        await axios.delete(`/goals/${props.goal.id}/delete-web`, { withCredentials: true })
        emit('deleted', props.goal.id)
        await refreshLemo()
        toast(t('goals.toast.deleted'))
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.deleteFailed'), 'error')
    } finally {
        deleting.value = false
    }
}

/* ---------------- complete ---------------- */
async function doComplete () {
    if (!isActive.value || completing.value) return
    completing.value = true
    showMenu.value = false
    try {
        await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
        const { data } = await axios.post(
            `/goals/${props.goal.id}/complete-web`,
            {},
            { withCredentials: true }
        )
        // vietinis atnaujinimas
        props.goal.status        = data.goal?.status        ?? 'completed'
        props.goal.completed_at  = data.goal?.completed_at  ?? new Date().toISOString()
        props.goal.progress_lemo = data.goal?.progress_lemo ?? props.goal.progress_lemo
        props.goal.target_lemo   = data.goal?.target_lemo   ?? props.goal.target_lemo

        emit('completed', props.goal.id)

        triggerLightHaptic()
        const dailyMomentumReached = celebrateDailyMomentum(data?.daily_momentum, { t })
        if (!dailyMomentumReached) {
            fireConfetti()
        }

        await refreshLemo()

        // Trigger streak update
        window.dispatchEvent(new CustomEvent('streak:updated'))

        trackEvent('goal_complete', {
            source: 'goals',
            target_lemo: Number(props.goal.target_lemo ?? 0) || null,
            first_family_completion: Boolean(data?.is_first_family_completion),
        })

        if (data?.is_first_family_completion) {
            trackEvent('first_family_win', {
                source: 'goals',
                target_lemo: Number(props.goal.target_lemo ?? 0) || null,
            })
        }

        // Check if new badges were earned and fire badge celebration
        const newBadges = data.new_badges || {}
        const streakBadges = newBadges.streak || []
        const achievementBadges = newBadges.achievement || []
        const hasNewBadges = streakBadges.length > 0 || achievementBadges.length > 0

        if (hasNewBadges && !dailyMomentumReached) {
            setTimeout(() => fireBadgeConfetti(), 800) // Golden confetti + sound for badge!

            // Show toast for streak badges
            streakBadges.forEach(badge => {
                setTimeout(() => {
                    toast(`🎖️ ${t('streak.badge.earned')} ${badge.badge_value} ${t('streak.days')}!`)
                }, 1200)
            })

            // Show toast for achievement badges
            achievementBadges.forEach(badge => {
                if (badge.badge_type === 'unstoppable') return
                setTimeout(() => {
                    const badgeTitle = t(`badges.achievement.${badge.badge_type}.title`)
                    toast(`🏆 ${badgeTitle}: ${badge.threshold}!`)
                }, 1200)
            })
        }

        toast(t('goals.toast.completed'))
    } catch (e) {
        toast(e?.response?.data?.message ?? t('goals.toast.completeFailed'), 'error')
    } finally {
        completing.value = false
    }
}

function handleDocumentClick(event) {
    if (!showMenu.value) return
    const root = menuRoot.value
    if (!root) return
    if (event.target instanceof Node && root.contains(event.target)) return
    showMenu.value = false
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick)
})
</script>

<template>
    <div
        class="v3-goal v3-pastel goal-row"
        :class="[`v3-${tone}`, { 'v3-goal-done': isCompleted, 'v3-goal-busy': completing }]"
    >
        <!-- An active goal: the row is the button that completes it. -->
        <component
            :is="isActive ? 'button' : 'div'"
            :type="isActive ? 'button' : undefined"
            class="goal-main"
            :disabled="isActive ? completing : undefined"
            :aria-label="isActive ? `${t('goals.kid.card.completeNow')}: ${goal.title}` : undefined"
            @click="isActive ? doComplete() : null"
        >
            <PastelCheckbox :state="boxState" size="lg" />
            <span class="flex min-w-0 flex-col gap-1">
                <span class="v3-goal-title break-words">{{ goal.title }}</span>
                <span v-if="goal.description" class="break-words text-sm font-medium leading-snug">{{ goal.description }}</span>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] font-semibold leading-snug">
                    <span>{{ statusText }}</span>
                    <span v-if="deadlineDate" :class="{ 'v3-danger': isOverdue }">
                        · {{ t('goals.until', { date: deadlineDate.slice(0, 10) }) }}
                    </span>
                    <span v-if="metaDate">· {{ metaLabel }} {{ metaDate }}</span>
                </span>
            </span>
        </component>

        <span class="flex shrink-0 flex-col items-end gap-1">
            <span class="v3-amt">+{{ baseLemo }}<LemoIcon /></span>
            <span v-if="bonusSuffix" class="v3-pill v3-pill-card">+ {{ bonusSuffix }}</span>
        </span>

        <!-- Only when there is something to do: edit while it waits, delete unless it is active. -->
        <div v-if="isPending || !isActive" ref="menuRoot" class="relative shrink-0">
            <button
                type="button"
                class="v3-btn v3-btn-round"
                :aria-label="t('actions.more', 'More actions')"
                :aria-expanded="showMenu ? 'true' : 'false'"
                @click.stop="toggleMenu"
            >
                <PixelIcon name="more" :size="16" />
            </button>

            <div v-if="showMenu" class="v3-card v3-popover v3-rowmenu" @click.stop>
                <button v-if="isPending" type="button" class="v3-menu-item" @click="doEdit">
                    <PixelIcon name="edit" :size="14" />{{ t('actions.edit') }}
                </button>
                <button
                    v-if="!isActive"
                    type="button"
                    class="v3-menu-item v3-danger"
                    :disabled="deleting"
                    @click="doDelete"
                >
                    <PixelIcon name="bin" :size="14" />{{ deleting ? t('actions.removing') : t('actions.delete') }}
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.goal-row {
    grid-template-columns: minmax(0, 1fr) auto auto;
    cursor: default;
    padding-right: 10px;
}

.goal-main {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 14px;
    align-items: center;
    min-width: 0;
    min-height: 44px;
    padding: 0;
    border: 0;
    background: transparent;
    font: inherit;
    color: inherit;
    text-align: left;
}

button.goal-main { cursor: pointer; }
button.goal-main:disabled { cursor: default; }

@media (max-width: 599px) {
    .goal-main { gap: 12px; }
}
</style>
