import { fireBadgeConfetti } from '@/utils/useConfetti'
import { fireDailyMomentumCelebration } from '@/utils/useLottieCelebration'
import { trackEvent } from '@/utils/analytics'

export function celebrateDailyMomentum(momentum, { isParent = false, t } = {}) {
    if (!momentum?.reached || typeof t !== 'function') return false

    const title = t('goals.dailyMomentum.title')
    const body = isParent
        ? t('goals.dailyMomentum.parentBody', { child: momentum.child_name || '' })
        : t('goals.dailyMomentum.kidBody')

    fireBadgeConfetti()
    fireDailyMomentumCelebration(title, body)
    trackEvent('daily_goal_momentum_reached', {
        badge_earned: Boolean(momentum.badge_earned),
        goals_completed: Number(momentum.goals_completed || 3),
    })

    return true
}
