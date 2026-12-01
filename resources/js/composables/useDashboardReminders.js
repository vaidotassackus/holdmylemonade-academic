import { ref } from 'vue'
import { r } from '@/utils/dashboardRoutes'

export function useDashboardReminders() {
    const reminders = ref([])

    function buildReminders({ stats, kids, adults, isParent, isKid }) {
        const out = []

        if (isParent) {
            if ((kids?.length ?? 0) === 0) {
                out.push({
                    key: 'reminders.noKids',
                    href: r('family.index'),
                    tone: 'indigo',
                    icon: '➕',
                })
            }

            if (!adults?.some(a => !!a.is_primary)) {
                out.push({
                    key: 'reminders.noPrimary',
                    href: r('family.index'),
                    tone: 'indigo',
                    icon: '👑',
                })
            }
        } else if (isKid) {
            if (stats.goalsOpen === 0) {
                out.push({
                    key: 'reminders.noOpenGoals',
                    href: r('goals.kid'),
                    tone: 'indigo',
                    icon: '🎯',
                })
            }
        }

        reminders.value = out
    }

    return {
        reminders,
        buildReminders,
    }
}
