<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelIcon from '@/Components/V3/PixelIcon.vue'

const { t } = useI18n()

const props = defineProps({
    badges: { type: Array, default: () => [] },
})

const badgeConfig = {
    'streak_7': {
        labelKey: 'badges.streak7',
        days: 7
    },
    'streak_14': {
        labelKey: 'badges.streak14',
        days: 14
    },
    'streak_30': {
        labelKey: 'badges.streak30',
        days: 30
    },
    'streak_50': {
        labelKey: 'badges.streak50',
        days: 50
    },
    'streak_100': {
        labelKey: 'badges.streak100',
        days: 100
    },
    'streak_365': {
        labelKey: 'badges.streak365',
        days: 365
    },
    'streak_500': {
        labelKey: 'badges.streak500',
        days: 500
    },
    'streak_1000': {
        labelKey: 'badges.streak1000',
        days: 1000
    },
}

// Create array of all badges with earned status
const allBadges = computed(() => {
    const earnedTypes = new Set(props.badges.map(b => b.badge_type))

    return Object.entries(badgeConfig).map(([type, config]) => ({
        type,
        earned: earnedTypes.has(type),
        label: t(config.labelKey, `${config.days} Days`),
        days: config.days
    }))
})
</script>

<!-- v3 look: an earned badge is a lilac tile with the crown, a locked one is a
     plain card with the lock. One mark for all badges, no emoji. -->
<template>
    <div class="grid grid-cols-4 gap-2 sm:gap-2.5">
        <div
            v-for="badge in allBadges"
            :key="badge.type"
            class="flex min-w-0 flex-col items-center gap-2 px-1.5 py-3 text-center"
            :class="badge.earned ? 'v3-pastel v3-lilac' : 'v3-card v3-muted'"
            style="border-radius: 20px"
        >
            <PixelIcon :name="badge.earned ? 'crown' : 'lock'" :size="24" />
            <span class="w-full break-words text-[11px] font-bold leading-tight sm:text-xs">
                {{ badge.label }}
            </span>
        </div>
    </div>
</template>
