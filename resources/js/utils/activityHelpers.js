/**
 * Activity feed helper functions
 */

// Rendered as <LemoIcon /> by the feed templates, not as text.
export const LEMO_ICON = 'lemo'

const activityIcons = {
    goal_created: '📝',
    goal_completed: '✅',
    goal_approved: '👍',
    scheduled_goal_started: '🗓️',
    goal_reopened: '↩️',
    award_created: '🎁',
    award_redeemed: '🛒',
    award_approved: '✨',
    award_delivered: '🎉',
    award_rejected: '↩️',
    award_suggestion_approved: '💡',
    award_suggestion_rejected: '💭',
    goal_praised: '👏',
    badge_earned: '🏅',
    member_joined: '👋',
    weekly_challenges_rewarded: '🏆',
    lemo_gift: LEMO_ICON,
    streak_freeze_used: '🧊',
}

const activityColors = {
    goal_created: 'text-blue-600',
    goal_completed: 'text-emerald-600',
    goal_approved: 'text-green-600',
    scheduled_goal_started: 'text-indigo-600',
    goal_reopened: 'text-amber-700',
    award_created: 'text-purple-600',
    award_redeemed: 'text-orange-600',
    award_approved: 'text-yellow-600',
    award_delivered: 'text-pink-600',
    award_rejected: 'text-rose-600',
    award_suggestion_approved: 'text-emerald-600',
    award_suggestion_rejected: 'text-rose-600',
    goal_praised: 'text-sky-600',
    badge_earned: 'text-amber-600',
    member_joined: 'text-indigo-600',
    weekly_challenges_rewarded: 'text-emerald-600',
    lemo_gift: 'text-yellow-600',
    streak_freeze_used: 'text-cyan-600',
}

export function getActivityIcon(type) {
    return activityIcons[type] || '•'
}

export function getActivityColor(type) {
    return activityColors[type] || 'text-gray-600'
}

export function getBadgeLabel(data, t) {
    if (data.badge_kind === 'streak') {
        const value = data.badge_value
        const key = value ? `badges.streak${value}` : ''
        const label = key ? t(key, key) : ''
        return label && label !== key ? label : t('badges.streakTitle', 'Streak Badge')
    }

    const type = data.badge_type || ''
    const tier = data.badge_tier || ''
    const titleKey = `badges.achievement.${type}.title`
    const title = t(titleKey, titleKey)
    const tierKeyMap = {
        lemo_earned: 'lemoEarned',
        goals_completed: 'goalsCompleted',
        awards_redeemed: 'awardsRedeemed',
        unstoppable: 'unstoppable',
    }
    const tierKey = tier && tierKeyMap[type] ? `badges.achievement.${tierKeyMap[type]}.${tier}` : ''
    const tierLabel = tierKey ? t(tierKey, tierKey) : ''

    if (tierLabel && title !== titleKey) return `${title} · ${tierLabel}`
    if (tierLabel) return tierLabel
    if (title !== titleKey) return title
    return t('badges.achievementTitle', 'Achievement Badge')
}

export function formatActivityText(activity, t) {
    const { type, user, data } = activity
    const badgeLabel = type === 'badge_earned' ? getBadgeLabel(data, t) : ''
    const freezeDateRaw = data.freeze_date || ''
    const freezeDateParsed = freezeDateRaw ? new Date(`${freezeDateRaw}T00:00:00`) : null
    const freezeDate = freezeDateParsed && !Number.isNaN(freezeDateParsed.getTime())
        ? freezeDateParsed.toLocaleDateString()
        : freezeDateRaw
    const params = {
        user: user.name,
        parent: data.parent || user.name,
        kid: data.kid_name || '',
        goal: data.goal_title || '',
        award: data.award_title || '',
        lemo: data.lemo_amount || data.lemo_cost || 0,
        badge: badgeLabel,
        week: data.week_start && data.week_end ? `${data.week_start}-${data.week_end}` : '',
        reason: data.reason || '',
        date: freezeDate,
    }
    return t(`activity.${type}`, params)
}

export function timeAgo(timestamp, t) {
    const now = new Date()
    const time = new Date(timestamp)
    const seconds = Math.floor((now - time) / 1000)

    if (seconds < 60) return t('time.justNow', 'Just now')
    if (seconds < 3600) return t('time.minutesAgo', { count: Math.floor(seconds / 60) }, Math.floor(seconds / 60))
    if (seconds < 86400) return t('time.hoursAgo', { count: Math.floor(seconds / 3600) }, Math.floor(seconds / 3600))
    if (seconds < 604800) return t('time.daysAgo', { count: Math.floor(seconds / 86400) }, Math.floor(seconds / 86400))

    return time.toLocaleDateString()
}
