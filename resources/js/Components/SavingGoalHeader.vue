<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import LemoIcon from '@/Components/LemoIcon.vue'
import PixelIcon from '@/Components/V3/PixelIcon.vue'
import PixelProgress from '@/Components/V3/PixelProgress.vue'

const props = defineProps({
    goal: { type: Object, default: null },
})

const { t } = useI18n()

// The service clamps these already, but the header is the first thing a kid
// sees, so it must not render a broken bar if a price ever changes mid flight.
const progress = computed(() => Math.max(0, Math.min(100, Number(props.goal?.progress ?? 0))))
const remaining = computed(() => Math.max(0, Number(props.goal?.remaining_lemo ?? 0)))
const ready = computed(() => Boolean(props.goal?.can_redeem))
</script>

<!-- v3 look: what the kid is saving for, on berry (the colour of rewards). -->
<template>
    <Link v-if="goal" href="/awards" class="v3-tile v3-pastel v3-berry" style="gap: 12px">
        <span class="flex items-center justify-between gap-3">
            <span class="v3-label flex items-center gap-1.5">
                <PixelIcon name="gift" :size="18" />{{ t('awards.saving.badge') }}
            </span>
            <PixelIcon name="next" :size="14" />
        </span>

        <span class="v3-display break-words text-2xl font-extrabold leading-[1.1] tracking-[-0.03em]">
            {{ t('awards.saving.title', { title: goal.award_title }) }}
        </span>

        <PixelProgress :value="progress" large />

        <span class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <span class="v3-amt text-[15px]">{{ goal.balance }} / {{ goal.price_lemo }}<LemoIcon /></span>
            <span class="v3-small">{{ t('awards.saving.progress', { progress }) }}</span>
        </span>
        <span class="v3-small" style="font-weight: 500">
            {{ ready ? t('awards.saving.ready') : t('awards.saving.remaining', { count: remaining }) }}
        </span>
    </Link>
</template>
