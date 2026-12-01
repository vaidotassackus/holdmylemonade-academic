<script setup>
// The kid's streak badges and achievement badges.
import { useI18n } from 'vue-i18n'
import BadgeGrid from '@/Components/BadgeGrid.vue'
import AchievementBadgeGrid from '@/Components/AchievementBadgeGrid.vue'

const { t } = useI18n()

defineProps({
    stats: { type: Object, required: true },
    loading: { type: Boolean, default: false },
})
</script>

<template>
    <div class="flex flex-col gap-8">
        <section class="flex flex-col gap-4">
            <h2 class="v3-h2">{{ t('badges.streakTitle') }}</h2>
            <div v-if="loading" class="grid grid-cols-4 gap-2" aria-hidden="true">
                <div v-for="n in 4" :key="n" class="v3-skel h-20" />
            </div>
            <BadgeGrid v-else :badges="stats.badges" />
        </section>

        <section class="flex flex-col gap-4">
            <h2 class="v3-h2">{{ t('badges.achievementTitle') }}</h2>
            <div v-if="loading" class="grid grid-cols-5 gap-2" aria-hidden="true">
                <div v-for="n in 5" :key="n" class="v3-skel h-16" />
            </div>
            <AchievementBadgeGrid
                v-else
                :badges="stats.achievementBadges"
                :progress="stats.achievementProgress"
            />
        </section>
    </div>
</template>
