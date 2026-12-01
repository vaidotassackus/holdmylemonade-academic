<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const { t } = useI18n()

const props = defineProps({
    badges: { type: Array, default: () => [] },
    progress: { type: Object, default: () => ({}) },
})

// Achievement badge configuration with all tiers
const badgeConfig = {
    // Lemo earned badges
    'lemo_earned': {
        thresholds: [100, 500, 1000, 5000, 10000],
        labelKeyPrefix: 'badges.achievement.lemoEarned',
    },
    // Goals completed badges
    'goals_completed': {
        thresholds: [1, 10, 50, 100, 500],
        labelKeyPrefix: 'badges.achievement.goalsCompleted',
    },
    // Awards redeemed badges
    'awards_redeemed': {
        thresholds: [1, 5, 10, 25, 50],
        labelKeyPrefix: 'badges.achievement.awardsRedeemed',
    },
    'unstoppable': {
        thresholds: [3],
        labelKeyPrefix: 'badges.achievement.unstoppable',
    },
    'weekly_streak': {
        thresholds: [1, 4, 12, 26, 52],
        labelKeyPrefix: 'badges.achievement.weeklyStreak',
    },
}

// Create array of all achievement badges with earned status
const allBadges = computed(() => {
    const badges = []
    const earnedBadges = new Map()

    // Create a map of earned badges by type and tier
    props.badges.forEach(b => {
        const key = `${b.badge_type}_${b.badge_tier}`
        earnedBadges.set(key, b)
    })

    // Iterate through all badge types and tiers
    for (const [type, config] of Object.entries(badgeConfig)) {
        config.thresholds.forEach((threshold, index) => {
            const tier = index + 1
            const key = `${type}_${tier}`
            const earned = earnedBadges.has(key)

            badges.push({
                type,
                tier,
                threshold,
                earned,
                label: t(`${config.labelKeyPrefix}.${tier}`, `${threshold}`),
            })
        })
    }

    return badges
})

// Group badges by type for better display
const badgesByType = computed(() => {
    const grouped = {}
    for (const [type, config] of Object.entries(badgeConfig)) {
        grouped[type] = {
            title: t(`badges.achievement.${type}.title`, type),
            badges: allBadges.value.filter(b => b.type === type),
            progress: props.progress[type] || null,
        }
    }
    return grouped
})
</script>

<!-- v3 look: a title, the way to the next tier as a pixel bar, and the tiers
     as marks: lilac with the crown when earned, a card with the lock when not. -->
<template>
    <div class="flex flex-col gap-5">
        <div v-for="(group, type) in badgesByType" :key="type" class="flex min-w-0 flex-col gap-2">
            <div class="flex items-baseline justify-between gap-2">
                <h4 class="v3-label m-0 min-w-0 break-words">
                    {{ group.title }}
                </h4>
                <span
                    v-if="group.progress && !group.progress.completed"
                    class="v3-small v3-muted v3-num shrink-0 whitespace-nowrap"
                >
                    {{ group.progress.current }} / {{ group.progress.nextThreshold }}
                </span>
            </div>

            <PixelProgress
                v-if="group.progress && !group.progress.completed"
                :value="Number(group.progress.progress) || 0"
            />

            <div class="grid grid-cols-5 gap-1.5 sm:gap-2">
                <div
                    v-for="badge in group.badges"
                    :key="`${badge.type}_${badge.tier}`"
                    class="flex min-w-0 flex-col items-center gap-1.5 px-1 py-2.5 text-center"
                    :class="badge.earned ? 'v3-pastel v3-lilac' : 'v3-card v3-muted'"
                    style="border-radius: 16px"
                >
                    <PixelIcon :name="badge.earned ? 'crown' : 'lock'" :size="18" />
                    <span class="w-full break-words text-[10px] font-bold leading-tight sm:text-[11px]">
                        {{ badge.label }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
