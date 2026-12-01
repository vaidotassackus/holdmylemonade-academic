<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { formatActivityText, timeAgo } from '@/utils/activityHelpers'
import { useKidTone } from '@/composables/useKidTones'
import V3Avatar from '@/Components/V3/V3Avatar.vue'

const { t } = useI18n()
const page = usePage()
const isParent = computed(() => page.props?.auth?.user?.role === 'parent')
const kidTone = useKidTone()

defineProps({
    activities: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    hasKids: {
        type: Boolean,
        default: true,
    },
    praisingGoalId: {
        type: [Number, String],
        default: null,
    },
})

const emit = defineEmits(['praise'])

function formatText(activity) {
    return formatActivityText(activity, t)
}

function formatTime(timestamp) {
    return timeAgo(timestamp, t)
}

function buildUrl(path, params = {}) {
    const search = new URLSearchParams()
    Object.entries(params).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') return
        search.set(key, String(value))
    })
    const query = search.toString()
    return query ? `${path}?${query}` : path
}

function activityHref(activity) {
    const type = String(activity?.type || '')
    const goalId = Number(activity?.data?.goal_id || 0)
    const awardId = Number(activity?.data?.award_id || 0)
    const redemptionId = Number(activity?.data?.redemption_id || 0)
    const viewerRole = page.props?.auth?.user?.role

    if (type === 'goal_created') {
        return buildUrl(viewerRole === 'parent' ? '/family-goals' : '/goals', {
            tab: 'pending',
            goal: goalId || undefined,
        })
    }

    if (type === 'goal_completed') {
        return buildUrl(viewerRole === 'parent' ? '/family-goals' : '/goals', {
            tab: 'completed',
            goal: goalId || undefined,
        })
    }

    if (type === 'goal_approved' || type === 'scheduled_goal_started') {
        return buildUrl(viewerRole === 'parent' ? '/family-goals' : '/goals', {
            tab: 'active',
            goal: goalId || undefined,
        })
    }

    if (type === 'goal_reopened') {
        return buildUrl(viewerRole === 'parent' ? '/family-goals' : '/goals', {
            tab: 'active',
            goal: goalId || undefined,
        })
    }

    if (type === 'award_created') {
        return buildUrl(viewerRole === 'parent' ? '/awards-manage' : '/awards', {
            tab: viewerRole === 'parent' ? 'active' : 'shop',
            award: awardId || undefined,
        })
    }

    if (type === 'award_redeemed') {
        return buildUrl(viewerRole === 'parent' ? '/awards-manage' : '/awards', {
            tab: 'pending',
            redemption: redemptionId || undefined,
            award: awardId || undefined,
        })
    }

    if (type === 'award_approved' || type === 'award_delivered') {
        return buildUrl(viewerRole === 'parent' ? '/awards-manage' : '/awards', {
            tab: 'approved',
            redemption: redemptionId || undefined,
            award: awardId || undefined,
        })
    }

    if (type === 'award_rejected') {
        return viewerRole === 'parent'
            ? buildUrl('/awards-manage', { tab: 'history', redemption: redemptionId || undefined })
            : '/awards?tab=shop'
    }

    if (type === 'award_suggestion_approved') {
        return buildUrl(viewerRole === 'parent' ? '/awards-manage' : '/awards', {
            tab: viewerRole === 'parent' ? 'store' : 'shop',
            award: awardId || undefined,
        })
    }

    if (type === 'award_suggestion_rejected') {
        return viewerRole === 'parent' ? '/awards-manage?tab=history' : '/awards?tab=suggested'
    }

    if (type === 'goal_praised') {
        return buildUrl(viewerRole === 'parent' ? '/family-goals' : '/goals', {
            tab: 'completed',
            goal: goalId || undefined,
        })
    }

    if (type === 'weekly_challenges_rewarded') {
        return '/challenges'
    }

    if (type === 'streak_freeze_used') {
        return viewerRole === 'kid' ? '/goals/history' : '/family'
    }

    if (type === 'badge_earned') {
        return viewerRole === 'kid' ? '/goals/history' : '/family'
    }

    if (type === 'member_joined') {
        return '/family'
    }

    if (type === 'lemo_gift') {
        return viewerRole === 'parent' ? '/family' : '/app'
    }

    return null
}

function canPraise(activity) {
    return isParent.value
        && activity?.type === 'goal_completed'
        && Number(activity?.data?.goal_id || 0) > 0
        && !activity?.data?.praised_by_viewer
}

function praise(activity) {
    emit('praise', activity)
}

function rejectionReason(activity) {
    const custom = String(activity?.data?.rejection_reason || '').trim()
    if (custom) return custom

    const code = String(activity?.data?.rejection_reason_code || '').trim()
    return code ? t(`kidUpdates.rejectionReason.${code}`) : ''
}
</script>

<template>
    <section class="v3-card flex flex-col overflow-hidden" :aria-label="t('activity.title')">
        <h3 class="v3-h3 px-[18px] pb-3.5 pt-4">{{ t('activity.title') }}</h3>

        <div class="max-h-[600px] overflow-y-auto">
            <div v-if="loading" class="flex flex-col gap-3 px-[18px] pb-4" aria-hidden="true">
                <div class="v3-skel h-12" />
                <div class="v3-skel h-12" />
                <div class="v3-skel h-12" />
            </div>

            <div
                v-else-if="activities.length === 0"
                class="flex flex-col items-start gap-2 border-t px-[18px] py-5"
                style="border-color: rgb(var(--v3-line))"
            >
                <h4 class="m-0 text-[17px] font-bold leading-tight">{{ t('activity.emptyTitle') }}</h4>
                <p class="v3-muted m-0 text-[15px]">
                    {{ t(isParent && !hasKids ? 'activity.emptyLeadParentNoKids' : (isParent ? 'activity.emptyLeadParent' : 'activity.emptyLeadKid')) }}
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <Link
                        :href="isParent && !hasKids ? '/family' : (isParent ? '/family-goals' : '/goals')"
                        class="v3-btn v3-btn-ink v3-btn-wrap"
                    >
                        {{ t(isParent && !hasKids ? 'activity.emptyPrimaryParentNoKids' : (isParent ? 'activity.emptyPrimaryParent' : 'activity.emptyPrimaryKid')) }}
                    </Link>
                    <Link
                        v-if="!isParent || hasKids"
                        :href="isParent ? '/awards-manage' : '/awards'"
                        class="v3-btn v3-btn-line v3-btn-wrap"
                    >
                        {{ t(isParent ? 'activity.emptySecondaryParent' : 'activity.emptySecondaryKid') }}
                    </Link>
                </div>
            </div>

            <div
                v-for="(activity, idx) in activities.slice(0, 20)"
                :key="activity.id || idx"
                class="activity-row"
            >
                <component
                    :is="activityHref(activity) ? Link : 'div'"
                    :href="activityHref(activity) || undefined"
                    class="activity-main"
                    :data-activity-type="activity.type"
                >
                    <V3Avatar
                        :name="activity?.user?.name || ''"
                        :src="activity?.user?.avatar_url || ''"
                        :tone="kidTone(activity?.user)"
                        :size="32"
                    />
                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="activity-text text-[15px] font-semibold leading-tight">{{ formatText(activity) }}</span>
                        <span class="v3-muted text-[13px]">{{ formatTime(activity.timestamp) }}</span>
                        <span v-if="rejectionReason(activity)" class="activity-text text-[13px] font-semibold">
                            {{ t('kidUpdates.reasonLabel') }}: {{ rejectionReason(activity) }}
                        </span>
                    </span>
                </component>

                <button
                    v-if="canPraise(activity)"
                    type="button"
                    class="v3-btn v3-btn-line v3-btn-sm shrink-0"
                    :disabled="Number(praisingGoalId || 0) === Number(activity?.data?.goal_id || 0)"
                    @click="praise(activity)"
                >
                    {{ t('activity.praise') }}
                </button>

                <span
                    v-else-if="isParent && activity?.type === 'goal_completed' && activity?.data?.praised_by_viewer"
                    class="v3-muted shrink-0 px-1.5 text-sm font-semibold"
                >
                    {{ t('activity.praised') }}
                </span>
            </div>
        </div>
    </section>
</template>

<style scoped>
.activity-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 14px 0 18px;
    border-top: 1px solid rgb(var(--v3-line));
}
.activity-main {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    flex: 1;
    min-height: 56px;
    padding: 10px 0;
    color: inherit;
    text-decoration: none;
}
.activity-text {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    overflow: hidden;
    overflow-wrap: anywhere;
}
</style>
